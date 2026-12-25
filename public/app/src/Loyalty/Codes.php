<?php
declare(strict_types=1);

namespace Tto\Loyalty;

use Tto\Cafe\Hours;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * The one-time code that proves the customer at the counter wants to use a reward. Typing it reserves the
 * reward for one order; points or a full card are taken only when that sale is saved. Only its hash is stored. Every
 * change of a code holds the lock on its points account.
 */
final class Codes
{
    public const MINUTES = 5;

    /** How long the cashier can take to save the sale after typing the code. */
    public const HOLD_MINUTES = 15;

    public const WRONG = "That code doesn't work. It may be mistyped, used or too old. Ask the customer to open the reward again.";
    public const REPLACED = 'The reward code is too old, or the customer made a new one. Ask them to open the reward again.';

    /**
     * A new code for the customer's own account. It replaces an earlier one.
     * @param ?int $card a full sticker card that gives the reward, instead of points
     * @return array{ok: bool, message: string, id?: int, code?: string}
     */
    public static function create(int $customerId, int $rewardId, ?int $card = null): array
    {
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($customerId, $rewardId, $card): array {
            Rewards::lock($pdo, $rewardId);
            $a = LoyaltyService::lockAccount($pdo, $customerId);
            $r = Rewards::pick($rewardId, $card, $customerId);
            if ($a === null || $r === null || $r['is_shown'] !== 1 || $r['id'] !== $rewardId) {
                return ['ok' => false, 'message' => $card === null ? Rewards::GONE : Campaigns::CARD_GONE];
            }
            if (LoyaltyService::usable($a) < $r['points']) {
                return ['ok' => false, 'message' => Rewards::NOT_ENOUGH];
            }
            $pdo->prepare('DELETE FROM reward_codes WHERE account_id = ?')->execute([$a['id']]);
            for ($try = 1;; $try++) {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                try {
                    $pdo->prepare('INSERT INTO reward_codes (account_id, reward_id, sticker_reward_id, code_hash, expires_at) VALUES (?, ?, ?, ?, ?)')->execute([$a['id'], $rewardId, $card, self::hash($code), self::in(self::MINUTES)]);
                    return ['ok' => true, 'message' => '', 'id' => (int) $pdo->lastInsertId(), 'code' => $code];
                } catch (\PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) !== 1062 || $try === 5) { // someone else has the same code now: take another
                        throw $e;
                    }
                }
            }
        }));
    }

    /**
     * A cashier typed the code. It can't be typed again, and is kept for this person's order.
     * @return array{ok: bool, message: string, id?: int, reward_id?: int, card?: ?int, customer?: array{id:int, name:string, email:string}}
     */
    public static function claim(string $typed, int $userId): array
    {
        $no = static fn (string $m): array => ['ok' => false, 'message' => $m];
        $code = preg_replace('/[\s\-]/', '', $typed) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return $no('Enter the 6 numbers of the code.');
        }
        $s = Db::pdo()->prepare('SELECT c.id, c.reward_id, c.sticker_reward_id, a.customer_id FROM reward_codes c JOIN loyalty_accounts a ON a.id = c.account_id WHERE c.code_hash = ? AND a.customer_id IS NOT NULL');
        $s->execute([self::hash($code)]);
        $c = $s->fetch();
        if (!$c) {
            return $no(self::WRONG);
        }
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($c, $code, $userId, $no): array {
            Rewards::lock($pdo, (int) $c['reward_id']);
            $a = LoyaltyService::lockAccount($pdo, (int) $c['customer_id']);
            $u = $pdo->prepare('UPDATE reward_codes SET code_hash = NULL, claimed_by = ?, expires_at = ? WHERE id = ? AND code_hash = ? AND expires_at >= ?');
            $u->execute([$userId, self::in(self::HOLD_MINUTES), $c['id'], self::hash($code), PaymentService::now()]);
            $customer = $a === null ? null : Customers::forCounter((int) $c['customer_id']);
            if ($u->rowCount() !== 1 || $customer === null) {
                return $no(self::WRONG);
            }
            return ['ok' => true, 'message' => '', 'id' => (int) $c['id'], 'reward_id' => (int) $c['reward_id'], 'card' => $c['sticker_reward_id'] === null ? null : (int) $c['sticker_reward_id'], 'customer' => $customer];
        }));
    }

    /** Whether the code this person typed still stands for this customer and reward. */
    public static function isHeld(int $id, int $customerId, int $rewardId, ?int $card, int $userId): bool
    {
        $s = Db::pdo()->prepare('SELECT 1 FROM reward_codes c JOIN loyalty_accounts a ON a.id = c.account_id WHERE c.id = ? AND a.customer_id = ? AND c.reward_id = ? AND c.sticker_reward_id <=> ? AND c.claimed_by = ? AND c.expires_at >= ?');
        $s->execute([$id, $customerId, $rewardId, $card, $userId, PaymentService::now()]);
        return (bool) $s->fetchColumn();
    }

    /** Where the customer's own code stands, for their page: "open", "typed", or null when it ended. @return array{state:?string, expires_at:?string} */
    public static function state(int $id, int $customerId): array
    {
        $s = Db::pdo()->prepare('SELECT c.claimed_by, c.expires_at FROM reward_codes c JOIN loyalty_accounts a ON a.id = c.account_id WHERE c.id = ? AND a.customer_id = ? AND c.expires_at >= ?');
        $s->execute([$id, $customerId, PaymentService::now()]);
        $c = $s->fetch();
        return $c ? ['state' => $c['claimed_by'] === null ? 'open' : 'typed', 'expires_at' => (string) $c['expires_at']] : ['state' => null, 'expires_at' => null];
    }

    private static function hash(string $code): string
    {
        return hash('sha256', 'tto-reward|' . $code);
    }

    private static function in(int $minutes): string
    {
        return Clock::now()->setTimezone(Hours::tz())->modify("+$minutes minutes")->format('Y-m-d H:i:s');
    }
}
