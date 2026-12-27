<?php
declare(strict_types=1);

namespace Tto\Customer;

use Tto\Audit\Audit;
use Tto\Auth\Users;
use Tto\Db;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rules;
use Tto\Mail\Mailer;
use Tto\Order\Actor;
use Tto\Order\Orders;
use Tto\Order\OrderService;
use Tto\Referral\Referrals;

defined('TTO_PUBLIC') || exit;

/** Customer accounts (table customers): the profile, order history and closing an account. */
final class Customers
{
    // Decision D7, 24 Dec 2026
    public const CLOSE_AFTER_MONTHS = 24;
    public const NOTICE_DAYS = 30;

    /** @return array<string,mixed>|null without the password hash */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare('SELECT id, name, email, phone, points_messages, news_in_account, created_at, last_login_at FROM customers WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /** @return array<string,mixed>|null with the password hash */
    public static function findByEmail(string $email): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM customers WHERE email = ?');
        $s->execute([Users::normaliseEmail($email)]);
        return $s->fetch() ?: null;
    }

    /**
     * For the counter, when a customer asks for their account to be used. Only a full email or mobile
     * number finds one, and only what the cashier needs to check comes back.
     * @return array{customer: ?array{id:int, name:string, email:string}, error: ?string} email is partly hidden
     */
    public static function lookUp(string $text): array
    {
        $phone = Orders::normalisePhone($text);
        if ($phone === null && !str_contains($text, '@')) {
            return ['customer' => null, 'error' => 'Enter the full email or mobile number.'];
        }
        $s = Db::pdo()->prepare('SELECT id, name, email FROM customers WHERE ' . ($phone !== null ? 'phone' : 'email') . ' = ? LIMIT 2');
        $s->execute([$phone ?? Users::normaliseEmail($text)]);
        $found = $s->fetchAll();
        if (count($found) !== 1) {
            return ['customer' => null, 'error' => $found === [] ? 'No account uses that. Check it with the customer, or go on without an account.' : 'More than one account uses that number. Ask for the email.'];
        }
        return ['customer' => ['id' => (int) $found[0]['id'], 'name' => (string) $found[0]['name'], 'email' => self::hideEmail((string) $found[0]['email'])], 'error' => null];
    }

    /** What the cashier may see of a customer whose reward code they typed. @return array{id:int, name:string, email:string}|null */
    public static function forCounter(int $id): ?array
    {
        $c = self::find($id);
        return $c === null ? null : ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'email' => self::hideEmail((string) $c['email'])];
    }

    /** "mika@example.com" as "m•••@example.com" */
    private static function hideEmail(string $email): string
    {
        return mb_substr($email, 0, 1) . '•••' . strstr($email, '@');
    }

    /** @param array<string,mixed> $in @return array{data: array<string,mixed>, errors: array<string,string>} */
    public static function validateProfile(array $in): array
    {
        $text = static fn (string $k): string => is_string($in[$k] ?? null) ? trim(preg_replace('/\s+/', ' ', $in[$k]) ?? '') : '';
        $errors = [];
        $name = $text('name');
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = 'Enter a name of up to 60 characters.';
        }
        $raw = $text('phone');
        $phone = $raw === '' ? null : Orders::normalisePhone($raw);
        if ($raw !== '' && $phone === null) {
            $errors['phone'] = 'Enter a full mobile number, like 0917 123 4567, or leave it empty.';
        }
        return ['errors' => $errors, 'data' => ['name' => $name, 'phone' => $phone, 'phone_raw' => $raw, 'marketing' => ($in['marketing'] ?? '') === '1']];
    }

    /** @param array<string,mixed> $d from validateProfile() */
    public static function create(string $email, array $d, string $password): int
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        return Db::tx(static function (\PDO $pdo) use ($email, $d, $hash): int {
            $pdo->prepare('INSERT INTO customers (name, email, phone, password_hash, marketing_changed_at) VALUES (?, ?, ?, ?, NOW())')->execute([$d['name'], Users::normaliseEmail($email), $d['phone'], $hash]);
            $id = (int) $pdo->lastInsertId();
            if ($d['marketing']) {
                Consent::set($id, ['news_by_email' => true], 'registering');
            }
            return $id;
        });
    }

    /** The name and number only: what a customer wants to hear about changes in Consent. @param array<string,mixed> $d from validateProfile() */
    public static function updateProfile(int $id, array $d): void
    {
        Db::pdo()->prepare('UPDATE customers SET name = ?, phone = ? WHERE id = ?')->execute([$d['name'], $d['phone'], $id]);
    }

    /** Every session with the old password is signed out (CustomerAuth checks a fingerprint). */
    public static function setPassword(int $id, string $password): void
    {
        Db::tx(static function (\PDO $pdo) use ($id, $password): void {
            $pdo->prepare('UPDATE customers SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            Audit::recordCustomer($id, 'customer.new_password');
        });
    }

    /** @return list<array<string,mixed>> newest first, each with 'summary' */
    public static function orders(int $id, int $limit = 50): array
    {
        $s = Db::pdo()->prepare(
            "SELECT o.order_number, o.public_token, o.status, o.total, o.payment_status, o.created_at,
                    (SELECT h.actor_type FROM order_status_history h WHERE h.order_id = o.id AND h.to_status = 'cancelled' ORDER BY h.id DESC LIMIT 1) AS cancelled_by,
                    (SELECT GROUP_CONCAT(CONCAT(i.quantity, ' × ', i.product_name) ORDER BY i.id SEPARATOR ', ') FROM order_items i WHERE i.order_id = o.id AND (o.status = 'cancelled' OR NOT i.prep_status <=> 'cancelled')) AS summary
             FROM orders o WHERE o.customer_id = ? ORDER BY o.id DESC LIMIT " . $limit
        );
        $s->execute([$id]);
        return $s->fetchAll();
    }

    /** What stays of a customer who got points as an invited friend, for the delete page and the notice before closing. */
    public static function keptAfterReward(): string
    {
        return 'You got points as an invited friend. After the account is deleted we keep a scrambled code of your email address for ' . Referrals::KEEP_MONTHS . " months, only so the same address can't get them twice.";
    }

    /**
     * Deletes the account and its personal details. Past orders keep their number, items and total
     * for the café's records, without the name, phone or notes. An order still being made keeps
     * them until 30 days after it's finished, like a guest order. The points balance and sticker cards end for good, and
     * the messages and choices go with the account (a foreign key). So do waiting emails; the ones already sent stay for the
     * totals, without the customer.
     * Locks the orders, then the points account, like every other change. The orders are changed one by one, by their id: a
     * condition on the customer let the database read other customers' orders too, and it then refused when one of
     * those had just changed (error 1020).
     */
    public static function delete(int $id, string $reason): void
    {
        OrderService::retryOnce(static fn () => Db::tx(static function (\PDO $pdo) use ($id, $reason): void {
            $lock = static function (string $sql) use ($pdo, $id): array {
                $s = $pdo->prepare($sql . ' FOR UPDATE');
                $s->execute([$id]);
                return $s->fetchAll(\PDO::FETCH_COLUMN);
            };
            $items = $pdo->prepare("UPDATE order_items SET note = '' WHERE order_id = ?");
            $order = $pdo->prepare("UPDATE orders SET customer_name = 'Removed', customer_phone = 'Removed', note = '', personal_data_removed_at = NOW() WHERE id = ? AND status IN ('picked_up', 'cancelled')");
            foreach ($lock('SELECT id FROM orders WHERE customer_id = ? ORDER BY id') as $orderId) {
                $order->execute([$orderId]);
                if ($order->rowCount() > 0) {
                    $items->execute([$orderId]);
                }
            }
            $account = LoyaltyService::close($pdo, $id, new Actor($reason === 'inactive' ? 'system' : 'customer', null, 'website'));
            $email = $lock('SELECT email FROM customers WHERE id = ?')[0] ?? null;
            if ($email === null) {
                return; // already deleted on another screen
            }
            Referrals::rememberFriend($pdo, (int) $account, $email);
            $pdo->prepare('DELETE FROM customer_links WHERE email = ?')->execute([$email]);
            $pdo->prepare('DELETE FROM customer_attempts WHERE email = ?')->execute([$email]);
            $pdo->prepare("DELETE FROM email_deliveries WHERE customer_id = ? AND state = 'waiting'")->execute([$id]);
            $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$id]); // orders.customer_id becomes empty
            Audit::recordCustomer($id, 'customer.deleted', ['reason' => $reason]);
        }));
    }

    /**
     * D7: an account without a sign-in for 24 months is closed, after an email 30 days before. Runs
     * when a team member signs in (no command line on the hosting plan), so only a few emails are
     * sent each time. An account is never closed without a notice that was sent.
     * @return array{notified:int, closed:int, tried:int} tried: how many emails were tried, for the most that go out at one sign-in
     */
    public static function closeInactive(int $maxEmails = 2): array
    {
        $pdo = Db::pdo();
        $last = 'COALESCE(last_login_at, created_at)';
        $cutoff = 'NOW() - INTERVAL ' . self::CLOSE_AFTER_MONTHS . ' MONTH';
        $out = ['notified' => 0, 'closed' => 0, 'tried' => 0];
        $due = $pdo->query("SELECT id FROM customers WHERE closing_notice_at <= NOW() - INTERVAL " . self::NOTICE_DAYS . " DAY AND $last < $cutoff LIMIT 50");
        foreach ($due->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            self::delete((int) $id, 'inactive');
            $out['closed']++;
        }
        $soon = $pdo->query("SELECT id, name, email FROM customers WHERE closing_notice_at IS NULL AND $last < $cutoff + INTERVAL " . self::NOTICE_DAYS . ' DAY ORDER BY id LIMIT ' . $maxEmails);
        foreach ($soon->fetchAll() as $c) {
            $points = LoyaltyService::balance((int) $c['id'])['balance'];
            $lost = [...($points > 0 ? [LoyaltyService::text($points)] : []), ...Campaigns::lostWith((int) $c['id'])];
            $sent = Mailer::send((string) $c['email'], "Your T'TO account will close in " . self::NOTICE_DAYS . ' days', 'Hi ' . $c['name'] . ",\n\n"
                . "You haven't signed in to your T'TO account for almost " . self::CLOSE_AFTER_MONTHS . " months. To protect your details, we'll close it and delete them in " . self::NOTICE_DAYS . " days.\n\n"
                . ($lost !== [] ? 'Your ' . Rules::listed($lost) . " will be lost too.\n\n" : '')
                . (Referrals::wasRewarded((int) $c['id']) ? self::keptAfterReward() . "\n\n" : '')
                . "To keep it, sign in once:\n\n" . absolute_url('/account/login') . "\n\nT'TO Coffee and Tea\n");
            $out['tried']++;
            if ($sent) {
                $pdo->prepare('UPDATE customers SET closing_notice_at = NOW() WHERE id = ?')->execute([(int) $c['id']]);
                $out['notified']++;
            }
        }
        return $out;
    }
}
