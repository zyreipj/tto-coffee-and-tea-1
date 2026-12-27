<?php
declare(strict_types=1);

namespace Tto\Customer;

use Tto\Db;
use Tto\Mail\Deliveries;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * What a customer wants to hear about, and the only place that changes it (docs/modules/MESSAGES.md, "The choices"). Every change is
 * saved with its time, the page it was made on and the words that were shown there. One choice never changes another.
 */
final class Consent
{
    /** choice => its field in customers */
    public const CHOICES = ['points_messages' => 'points_messages', 'news_in_account' => 'news_in_account', 'news_by_email' => 'marketing_opt_in', 'reminder_emails' => 'reminder_emails'];

    /** The kinds of optional email => the choice that allows them */
    public const EMAILS = ['news' => 'news_by_email', 'reminder' => 'reminder_emails'];

    /** page => the choices on it => [the words next to the box or button, the words below it] */
    public const WORDS = [
        'messages_page' => [
            'points_messages' => ['Messages about my points, stickers, rewards and invitations', 'Switching this off changes no points, and your Rewards page still shows everything. Your orders always have their line here.'],
            'news_in_account' => ["T'TO news and offers on this page", 'Each one is shown here until its last day. This sends you no email.'],
            'news_by_email' => ["Email me T'TO news and offers", 'To the email address of your account. Every email has a link to stop them.'],
            'reminder_emails' => ['Email me before my points or rewards end', 'For points, sticker campaigns and full cards that end soon. It can come late, so check your Rewards page too. Every email has a link to stop them.'],
        ],
        'registering' => ['news_by_email' => ["Email me T'TO news and offers", 'Optional. You can change this at any time on your Messages page.']],
        'stop_link' => [
            'news_by_email' => ['Stop news emails', "You won't get T'TO news and offers by email any more, also not the ones that are waiting to be sent."],
            'reminder_emails' => ['Stop reminder emails', "You won't get emails before your points or rewards end any more, also not the ones that are waiting to be sent."],
        ],
    ];

    /** Travels with a form, so a choice is never saved with other words than the customer saw. */
    public static function version(string $place): string
    {
        return substr(hash('sha256', json_encode(self::WORDS[$place], JSON_THROW_ON_ERROR)), 0, 12);
    }

    /** @return array<string,bool>|null null when the account is gone */
    public static function of(int $customerId): ?array
    {
        $s = Db::pdo()->prepare('SELECT ' . self::fields() . ' FROM customers WHERE id = ?');
        $s->execute([$customerId]);
        return self::read($s->fetch());
    }

    /**
     * Changes only the choices named here. Stopping an email also takes the waiting ones off the list, in the same save.
     * @param array<string,bool> $set choice => on or off @param 'messages_page'|'registering'|'stop_link' $place
     * @return array<string,bool> the ones that really changed
     */
    public static function set(int $customerId, array $set, string $place): array
    {
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($customerId, $set, $place): array {
            $s = $pdo->prepare('SELECT ' . self::fields() . ' FROM customers WHERE id = ? FOR UPDATE');
            $s->execute([$customerId]);
            $was = self::read($s->fetch());
            $changed = $was === null ? [] : array_filter($set, static fn (bool $on, string $choice): bool => $was[$choice] !== $on, ARRAY_FILTER_USE_BOTH);
            $now = PaymentService::now();
            foreach ($changed as $choice => $on) {
                $words = implode('. ', self::WORDS[$place][$choice]);
                $pdo->prepare('UPDATE customers SET ' . self::CHOICES[$choice] . ' = ?' . ($choice === 'news_by_email' ? ', marketing_changed_at = ' . $pdo->quote($now) : '') . ' WHERE id = ?')->execute([$on ? 1 : 0, $customerId]);
                $pdo->prepare('INSERT INTO consent_changes (customer_id, choice, is_on, place, wording, changed_at) VALUES (?, ?, ?, ?, ?, ?)')->execute([$customerId, $choice, $on ? 1 : 0, $place, $words, $now]);
                $kind = array_search($choice, self::EMAILS, true);
                if (!$on && $kind !== false) {
                    Deliveries::drop($pdo, 'customer_id = ? AND kind = ?', [$customerId, $kind]);
                }
            }
            return $changed;
        }));
    }

    /** How many customers have each choice on now, and how many customers there are ('all'). @return array<string,int> */
    public static function totals(): array
    {
        $sum = implode(', ', array_map(static fn (string $choice, string $field): string => "COALESCE(SUM($field), 0) AS $choice", array_keys(self::CHOICES), self::CHOICES));
        return array_map('intval', Db::pdo()->query("SELECT COUNT(*) AS `all`, $sum FROM customers")->fetch());
    }

    private static function fields(): string
    {
        return implode(', ', array_map(static fn (string $choice, string $field): string => "$field AS $choice", array_keys(self::CHOICES), self::CHOICES));
    }

    /** @param array<string,mixed>|false $row @return array<string,bool>|null */
    private static function read(array|false $row): ?array
    {
        return $row === false ? null : array_map(static fn (mixed $v): bool => (int) $v === 1, $row);
    }
}
