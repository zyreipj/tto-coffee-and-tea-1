<?php
declare(strict_types=1);

namespace Tto\News;

use Tto\Audit\Audit;
use Tto\Db;
use Tto\Loyalty\Campaigns;
use Tto\Mail\Deliveries;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;
use Tto\Report\Period;

defined('TTO_PUBLIC') || exit;

/**
 * The café's news (docs/modules/MESSAGES.md, "News"): plain text with a last day. Customers who chose it see it on their
 * Messages page until the end of that day, in Manila. It can be ended, but never changed. Locks: the news, the customer, the email.
 */
final class News
{
    public const TITLE = 60;
    public const BODY = 300;
    public const MAX_DAYS = 365;

    /** What customers can see now, newest first. @return list<array<string,mixed>> */
    public static function current(): array
    {
        $s = Db::pdo()->prepare('SELECT * FROM news WHERE ended_at IS NULL AND last_day >= ? ORDER BY id DESC');
        $s->execute([Campaigns::today()]);
        return array_map([self::class, 'read'], $s->fetchAll());
    }

    /** @return list<array<string,mixed>> newest first */
    public static function all(int $limit = 100): array
    {
        return array_map([self::class, 'read'], Db::pdo()->query("SELECT * FROM news ORDER BY id DESC LIMIT $limit")->fetchAll());
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM news WHERE id = ?');
        $s->execute([$id]);
        $n = $s->fetch();
        return $n ? self::read($n) : null;
    }

    /** @param array<string,mixed> $n a row of news @return array<string,mixed> with 'state': showing, ended or over */
    public static function read(array $n): array
    {
        return ['id' => (int) $n['id'], 'state' => $n['ended_at'] !== null ? 'ended' : ($n['last_day'] < Campaigns::today() ? 'over' : 'showing')] + $n;
    }

    /** @param array<string,mixed> $in @return array{data: array{title:string, body:string, last_day:string}, errors: array<string,string>} */
    public static function validate(array $in): array
    {
        $text = static fn (string $k): string => is_string($in[$k] ?? null) && mb_check_encoding($in[$k], 'UTF-8') ? trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $in[$k])) : '';
        $d = ['title' => $text('title'), 'body' => $text('body'), 'last_day' => $text('last_day')];
        $errors = [];
        foreach (['title' => [self::TITLE, 'a title'], 'body' => [self::BODY, 'the news']] as $k => [$max, $what]) {
            if ($d[$k] === '' || mb_strlen($d[$k]) > $max) {
                $errors[$k] = "Enter $what of up to $max characters.";
            } elseif (self::contactDetails($d[$k])) {
                $errors[$k] = 'Leave out email addresses, phone numbers and reference numbers, so nobody\'s details end up in a message.';
            }
        }
        $today = Campaigns::today();
        $last = (new \DateTimeImmutable($today))->modify('+' . self::MAX_DAYS . ' days')->format('Y-m-d');
        if (Period::date($d['last_day']) === null || $d['last_day'] < $today || $d['last_day'] > $last) {
            $errors['last_day'] = 'Choose a day from today to ' . Campaigns::day($last) . '.';
        }
        return ['data' => $d, 'errors' => $errors];
    }

    /** An email address, a mobile number, or a long number like a payment reference. */
    private static function contactDetails(string $text): bool
    {
        return preg_match('/\S@\S|(?<!\d)(?:\+?63|0)[\s.()-]*9(?:[\s.()-]*\d){9}(?!\d)|\d{10}/', $text) === 1;
    }

    /**
     * The same form sent twice publishes it once.
     * @param array{title:string, body:string, last_day:string} $d from validate(), without errors @return array{id:int, message:string}
     */
    public static function publish(array $d, string $key, int $userId): array
    {
        $find = static function () use ($key): ?int {
            $s = Db::pdo()->prepare('SELECT id FROM news WHERE form_key = ?');
            $s->execute([$key]);
            return (int) $s->fetchColumn() ?: null;
        };
        $done = static fn (int $id): array => ['id' => $id, 'message' => 'This news is already published.'];
        if (($id = $find()) !== null) {
            return $done($id);
        }
        try {
            $id = OrderService::retryOnce(static fn (): int => Db::tx(static function (\PDO $pdo) use ($d, $key, $userId): int {
                $pdo->prepare('INSERT INTO news (title, body, last_day, form_key, published_at, published_by) VALUES (?, ?, ?, ?, ?, ?)')->execute([$d['title'], $d['body'], $d['last_day'], $key, PaymentService::now(), $userId]);
                $id = (int) $pdo->lastInsertId();
                Audit::recordAs('team', $userId, 'news.published', 'news', $id, ['title' => $d['title'], 'last_day' => $d['last_day']]);
                return $id;
            }));
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000' && ($id = $find()) !== null) { // sent twice at the same moment
                return $done($id);
            }
            throw $e;
        }
        return ['id' => $id, 'message' => "Published. Customers who chose news in their account see it until the end of " . Campaigns::day($d['last_day']) . '.'];
    }

    /** Takes it off the Messages page, and its waiting emails off the list. @return array{ok:bool, message:string} */
    public static function end(int $id, int $userId): array
    {
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($id, $userId): array {
            $n = self::lock($pdo, $id);
            if ($n === null || $n['state'] !== 'showing') {
                return ['ok' => $n !== null, 'message' => 'This news already ended.'];
            }
            $pdo->prepare('UPDATE news SET ended_at = ? WHERE id = ?')->execute([PaymentService::now(), $id]);
            $waiting = Deliveries::drop($pdo, 'news_id = ?', [$id]);
            Audit::recordAs('team', $userId, 'news.ended', 'news', $id, ['title' => $n['title']]);
            return ['ok' => true, 'message' => 'Ended. Customers don\'t see it any more.' . ($waiting > 0 ? " $waiting " . ($waiting === 1 ? 'email that was waiting is' : 'emails that were waiting are') . ' not sent.' : '')];
        }));
    }

    /**
     * Puts one email on the list for every customer who chose news by email. Only once for each news. Nothing is sent here.
     * @return array{ok:bool, message:string}
     */
    public static function email(int $id, int $userId): array
    {
        if (!Deliveries::isOn()) {
            return ['ok' => false, 'message' => 'Emails are switched off, so nothing was put on the list.'];
        }
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($id, $userId): array {
            $n = self::lock($pdo, $id);
            if ($n === null || $n['state'] !== 'showing') {
                return ['ok' => false, 'message' => 'This news ended, so it can\'t be emailed.'];
            }
            if ($n['emailed_at'] !== null) {
                return ['ok' => true, 'message' => 'The emails of this news are already on the list. Nobody gets it twice.'];
            }
            $count = Deliveries::addNews($pdo, $n);
            if ($count === 0) {
                return ['ok' => false, 'message' => 'No customer chose news by email, so there is nothing to send.'];
            }
            $pdo->prepare('UPDATE news SET emailed_at = ? WHERE id = ?')->execute([PaymentService::now(), $id]);
            Audit::recordAs('team', $userId, 'news.emailed', 'news', $id, ['title' => $n['title'], 'customers' => $count]);
            return ['ok' => true, 'message' => $count === 1 ? '1 email is on the list. Send it below.' : "$count emails are on the list. Send them below."];
        }));
    }

    /** @return array<string,mixed>|null */
    private static function lock(\PDO $pdo, int $id): ?array
    {
        $s = $pdo->prepare('SELECT * FROM news WHERE id = ? FOR UPDATE');
        $s->execute([$id]);
        $n = $s->fetch();
        return $n ? self::read($n) : null;
    }
}
