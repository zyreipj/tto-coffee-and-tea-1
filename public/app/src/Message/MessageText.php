<?php
declare(strict_types=1);

namespace Tto\Message;

use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rules;
use Tto\Order\Status;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * A customer's message in plain words, made when the page is shown (docs/modules/MESSAGES.md). Only the details that a
 * kind names in DETAILS can be saved, and only those that look as expected are shown; a sentence without its
 * detail is left out. No kind has a detail for a name, phone, email, reference, note or private link.
 */
final class MessageText
{
    /** kind => its details and what each one looks like */
    public const DETAILS = [
        // look: why it's unread. back: centavos given back. all: everything was given back. after: given back after pickup.
        'order' => ['number' => '/^TTO-\d{4,10}$/', 'status' => '/^(new|preparing|ready|picked_up|cancelled)$/', 'by' => '/^(customer|team)$/', 'reason' => '/^[a-z_]+:[a-z_]+$/', 'off' => 'number', 'back' => 'number', 'all' => 'flag', 'after' => 'flag',
            'points' => 'number', 'stickers' => 'number', 'points_taken' => 'number', 'stickers_taken' => 'number', 'look' => 'list'],
        'card' => ['campaign' => 'number', 'state' => '/^(ready|withdrawn|used)$/'],
        'points_corrected' => ['points' => 'signed', 'reason' => '/^[a-z]+$/'],
        'stickers_corrected' => ['campaign' => 'number', 'stickers' => 'signed', 'reason' => '/^[a-z]+$/'],
        // For a friend who registered with a code, and for the customer who invited. Never which order, and never who
        'invitation' => ['state' => '/^(given|taken_back|refused)$/', 'points' => 'number'],
        'invited' => ['state' => '/^(given|limit|taken_back|refused)$/', 'points' => 'number'],
        'points_ending' => ['points' => 'number', 'day' => 'day'],
        'campaign_ending' => ['campaign' => 'number', 'day' => 'day'],
        'card_ending' => ['campaign' => 'number', 'day' => 'day'],
        // Which news. Its words are in the news table, and the Messages page shows them on their own.
        'news' => ['news' => 'number'],
    ];

    /** The chosen reasons for cancelling an order that a message may name => their words. A typed one is never here. @return array<string,string> */
    public static function reasons(): array
    {
        $out = [];
        foreach (['cancel' => Status::CANCEL_REASONS, 'refund' => PaymentService::REFUND_REASONS, 'void' => PaymentService::VOID_REASONS] as $from => $reasons) {
            foreach ($reasons as $k => $label) {
                if ($k !== 'other') {
                    $out["$from:$k"] = $label;
                }
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $m a row from Messages::page() @param bool $points whether the customer wants to hear about points and stickers @param array<int,string> $campaigns names by id */
    public static function of(array $m, bool $points, array $campaigns): string
    {
        $d = self::shown((string) $m['kind'], $m['details']);
        $campaign = $campaigns[$d['campaign'] ?? 0] ?? 'a sticker campaign';
        $why = static fn (array $reasons): string => (isset($reasons[$d['reason'] ?? '']) ? ': ' . mb_strtolower($reasons[$d['reason']]) : '') . '.';
        $over = isset($d['day']) && $d['day'] < Campaigns::today();
        $can = $over ? 'could' : 'can';
        $day = isset($d['day']) ? Campaigns::day($d['day']) : null;
        $text = match ((string) $m['kind']) {
            'order' => self::order($d, $points),
            'card' => match ($d['state'] ?? '') {
                'ready' => "Your card for $campaign is full. Its reward is on your Rewards page.",
                'withdrawn' => "Your full card for $campaign lost a sticker, so its reward can't be used now.",
                'used' => "You used your full card for $campaign.",
                default => null,
            },
            'points_corrected' => isset($d['points']) ? 'The café ' . ($d['points'] < 0 ? 'removed ' : 'added ') . LoyaltyService::text(abs($d['points'])) . $why(LoyaltyService::REASONS) : null,
            'stickers_corrected' => isset($d['stickers']) ? 'The café ' . ($d['stickers'] < 0 ? 'removed ' : 'added ') . LoyaltyService::stickerText(abs($d['stickers'])) . ($d['stickers'] < 0 ? ' from' : ' to') . " your card for $campaign" . $why(LoyaltyService::STICKER_REASONS) : null,
            'invitation' => match ($d['state'] ?? '') {
                'given' => 'Your order counted for your invitation.' . (isset($d['points']) ? ' You got ' . LoyaltyService::text($d['points']) . ' for it.' : ''),
                'taken_back' => 'Your order doesn\'t count for your invitation any more' . (isset($d['points']) ? ', so its ' . LoyaltyService::text($d['points']) . ($d['points'] === 1 ? ' was' : ' were') . ' taken back' : '') . '.',
                'refused' => 'Your invitation doesn\'t count, so it gave no points.',
                default => null,
            },
            'invited' => match ($d['state'] ?? '') {
                'given' => 'An invitation of yours counted.' . (isset($d['points']) ? ' You got ' . LoyaltyService::text($d['points']) . ' for it.' : ''),
                'limit' => 'An invitation of yours counted, but you had already reached the limit for that month, so it gave you no points.',
                'taken_back' => 'An invitation of yours doesn\'t count any more' . (isset($d['points']) ? ', so its ' . LoyaltyService::text($d['points']) . ($d['points'] === 1 ? ' was' : ' were') . ' taken back' : '') . '.',
                'refused' => 'One of your invitations doesn\'t count, so it gave no points.',
                default => null,
            },
            'points_ending' => isset($d['points'], $day) ? 'Your ' . LoyaltyService::text($d['points']) . " $can be used until $day." : null,
            'campaign_ending' => $day === null ? null : ($over ? "$campaign ended on $day." : "$campaign ends on $day. Orders placed until then count."),
            'card_ending' => $day === null ? null : "The reward of your full card for $campaign $can be used until $day.",
            'news' => isset($d['news']) ? "There is news from T'TO." : null,
            default => null,
        };
        return $text ?? ($m['kind'] === 'order' ? 'Something changed on one of your orders.' : 'Something changed on your Rewards page.');
    }

    /** The order's line: where it is now, then what changed on the way. @param array<string,mixed> $d */
    private static function order(array $d, bool $points): ?string
    {
        if (!isset($d['number'], $d['status'])) {
            return null;
        }
        $n = $d['number'];
        $given = static function (string $p, string $s) use ($d, $points): ?string {
            $all = array_filter([($d[$p] ?? 0) > 0 ? LoyaltyService::text($d[$p]) : null, ($d[$s] ?? 0) > 0 ? LoyaltyService::stickerText($d[$s]) : null]);
            return $points && $all !== [] ? Rules::listed(array_values($all)) : null;
        };
        $back = $d['back'] ?? 0;
        $all = !empty($d['all']);
        if (!empty($d['after']) && $back > 0) {
            $taken = $given('points_taken', 'stickers_taken');
            $one = ($d['points_taken'] ?? 0) + ($d['stickers_taken'] ?? 0) === 1;
            return ($all ? "Your payment for $n was given back." : Money::format($back) . " was given back for $n.") . ($taken === null ? '' : " $taken " . ($one ? 'was' : 'were') . ' taken back.');
        }
        $out = [match ($d['status']) {
            'new' => "$n was received.",
            'preparing' => "$n is being prepared.",
            'ready' => "$n is ready for pickup.",
            'picked_up' => "$n was picked up.",
            'cancelled' => ['customer' => "You cancelled $n.", 'team' => "$n was cancelled by the café."][$d['by'] ?? ''] ?? "$n was cancelled.",
        }];
        if (($d['off'] ?? 0) > 0) {
            $out[] = $d['off'] === 1 ? 'An item was taken off.' : $d['off'] . ' items were taken off.';
        }
        if ($d['status'] === 'cancelled' && isset(self::reasons()[$d['reason'] ?? ''])) {
            $out[] = 'Reason: ' . self::reasons()[$d['reason']] . '.';
        }
        if ($back > 0) {
            $out[] = $all ? 'Your payment was given back.' : Money::format($back) . ' was given back.';
        }
        if ($d['status'] === 'picked_up' && ($collected = $given('points', 'stickers')) !== null) {
            $out[] = "You collected $collected.";
        }
        return implode(' ', $out);
    }

    /** The details that may be shown and look as expected. @return array<string,mixed> */
    private static function shown(string $kind, mixed $details): array
    {
        $out = [];
        foreach (self::DETAILS[$kind] ?? [] as $k => $like) {
            $v = is_array($details) ? $details[$k] ?? null : null;
            $ok = match ($like) {
                'number' => is_int($v) && $v >= 0,
                'signed' => is_int($v) && $v !== 0,
                'flag' => is_bool($v),
                'list' => is_array($v),
                'day' => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)),
                default => is_string($v) && preg_match($like . 'D', $v) === 1,
            };
            if ($ok) {
                $out[$k] = $v;
            }
        }
        return $out;
    }
}
