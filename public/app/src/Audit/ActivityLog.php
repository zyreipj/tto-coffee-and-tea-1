<?php
declare(strict_types=1);

namespace Tto\Audit;

use Tto\Branch;
use Tto\Db;
use Tto\Payment\Payments;
use Tto\Report\Period;

defined('TTO_PUBLIC') || exit;

/** Reading the activity records. Audit adds them; nothing changes or deletes them. ActivityText puts them in plain words. */
final class ActivityLog
{
    public const PAGE = 50;

    /**
     * One page, newest first, in plain words. There is one more than PAGE when an older page follows.
     * @param string $group from ActivityText::GROUPS, or '' for every kind @param ?int $member only what this team member did
     * @param ?int $orderId only this order and its payments, on any day @return list<array<string,mixed>> from ActivityText::of()
     */
    public static function search(Period $period, string $group = '', ?int $member = null, ?int $orderId = null, int $page = 1): array
    {
        $where = ['COALESCE(a.branch_id, ?) = ?'];
        $args = [Branch::currentId(), $period->branch];
        if ($orderId === null) {
            $where[] = 'a.created_at >= ? AND a.created_at < ?';
            array_push($args, ...array_slice($period->forPayments(), 1));
        } else {
            $s = Db::pdo()->prepare('SELECT id FROM payments WHERE order_id = ?');
            $s->execute([$orderId]);
            $payments = array_map('intval', $s->fetchAll(\PDO::FETCH_COLUMN));
            $where[] = "(a.subject_type = 'order' AND a.subject_id = ?" . ($payments === [] ? '' : " OR a.subject_type = 'payment' AND a.subject_id IN (" . implode(', ', $payments) . ')') . ')';
            $args[] = $orderId;
        }
        if (isset(ActivityText::GROUPS[$group])) {
            $starts = ActivityText::GROUPS[$group][1];
            $where[] = '(' . implode(' OR ', array_fill(0, count($starts), 'a.action LIKE ?')) . ')';
            array_push($args, ...array_map(static fn (string $start): string => "$start.%", $starts));
        }
        if ($member !== null) {
            $where[] = "a.actor_type = 'team' AND a.actor_id = ?";
            $args[] = $member;
        }
        $s = Db::pdo()->prepare('SELECT a.created_at, a.actor_type, a.actor_id, a.action, a.subject_type, a.subject_id, a.details FROM audit_logs a WHERE ' . implode(' AND ', $where)
            . ' ORDER BY a.created_at DESC, a.id DESC LIMIT ' . (self::PAGE + 1) . ' OFFSET ' . max(0, $page - 1) * self::PAGE);
        $s->execute($args);
        $rows = $s->fetchAll();
        $names = self::names($rows);
        return array_map(static fn (array $r): array => ActivityText::of($r, $names), $rows);
    }

    /** Everyone with a team account, also when it's turned off. @return array<int,string> names by id */
    public static function team(): array
    {
        return Db::pdo()->query('SELECT id, name FROM users ORDER BY name, id')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    /** The order with this number in this branch, typed as "TTO-0012" or "12". @return array{number: string, id: ?int} id is null when there is none */
    public static function order(string $typed, int $branch): array
    {
        $number = Payments::orderNumber($typed);
        $s = Db::pdo()->prepare('SELECT id FROM orders WHERE order_number = ? AND COALESCE(branch_id, ?) = ?');
        $s->execute([$number ?? '', Branch::currentId(), $branch]);
        $id = $s->fetchColumn();
        return ['number' => $number ?? $typed, 'id' => $id === false ? null : (int) $id];
    }

    /** The names behind the numbers in the records. @param list<array<string,mixed>> $rows @return array<string, array<int|string,string>> */
    private static function names(array $rows): array
    {
        $pairs = static fn (string $sql): array => Db::pdo()->query($sql)->fetchAll(\PDO::FETCH_KEY_PAIR);
        $numbers = static function (string $type, string $sql) use ($rows, $pairs): array {
            $ids = array_unique(array_map('intval', array_column(array_filter($rows, static fn (array $r): bool => $r['subject_type'] === $type), 'subject_id')));
            return $ids === [] ? [] : $pairs($sql . ' IN (' . implode(', ', $ids) . ')');
        };
        return [
            'team' => self::team(),
            'roles' => $pairs('SELECT code, name FROM roles'),
            'branches' => $pairs('SELECT id, name FROM branches'),
            'devices' => $pairs('SELECT id, name FROM devices'),
            'groups' => $pairs('SELECT id, name FROM categories'),
            'rewards' => $pairs('SELECT id, name FROM loyalty_rewards'),
            'campaigns' => $pairs('SELECT id, name FROM sticker_campaigns'),
            'orders' => $numbers('order', 'SELECT id, order_number FROM orders WHERE id'),
            'payments' => $numbers('payment', 'SELECT p.id, o.order_number FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.id'),
        ];
    }
}
