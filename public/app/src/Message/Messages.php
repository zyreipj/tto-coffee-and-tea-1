<?php
declare(strict_types=1);

namespace Tto\Message;

use Tto\Customer\CustomerAuth;
use Tto\Db;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Order\Orders;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * The messages in a customer's account, and the only place that writes them (docs/modules/MESSAGES.md). A message is saved
 * in the transaction of the change it is about, so neither exists without the other. Each event has one key, and
 * the database refuses a second message with it. A guest never has one.
 * Locks: the order, its items, its payment, the points account, then lock() here, before the first plain read.
 */
final class Messages
{
    public const PAGE = 30;
    public const KEEP_MONTHS = 12;

    /** Made by Reminders, and taken away when they stop being true. */
    public const REMINDERS = ['points_ending', 'campaign_ending', 'card_ending'];

    /**
     * Locks an order's customer and its message. Call it last of all locks. The customer stays readable, but can't be deleted
     * or changed meanwhile: a message points to them, so the database would refuse it.
     */
    public static function lock(\PDO $pdo, int $orderId): void
    {
        $s = $pdo->prepare('SELECT customer_id FROM orders WHERE id = ? FOR UPDATE');
        $s->execute([$orderId]);
        $customerId = (int) $s->fetchColumn();
        if ($customerId !== 0) {
            self::lockCustomer($pdo, $customerId);
            $s = $pdo->prepare('SELECT id FROM notifications WHERE customer_id = ? AND event_key = ? FOR UPDATE');
            $s->execute([$customerId, "order:$orderId"]);
            $s->fetchAll();
        }
    }

    /** Lock the points account first. */
    public static function lockCustomer(\PDO $pdo, int $customerId): void
    {
        $s = $pdo->prepare('SELECT id FROM customers WHERE id = ? LOCK IN SHARE MODE');
        $s->execute([$customerId]);
        $s->fetchAll();
    }

    /**
     * Brings the order's line up to date. Call it at the end of every change of a member's order, in its transaction.
     * @param list<'ready'|'cancelled'|'item'|'refund'> $look why the customer should look at it; it becomes unread
     */
    public static function order(\PDO $pdo, int $orderId, array $look = []): void
    {
        $s = $pdo->prepare('SELECT order_number, customer_id, status, payment_status, cancelled_reason FROM orders WHERE id = ? AND customer_id IS NOT NULL');
        $s->execute([$orderId]);
        $o = $s->fetch();
        if (!$o) {
            return;
        }
        $s = $pdo->prepare("SELECT (SELECT COUNT(DISTINCT order_item_id) FROM order_item_events WHERE order_id = ? AND reason IS NOT NULL) AS off,
            (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r JOIN payments p ON p.id = r.payment_id WHERE p.live_order_id = ?) AS back");
        $s->execute([$orderId, $orderId]);
        $n = $s->fetch();
        $cancelled = $o['status'] === 'cancelled';
        $by = $cancelled ? Orders::cancelledBy($orderId) : null;
        $was = self::find($pdo, (int) $o['customer_id'], "order:$orderId");
        $after = $o['status'] === 'picked_up' && in_array('refund', $look, true); // the last thing that can happen to an order
        $look = [...($was !== null && $was['read_at'] === null ? (array) ($was['details']['look'] ?? []) : []), ...$look];
        if ($o['status'] !== 'ready') {
            $look = array_diff($look, ['ready']); // undone, or handed over
        }
        $details = array_filter([
            'number' => $o['order_number'], 'status' => $o['status'], 'by' => $by === 'system' ? null : $by,
            'reason' => $by === 'team' ? (array_search($o['cancelled_reason'], MessageText::reasons(), true) ?: null) : null,
            'off' => $cancelled ? 0 : (int) $n['off'], 'back' => (int) $n['back'], 'all' => $o['payment_status'] === 'refunded',
            'after' => $after,
            'look' => $by === 'customer' ? [] : array_values(array_unique($look)),
        ] + ($o['status'] === 'picked_up' ? LoyaltyService::gave($orderId) : []));
        self::put($pdo, $was, (int) $o['customer_id'], 'order', "order:$orderId", $details, isset($details['look']), $orderId);
    }

    /** A full sticker card changed. It keeps one line. @param int $cardId in sticker_rewards */
    public static function card(\PDO $pdo, int $cardId, string $state): void
    {
        $s = $pdo->prepare('SELECT a.customer_id, e.campaign_id, c.points_messages FROM sticker_rewards w JOIN campaign_enrollments e ON e.id = w.enrollment_id JOIN loyalty_accounts a ON a.id = e.account_id JOIN customers c ON c.id = a.customer_id WHERE w.id = ?');
        $s->execute([$cardId]);
        $c = $s->fetch();
        if (!$c) {
            return; // the account is gone
        }
        $was = self::find($pdo, (int) $c['customer_id'], "card:$cardId");
        // A card given back with a cancelled order was full before, and the order's own line tells the customer.
        $news = $state === 'withdrawn' || $state === 'ready' && ($was === null ? !self::wasUsed($pdo, $cardId) : ($was['details']['state'] ?? '') !== 'used');
        $wanted = (int) $c['points_messages'] === 1;
        if ($was !== null || $wanted && $news) {
            self::put($pdo, $was, (int) $c['customer_id'], 'card', "card:$cardId", ['campaign' => (int) $c['campaign_id'], 'state' => $state], $wanted && $news);
        }
    }

    private static function wasUsed(\PDO $pdo, int $cardId): bool
    {
        $s = $pdo->prepare('SELECT 1 FROM reward_redemptions WHERE sticker_reward_id = ? LIMIT 1');
        $s->execute([$cardId]);
        return (bool) $s->fetchColumn();
    }

    /**
     * An order counted for an invitation, or doesn't any more. Each of the two customers keeps one line for it, which never says
     * anything about the other one.
     * @param 'invitation'|'invited' $kind for the friend, or for the customer who invited @param 'given'|'limit'|'taken_back'|'refused' $state
     */
    public static function invitation(\PDO $pdo, int $customerId, string $kind, int $referralId, string $state, int $points = 0): void
    {
        $was = self::find($pdo, $customerId, "$kind:$referralId");
        $wanted = self::wantsPoints($customerId);
        if ($was !== null || $wanted) {
            self::put($pdo, $was, $customerId, $kind, "$kind:$referralId", array_filter(['state' => $state, 'points' => $points]), $wanted);
        }
    }

    /** The café corrected points or stickers. @param 'points_corrected'|'stickers_corrected' $kind @param string $key one per correction @param array<string,mixed> $details */
    public static function corrected(\PDO $pdo, int $customerId, string $kind, string $key, array $details): void
    {
        if (self::wantsPoints($customerId)) {
            self::put($pdo, null, $customerId, $kind, "$kind:$key", $details, true);
        }
    }

    /**
     * Saves the reminders that are due and new news, and takes away the reminders that stopped being true. One that is already there is only kept up to date.
     * @param array<string,array{0:string, 1:array<string,mixed>}> $due key => [kind, details] @param callable(string): bool $true whether the reminder with this key is still true
     */
    public static function remind(\PDO $pdo, int $customerId, array $due, callable $true): void
    {
        foreach (self::reminders($customerId) as $key => $m) {
            if (!$true($key)) {
                $pdo->prepare('DELETE FROM notifications WHERE id = ?')->execute([$m['id']]);
            }
        }
        foreach ($due as $key => [$kind, $details]) {
            $was = self::find($pdo, $customerId, $key);
            self::put($pdo, $was, $customerId, $kind, $key, $details, $was === null || $was['read_at'] === null);
        }
    }

    /** Whether remind() would change nothing. @param array<string,array{0:string, 1:array<string,mixed>}> $due @param callable(string): bool $true */
    public static function reminded(int $customerId, array $due, callable $true): bool
    {
        $saved = self::reminders($customerId);
        foreach ($due as $key => [, $details]) {
            if (($saved[$key]['details'] ?? null) !== $details) {
                return false;
            }
        }
        return array_filter(array_keys($saved), static fn (string $key): bool => !$true($key)) === [];
    }

    /** @return array<string,array<string,mixed>> this customer's reminders and news, by key */
    private static function reminders(int $customerId): array
    {
        $s = Db::pdo()->prepare("SELECT event_key, id, details FROM notifications WHERE customer_id = ? AND kind IN ('news', '" . implode("', '", self::REMINDERS) . "') ORDER BY id");
        $s->execute([$customerId]);
        return array_map([self::class, 'decode'], array_column($s->fetchAll(), null, 'event_key'));
    }

    public static function wantsPoints(int $customerId): bool
    {
        $s = Db::pdo()->prepare('SELECT points_messages FROM customers WHERE id = ?');
        $s->execute([$customerId]);
        return (int) $s->fetchColumn() === 1;
    }

    public static function wantsNews(int $customerId): bool
    {
        $s = Db::pdo()->prepare('SELECT news_in_account FROM customers WHERE id = ?');
        $s->execute([$customerId]);
        return (int) $s->fetchColumn() === 1;
    }

    /** News that customers can see now (news w) that belongs to a message (notifications n). Takes today. */
    private const NEWS_NOW = "n.event_key = CONCAT('news:', w.id) AND w.ended_at IS NULL AND w.last_day >= ?";

    /** The news on this customer's page, newest first. Ended news isn't shown, and nothing is when they switched it off. @return list<array<string,mixed>> */
    public static function news(int $customerId): array
    {
        $s = Db::pdo()->prepare("SELECT n.id, n.version, n.read_at, w.title, w.body, w.last_day, w.published_at FROM notifications n JOIN customers c ON c.id = n.customer_id JOIN news w ON " . self::NEWS_NOW . "
            WHERE n.customer_id = ? AND n.kind = 'news' AND c.news_in_account = 1 ORDER BY w.id DESC");
        $s->execute([Campaigns::today(), $customerId]);
        return $s->fetchAll();
    }

    /**
     * A customer's messages without the news, newest first; one more than a page when there are older ones. 'token' is the link to
     * the order, only when it's this customer's own.
     * @return list<array<string,mixed>>
     */
    public static function page(int $customerId, int $page = 1): array
    {
        $s = Db::pdo()->prepare('SELECT n.id, n.kind, n.details, n.version, n.happened_at, n.read_at, o.public_token AS token FROM notifications n LEFT JOIN orders o ON o.id = n.order_id AND o.customer_id = n.customer_id
            WHERE n.customer_id = ? AND n.kind <> \'news\' ORDER BY n.happened_at DESC, n.id DESC LIMIT ' . (self::PAGE + 1) . ' OFFSET ' . max(0, $page - 1) * self::PAGE);
        $s->execute([$customerId]);
        return array_map([self::class, 'decode'], $s->fetchAll());
    }

    /** Marks the messages a customer was shown as read, except one that changed since. @param list<array<string,mixed>> $rows from page() or news() */
    public static function markRead(int $customerId, array $rows): void
    {
        $rows = array_values(array_filter($rows, static fn (array $m): bool => $m['read_at'] === null));
        if ($rows === []) {
            return;
        }
        $values = [PaymentService::now(), $customerId];
        foreach ($rows as $m) {
            array_push($values, (int) $m['id'], (int) $m['version']);
        }
        OrderService::retryOnce(static fn (): bool => Db::pdo()->prepare('UPDATE notifications SET read_at = ? WHERE customer_id = ? AND read_at IS NULL AND (' . implode(' OR ', array_fill(0, count($rows), '(id = ? AND version = ?)')) . ')')->execute($values));
    }

    public static function unread(int $customerId): int
    {
        $s = Db::pdo()->prepare("SELECT COUNT(*) FROM notifications n WHERE n.customer_id = ? AND n.read_at IS NULL
            AND (n.kind <> 'news' OR EXISTS (SELECT 1 FROM news w JOIN customers c ON c.id = n.customer_id AND c.news_in_account = 1 WHERE " . self::NEWS_NOW . '))');
        $s->execute([$customerId, Campaigns::today()]);
        return (int) $s->fetchColumn();
    }

    /** For the menu on every page: the number of unread messages, or null when no customer is signed in. It never breaks a page. */
    public static function forMenu(): ?int
    {
        try {
            $c = CustomerAuth::user();
            return $c === null ? null : self::unread((int) $c['id']);
        } catch (\Throwable $e) {
            error_log('[tto] unread messages: ' . $e->getMessage());
            return null;
        }
    }

    /** Runs when a team member signs in (no cron on the hosting plan). @return int how many were removed */
    public static function removeOld(int $max = 5000): int
    {
        $s = Db::pdo()->prepare('DELETE FROM notifications WHERE happened_at < ? - INTERVAL ' . self::KEEP_MONTHS . ' MONTH ORDER BY happened_at LIMIT ' . $max);
        $s->execute([PaymentService::now()]);
        return $s->rowCount();
    }

    /** The message with this key, locked. @return array<string,mixed>|null */
    private static function find(\PDO $pdo, int $customerId, string $key): ?array
    {
        // Looked up without a lock first: locking a row that isn't there would hold up other customers' messages.
        $s = $pdo->prepare('SELECT id FROM notifications WHERE customer_id = ? AND event_key = ?');
        $s->execute([$customerId, $key]);
        $id = $s->fetchColumn();
        if ($id === false) {
            return null;
        }
        $s = $pdo->prepare('SELECT id, details, read_at FROM notifications WHERE id = ? FOR UPDATE');
        $s->execute([$id]);
        $m = $s->fetch();
        return $m ? self::decode($m) : null;
    }

    /** @param array<string,mixed>|null $was from find() @param array<string,mixed> $details */
    private static function put(\PDO $pdo, ?array $was, int $customerId, string $kind, string $key, array $details, bool $unread, ?int $orderId = null): void
    {
        if (!$pdo->inTransaction() || array_diff_key($details, MessageText::DETAILS[$kind] ?? []) !== []) {
            throw new \LogicException("A message is saved with its change, and only with the details MessageText names ($kind).");
        }
        if ($was !== null && $was['details'] === $details && ($was['read_at'] === null) === $unread) {
            return;
        }
        $now = PaymentService::now();
        $json = json_encode($details, JSON_THROW_ON_ERROR);
        if ($was === null) {
            $pdo->prepare('INSERT INTO notifications (customer_id, order_id, kind, event_key, details, happened_at, read_at) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$customerId, $orderId, $kind, $key, $json, $now, $unread ? null : $now]);
            return;
        }
        $pdo->prepare('UPDATE notifications SET details = ?, version = version + 1, happened_at = ?, read_at = ? WHERE id = ?')->execute([$json, $now, $unread ? null : ($was['read_at'] ?? $now), $was['id']]);
    }

    /** @param array<string,mixed> $m @return array<string,mixed> */
    private static function decode(array $m): array
    {
        $d = json_decode((string) $m['details'], true);
        return ['details' => is_array($d) ? $d : []] + $m;
    }
}
