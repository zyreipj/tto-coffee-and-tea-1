<?php
declare(strict_types=1);

namespace Tto\Message;

use Tto\Db;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\News\News;
use Tto\Order\OrderService;

defined('TTO_PUBLIC') || exit;

/**
 * Reminders of a last day that is near (docs/modules/MESSAGES.md). They are made when the customer signs in or opens
 * their account, because the hosting plan runs no scheduled jobs. Each last day is reminded of once. A reminder
 * goes away when it stops being true, such as when more points moved the day.
 * News that customers can see now becomes a message at the same moments, for those who chose it.
 */
final class Reminders
{
    // Demo settings approved on 25 Dec 2026
    public const POINTS_DAYS = 14;
    public const CARD_DAYS = 7;

    /** Never keeps a customer from their account. */
    public static function make(int $customerId): void
    {
        try {
            $r = self::now($customerId);
            if (Messages::reminded($customerId, $r['due'], $r['true'])) {
                return;
            }
            OrderService::retryOnce(static fn () => Db::tx(static function (\PDO $pdo) use ($customerId): void {
                if (LoyaltyService::lockAccount($pdo, $customerId) === null) {
                    return; // deleted meanwhile
                }
                Messages::lockCustomer($pdo, $customerId);
                $r = self::now($customerId);
                Messages::remind($pdo, $customerId, $r['due'], $r['true']);
            }));
        } catch (\Throwable $e) {
            error_log('[tto] reminders: ' . $e->getMessage());
        }
    }

    /** Every reminder that is due today, whatever the customer chose to see in the account. @return array<string,array{0:string, 1:array<string,mixed>}> key => [kind, details] */
    public static function due(int $customerId): array
    {
        return self::now($customerId)['all'];
    }

    /**
     * What to remind this customer of today, and a test of whether an earlier reminder still holds.
     * @return array{due: array<string,array{0:string, 1:array<string,mixed>}>, all: array<string,array{0:string, 1:array<string,mixed>}>, true: callable(string): bool}
     */
    private static function now(int $customerId): array
    {
        $today = Campaigns::today();
        $near = static fn (string $day, int $days): bool => $day >= $today && $day <= (new \DateTimeImmutable($today))->modify("+$days days")->format('Y-m-d');
        $due = $true = [];
        $add = static function (string $subject, string $kind, string $day, array $details, bool $now) use (&$due, &$true): void {
            $true[] = "$subject:$day";
            if ($now) {
                $due["$subject:$day"] = [$kind, $details + ['day' => $day]];
            }
        };
        $points = LoyaltyService::balance($customerId);
        if ($points['last_day'] !== null) {
            $add('points_ending', 'points_ending', $points['last_day'], ['points' => $points['balance']], $near($points['last_day'], self::POINTS_DAYS));
        }
        foreach (Campaigns::cards($customerId, true) as $c) {
            $of = ['campaign' => $c['id']];
            if ($c['on_card'] !== null && !in_array($c['state'], ['off', 'stopped'], true)) {
                $add('campaign_ending:' . $c['id'], 'campaign_ending', (string) $c['last_day'], $of, $c['state'] === 'running' && $near((string) $c['last_day'], self::CARD_DAYS));
            }
            foreach ($c['rewards'] as $w) {
                if ($w['status'] === 'ready') {
                    $add('card_ending:' . $w['id'], 'card_ending', (string) $c['reward_last_day'], $of, $near((string) $c['reward_last_day'], self::CARD_DAYS));
                }
            }
        }
        $news = [];
        if (Messages::wantsNews($customerId)) {
            foreach (News::current() as $n) {
                $news['news:' . $n['id']] = ['news', ['news' => $n['id']]];
            }
        }
        return [
            'due' => (Messages::wantsPoints($customerId) ? $due : []) + $news,
            'all' => $due,
            'true' => static function (string $key) use ($true, $points): bool {
                // Points that did end on that day keep their reminder, as history.
                return in_array($key, $true, true) || str_starts_with($key, 'news:') || preg_match('/^points_ending:(.+)$/', $key, $m) === 1 && $points['id'] !== null && LoyaltyService::endedOn($points['id'], $m[1]);
            },
        ];
    }
}
