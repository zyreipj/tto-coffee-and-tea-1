<?php
declare(strict_types=1);

namespace Tto\Loyalty;

use Tto\Audit\Audit;
use Tto\Db;
use Tto\Menu\Menu;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * How points are collected and when they expire (docs/modules/LOYALTY.md). Every saved change is a new
 * version; the newest one is in force, and an order keeps the version it was placed under.
 */
final class Rules
{
    /** At least 2, so the 30 days' notice below always fits. */
    public const MIN_EXPIRY_MONTHS = 2;
    public const MAX_EXPIRY_MONTHS = 60;

    /** A shorter expiry never takes effect sooner than this after it was saved. */
    public const NOTICE_DAYS = 30;

    /** @return array<string,mixed> the version in force */
    public static function current(): array
    {
        return self::read(Db::pdo()->query('SELECT * FROM loyalty_rules ORDER BY id DESC LIMIT 1')->fetch() ?: throw new \RuntimeException('No points rules. Run the migrations.'));
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM loyalty_rules WHERE id = ?');
        $s->execute([$id]);
        $r = $s->fetch();
        return $r ? self::read($r) : null;
    }

    /** @return list<array<string,mixed>> oldest first, each with 'saved_by' */
    public static function versions(): array
    {
        return array_map([self::class, 'read'], Db::pdo()->query('SELECT r.*, u.name AS saved_by FROM loyalty_rules r LEFT JOIN users u ON u.id = r.created_by ORDER BY r.id')->fetchAll());
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private static function read(array $r): array
    {
        foreach (['id', 'is_on', 'pesos_per_point', 'minimum_order'] as $k) {
            $r[$k] = (int) $r[$k];
        }
        $r['expiry_months'] = $r['expiry_months'] === null ? null : (int) $r['expiry_months'];
        $r['category_ids'] = $r['category_ids'] === '' ? [] : array_map('intval', explode(',', (string) $r['category_ids']));
        return $r;
    }

    /** "drinks, tea and pastries" @param array<string,mixed> $rules */
    public static function groupNames(array $rules): string
    {
        $names = array_values(array_map(static fn (array $c): string => mb_strtolower((string) $c['name']), array_filter(Menu::categories(), static fn (array $c): bool => in_array((int) $c['id'], $rules['category_ids'], true))));
        return self::listed($names) ?: 'nothing';
    }

    /** "a, b and c" @param list<string> $names */
    public static function listed(array $names): string
    {
        $last = (string) array_pop($names);
        return $names === [] ? $last : implode(', ', $names) . ' and ' . $last;
    }

    /**
     * The points for an order, all in centavos, rounded down.
     * @param array<string,mixed> $rules
     * @param int $items items in collecting groups, still on the order
     * @param int $refunds money given back that isn't for one item
     * @param int $kept what the café keeps for the whole order
     * @param int $reward what a reward took off those items: nobody paid for that
     */
    public static function points(array $rules, int $items, int $refunds, int $kept, int $reward = 0): int
    {
        if ($rules['is_on'] !== 1 || $kept <= 0 || $kept < $rules['minimum_order'] * 100) {
            return 0;
        }
        return intdiv(max(0, min($items - $reward - $refunds, $kept)), $rules['pesos_per_point'] * 100);
    }

    /**
     * The last day a balance can be used, or null when it doesn't expire. A longer time counts at once.
     * A shorter one never ends sooner than NOTICE_DAYS after it was saved, and never extends a balance.
     * @param string $lastActivity "2026-12-01 10:00:00" @param list<array<string,mixed>> $versions from versions()
     */
    public static function lastDay(string $lastActivity, array $versions): ?string
    {
        $from = new \DateTimeImmutable(substr($lastActivity, 0, 10));
        $never = '9999-12-31';
        $day = null;
        foreach ($versions as $v) {
            $new = $v['expiry_months'] === null ? $never : self::addMonths($from, $v['expiry_months'])->format('Y-m-d');
            if ($day === null || (string) $v['created_at'] <= $lastActivity) {
                $day = $new;
                continue;
            }
            $saved = substr((string) $v['created_at'], 0, 10);
            if ($day < $saved) {
                break; // it had already expired when these rules were saved
            }
            $notice = (new \DateTimeImmutable($saved))->modify('+' . self::NOTICE_DAYS . ' days')->format('Y-m-d');
            $day = $new < $day ? min($day, max($new, $notice)) : $new;
        }
        return $day === $never ? null : $day;
    }

    /** The same day of the month, or that month's last day: 31 August plus 6 months is 28 February. */
    private static function addMonths(\DateTimeImmutable $from, int $months): \DateTimeImmutable
    {
        $first = $from->modify('first day of this month')->modify("+$months months");
        return $first->modify('+' . (min((int) $from->format('j'), (int) $first->format('t')) - 1) . ' days');
    }

    /** @param array<string,mixed> $in @return array{data: array<string,mixed>, errors: array<string,string>} */
    public static function validate(array $in): array
    {
        $text = static fn (string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $number = static fn (string $k, int $min, int $max): ?int => preg_match('/^\d{1,6}$/', $text($k)) && (int) $text($k) >= $min && (int) $text($k) <= $max ? (int) $text($k) : null;
        $groups = array_values(array_intersect(array_map('intval', array_column(Menu::categories(), 'id')), array_map('intval', array_filter((array) ($in['groups'] ?? []), 'is_scalar'))));
        sort($groups);
        $errors = [];
        $on = $text('is_on') === '1' ? 1 : 0;
        $per = $number('pesos_per_point', 1, 10000);
        if ($per === null) {
            $errors['pesos_per_point'] = 'Enter whole pesos from 1 to 10,000, like 20.';
        }
        $minimum = $text('minimum_order') === '' ? 0 : $number('minimum_order', 0, 100000);
        if ($minimum === null) {
            $errors['minimum_order'] = 'Enter whole pesos, or leave it empty.';
        }
        $months = $text('expiry_months') === '' ? null : $number('expiry_months', self::MIN_EXPIRY_MONTHS, self::MAX_EXPIRY_MONTHS);
        if ($months === null && $text('expiry_months') !== '') {
            $errors['expiry_months'] = 'Enter ' . self::MIN_EXPIRY_MONTHS . ' to ' . self::MAX_EXPIRY_MONTHS . ' months, or leave it empty so points never expire.';
        }
        if ($on === 1 && $groups === []) {
            $errors['groups'] = 'Choose at least one menu group.';
        }
        return ['errors' => $errors, 'data' => ['is_on' => $on, 'pesos_per_point' => $per ?? $text('pesos_per_point'), 'minimum_order' => $minimum ?? $text('minimum_order'), 'category_ids' => $groups, 'expiry_months' => $months ?? $text('expiry_months')]];
    }

    /**
     * Saves a new version. Nothing already collected is worked out again.
     * @param array<string,mixed> $d from validate(), without errors @param int $seen the version the person was looking at
     * @return array{ok: bool, message: string}
     */
    public static function save(array $d, int $seen, int $userId): array
    {
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($d, $seen, $userId): array {
            $was = self::read($pdo->query('SELECT * FROM loyalty_rules ORDER BY id DESC LIMIT 1 FOR UPDATE')->fetch());
            if ($was['id'] !== $seen) {
                return ['ok' => false, 'message' => 'The rules were changed on another screen. Check them, then save again. Nothing was saved.'];
            }
            $d['expiry_months'] = $d['expiry_months'] === '' ? null : $d['expiry_months'];
            $changed = array_filter(array_keys($d), static fn (string $k): bool => $d[$k] !== $was[$k]);
            if ($changed === []) {
                return ['ok' => true, 'message' => 'Nothing changed.'];
            }
            $pdo->prepare('INSERT INTO loyalty_rules (is_on, pesos_per_point, minimum_order, category_ids, expiry_months, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$d['is_on'], $d['pesos_per_point'], $d['minimum_order'], implode(',', $d['category_ids']), $d['expiry_months'], $userId, PaymentService::now()]);
            $id = (int) $pdo->lastInsertId();
            $details = [];
            foreach ($changed as $k) {
                $details[$k] = ['from' => $was[$k], 'to' => $d[$k]];
            }
            Audit::recordAs('team', $userId, 'loyalty.rules_changed', 'loyalty_rules', $id, $details);
            return ['ok' => true, 'message' => $d['is_on'] !== $was['is_on'] ? ($d['is_on'] === 1 ? 'Points are on. Orders placed from now on collect.' : 'Points are off. New orders don\'t collect.') : 'The rules are saved. They count for orders placed from now on.'];
        }));
    }
}
