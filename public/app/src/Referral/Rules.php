<?php
declare(strict_types=1);

namespace Tto\Referral;

use Tto\Audit\Audit;
use Tto\Db;
use Tto\Loyalty\Rules as PointRules;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * The rules for inviting a friend (docs/modules/LOYALTY.md, "Invitations"). Every saved change is a new version; the
 * newest one is in force, and an invitation keeps the version its friend registered under.
 */
final class Rules
{
    /** field => the smallest and the largest number it can have */
    public const LIMITS = ['friend_points' => [1, 500], 'inviter_points' => [1, 500], 'minimum_order' => [1, 100000], 'days' => [1, 365], 'monthly_limit' => [1, 100]];

    /** @return array<string,mixed> the version in force */
    public static function current(): array
    {
        return self::read(Db::pdo()->query('SELECT * FROM referral_rules ORDER BY id DESC LIMIT 1')->fetch() ?: throw new \RuntimeException('No rules for invitations. Run the migrations.'));
    }

    /** @return list<array<string,mixed>> newest first, each with 'saved_by' */
    public static function versions(): array
    {
        return array_map([self::class, 'read'], Db::pdo()->query('SELECT r.*, u.name AS saved_by FROM referral_rules r LEFT JOIN users u ON u.id = r.created_by ORDER BY r.id DESC')->fetchAll());
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private static function read(array $r): array
    {
        foreach (['id', 'is_on', ...array_keys(self::LIMITS)] as $k) {
            $r[$k] = (int) $r[$k];
        }
        return $r;
    }

    /** @param array<string,mixed> $in @return array{data: array<string,mixed>, errors: array<string,string>} */
    public static function validate(array $in): array
    {
        $text = static fn (string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $data = ['is_on' => $text('is_on') === '1' ? 1 : 0];
        $errors = [];
        foreach (self::LIMITS as $k => [$min, $max]) {
            $ok = preg_match('/^\d{1,6}$/D', $text($k)) && (int) $text($k) >= $min && (int) $text($k) <= $max;
            $data[$k] = $ok ? (int) $text($k) : $text($k);
            if (!$ok) {
                $errors[$k] = 'Enter a whole number from ' . $min . ' to ' . number_format($max) . '.';
            }
        }
        return ['errors' => $errors, 'data' => $data];
    }

    /**
     * Saves a new version. Friends who already registered keep theirs.
     * @param array<string,mixed> $d from validate(), without errors @param int $seen the version the person was looking at
     * @return array{ok: bool, message: string}
     */
    public static function save(array $d, int $seen, int $userId): array
    {
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($d, $seen, $userId): array {
            $no = static fn (string $m): array => ['ok' => false, 'message' => $m . ' Nothing was saved.'];
            $was = self::read($pdo->query('SELECT * FROM referral_rules ORDER BY id DESC LIMIT 1 FOR UPDATE')->fetch());
            $changed = array_values(array_filter(array_keys($d), static fn (string $k): bool => $d[$k] !== $was[$k]));
            if ($changed === []) {
                return ['ok' => true, 'message' => 'Nothing changed.']; // also the same form sent twice
            }
            if ($was['id'] !== $seen) {
                return $no('The rules were changed on another screen. Check them, then save again.');
            }
            if ($d['is_on'] === 1 && $was['is_on'] === 0) {
                if (PointRules::current()['is_on'] !== 1) {
                    return $no('Turn on collecting points first, because the reward for an invitation is points.');
                }
                if (!Referrals::hasKey()) {
                    return $no('The server settings need a REFERRAL_KEY of at least ' . Referrals::KEY_LENGTH . ' characters before invitations can be turned on.');
                }
            }
            $pdo->prepare('INSERT INTO referral_rules (is_on, friend_points, inviter_points, minimum_order, days, monthly_limit, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$d['is_on'], $d['friend_points'], $d['inviter_points'], $d['minimum_order'], $d['days'], $d['monthly_limit'], $userId, PaymentService::now()]);
            $id = (int) $pdo->lastInsertId();
            $details = [];
            foreach ($changed as $k) {
                $details[$k] = ['from' => $was[$k], 'to' => $d[$k]];
            }
            Audit::recordAs('team', $userId, 'referral.rules_changed', 'referral_rules', $id, $details);
            return ['ok' => true, 'message' => $d['is_on'] === $was['is_on'] ? 'The rules are saved. They count for friends who register from now on.'
                : ($d['is_on'] === 1 ? 'Invitations are on. Customers can share their link.' : 'Invitations are off. Friends who already registered keep what they were promised.')];
        }));
    }
}
