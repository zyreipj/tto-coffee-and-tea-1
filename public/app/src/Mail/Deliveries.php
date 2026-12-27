<?php
declare(strict_types=1);

namespace Tto\Mail;

use Tto\Audit\Audit;
use Tto\Customer\Consent;
use Tto\Db;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Message\Messages;
use Tto\Message\MessageText;
use Tto\Message\Reminders;
use Tto\News\News;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;
use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * The list of optional emails, and the only place that sends them (docs/modules/MESSAGES.md, "Emails"). An email is put on the list
 * first. Just before sending, one short transaction checks the choice again and marks it "sending"; the mail server is only
 * called after that is saved, so nothing waits for it. An email is sent at most once: whatever happens after that mark, it isn't sent
 * again, unless the server clearly didn't take it. Locks: the news, the customer (shared), the email.
 */
final class Deliveries
{
    public const GROUP = 10;
    public const GROUP_SECONDS = 20;
    /** The most time one optional email may take. */
    public const SECONDS = 10;
    public const MAX_TRIES = 3;
    /** An email that is still "sending" after this many minutes was interrupted. */
    private const LOST_MINUTES = 10;
    /** This many refusals in a row look like a problem with the mailbox, not with the addresses. */
    private const REFUSED_IN_A_ROW = 3;
    private const REMINDERS_AT_ONCE = 20;

    private const RESULT = ['sent' => 'sent', 'refused' => 'failed', 'later' => 'waiting', 'unknown' => 'unknown'];

    /** Whether optional emails go out at all. Account emails don't depend on this. */
    public static function isOn(): bool
    {
        return Settings::get('optional_emails', '0') === '1' && Mailer::available();
    }

    /** For the whole café. @return array{ok:bool, message:string} */
    public static function switch(bool $on, int $userId): array
    {
        if ($on && !Mailer::available()) {
            return ['ok' => false, 'message' => 'The server settings have no mailbox yet (MAIL_HOST, MAIL_USER, MAIL_PASS and MAIL_FROM), so emails can\'t be switched on.'];
        }
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($on, $userId): array {
            $was = $pdo->query("SELECT value FROM settings WHERE name = 'optional_emails' FOR UPDATE")->fetchColumn() === '1';
            if ($was !== $on) {
                Settings::set('optional_emails', $on ? '1' : '0', $userId);
                Audit::recordAs('team', $userId, 'news.emails_switched', null, null, ['is_on' => $on ? 1 : 0]);
            }
            return ['ok' => true, 'message' => $on ? 'Emails are on. Customers only get the ones they chose.' : 'Emails are off. Nothing more is sent, also not what is waiting on the list.'];
        }));
    }

    /** One for each customer who chose news by email. @param array<string,mixed> $n news, locked @return int how many */
    public static function addNews(\PDO $pdo, array $n): int
    {
        $now = PaymentService::now();
        $count = 0;
        foreach (array_chunk($pdo->query('SELECT id FROM customers WHERE marketing_opt_in = 1 ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN), 500) as $ids) {
            $values = [];
            foreach ($ids as $id) {
                array_push($values, $id, $n['id'], 'news:' . $n['id'], $n['last_day'], $now, $now);
            }
            // IGNORE: an account that is deleted meanwhile
            $s = $pdo->prepare("INSERT IGNORE INTO email_deliveries (customer_id, kind, news_id, event_key, last_day, created_at, changed_at) VALUES " . implode(', ', array_fill(0, count($ids), "(?, 'news', ?, ?, ?, ?, ?)")));
            $s->execute($values);
            $count += $s->rowCount();
        }
        return $count;
    }

    /** Takes waiting emails off the list. @param string $which SQL for the rows @param list<int|string> $values @return int how many */
    public static function drop(\PDO $pdo, string $which, array $values): int
    {
        $s = $pdo->prepare("UPDATE email_deliveries SET state = 'dropped', changed_at = ? WHERE state = 'waiting' AND $which");
        $s->execute([PaymentService::now(), ...$values]);
        return $s->rowCount();
    }

    /** The emails of one news. @return array{waiting:int, sending:int, sent:int, failed:int, unknown:int, dropped:int} */
    public static function ofNews(int $newsId): array
    {
        $s = Db::pdo()->prepare('SELECT state, COUNT(*) FROM email_deliveries WHERE news_id = ? GROUP BY state');
        $s->execute([$newsId]);
        return array_map('intval', $s->fetchAll(\PDO::FETCH_KEY_PAIR)) + ['waiting' => 0, 'sending' => 0, 'sent' => 0, 'failed' => 0, 'unknown' => 0, 'dropped' => 0];
    }

    /**
     * Sends the next group of a news. It stops early when the mail server has a problem.
     * @return array{sent:int, failed:int, unknown:int, left:int, problem:?string}
     */
    public static function sendNews(int $newsId): array
    {
        self::tidy();
        $done = ['sent' => 0, 'failed' => 0, 'unknown' => 0];
        $problem = null;
        $refused = 0;
        $until = microtime(true) + self::GROUP_SECONDS;
        while ($problem === null && array_sum($done) < self::GROUP && microtime(true) < $until) {
            if (!self::isOn()) {
                $problem = 'Emails are switched off, so nothing more is sent.';
                break;
            }
            $d = self::next('news_id = ? ORDER BY tries, id', [$newsId]);
            if ($d === null) {
                break;
            }
            $result = self::sendOne($d);
            if ($result === 'sent' || $result === 'refused') {
                $done[self::RESULT[$result]]++;
                $refused = $result === 'refused' ? $refused + 1 : 0;
                $problem = $refused >= self::REFUSED_IN_A_ROW ? "The mail server refused $refused emails in a row. Check the mailbox before you go on: refused emails aren't sent again." : null;
            } elseif ($result === 'unknown') {
                $done['unknown']++;
                $problem = 'The connection to the mail server broke during an email. That one isn\'t sent again, because it may have arrived. Check the mailbox before you go on.';
            } elseif ($result === 'later') {
                $problem = 'The mail server isn\'t taking emails right now. Nothing is lost: try again later.';
            }
        }
        return $done + ['left' => self::ofNews($newsId)['waiting'], 'problem' => $problem];
    }

    /**
     * Reminders of a last day that is near, soonest first. Runs when a team member signs in, because the hosting plan runs no scheduled jobs.
     * @param int $max how many emails may still be sent at this sign-in @return int how many were tried
     */
    public static function atSignIn(int $max): int
    {
        self::tidy();
        if ($max < 1 || !self::isOn()) {
            return 0;
        }
        self::addReminders();
        $tried = 0;
        for ($i = 0; $i < self::REMINDERS_AT_ONCE && $tried < $max; $i++) {
            $d = self::next("kind = 'reminder' ORDER BY last_day, tries, id", []);
            if ($d === null) {
                break;
            }
            $result = self::sendOne($d);
            $tried += in_array($result, ['dropped', 'taken'], true) ? 0 : 1;
            if ($result === 'later' || $result === 'unknown') {
                break; // don't keep the team waiting for a mail server with a problem
            }
        }
        return $tried;
    }

    /** What is too late, was interrupted or is older than the messages. */
    public static function tidy(): void
    {
        $now = PaymentService::now();
        $run = static fn (string $sql, array $values): bool => OrderService::retryOnce(static fn (): bool => Db::pdo()->prepare($sql)->execute($values));
        $run("UPDATE email_deliveries SET state = 'dropped', changed_at = ? WHERE state = 'waiting' AND last_day < ?", [$now, substr($now, 0, 10)]);
        $run("UPDATE email_deliveries SET state = 'unknown' WHERE state = 'sending' AND changed_at < ? - INTERVAL " . self::LOST_MINUTES . ' MINUTE', [$now]);
        $run('DELETE FROM email_deliveries WHERE changed_at < ? - INTERVAL ' . Messages::KEEP_MONTHS . ' MONTH ORDER BY changed_at LIMIT 5000', [$now]);
    }

    /** Puts reminders on the list for customers who chose them. What they say is worked out again when they are sent. */
    private static function addReminders(): void
    {
        $now = PaymentService::now();
        $today = Campaigns::today();
        $until = static fn (int $days): string => (new \DateTimeImmutable($today))->modify("+$days days")->format('Y-m-d');
        $due = LoyaltyService::endingSoon($today, $until(Reminders::POINTS_DAYS));
        $s = Db::pdo()->prepare("SELECT c.id AS customer_id, CONCAT('campaign_ending:', k.id, ':', k.last_day) AS event_key, k.last_day
                FROM sticker_campaigns k JOIN campaign_enrollments e ON e.campaign_id = k.id JOIN loyalty_accounts a ON a.id = e.account_id JOIN customers c ON c.id = a.customer_id
                WHERE k.is_on = 1 AND k.stopped_at IS NULL AND k.first_day <= ? AND k.last_day BETWEEN ? AND ? AND c.reminder_emails = 1
                    AND (SELECT COUNT(*) FROM sticker_rewards w WHERE w.enrollment_id = e.id AND w.status IN ('ready', 'used')) < k.most_cards
            UNION ALL SELECT c.id, CONCAT('card_ending:', w.id, ':', k.reward_last_day), k.reward_last_day
                FROM sticker_campaigns k JOIN campaign_enrollments e ON e.campaign_id = k.id JOIN sticker_rewards w ON w.enrollment_id = e.id AND w.status = 'ready' JOIN loyalty_accounts a ON a.id = e.account_id JOIN customers c ON c.id = a.customer_id
                WHERE k.reward_last_day BETWEEN ? AND ? AND c.reminder_emails = 1");
        $s->execute([$today, $today, $until(Reminders::CARD_DAYS), $today, $until(Reminders::CARD_DAYS)]);
        $due = [...$due, ...$s->fetchAll()];
        usort($due, static fn (array $a, array $b): int => [$a['last_day'], (int) $a['customer_id'], $a['event_key']] <=> [$b['last_day'], (int) $b['customer_id'], $b['event_key']]);
        $listed = array_flip(Db::pdo()->query("SELECT CONCAT(customer_id, ' ', event_key) FROM email_deliveries WHERE kind = 'reminder' AND customer_id IS NOT NULL AND last_day >= " . Db::pdo()->quote($today))->fetchAll(\PDO::FETCH_COLUMN));
        $due = array_slice(array_filter($due, static fn (array $r): bool => !isset($listed[$r['customer_id'] . ' ' . $r['event_key']])), 0, self::REMINDERS_AT_ONCE);
        foreach ($due as $r) {
            OrderService::retryOnce(static fn (): bool => Db::pdo()->prepare("INSERT IGNORE INTO email_deliveries (customer_id, kind, event_key, last_day, created_at, changed_at) VALUES (?, 'reminder', ?, ?, ?, ?)")->execute([$r['customer_id'], $r['event_key'], $r['last_day'], $now, $now]));
        }
    }

    /** @param string $which SQL for the rows, with their order @param list<int|string> $values @return array<string,mixed>|null */
    private static function next(string $which, array $values): ?array
    {
        $s = Db::pdo()->prepare("SELECT id, customer_id, kind, news_id, event_key FROM email_deliveries WHERE state = 'waiting' AND $which LIMIT 1");
        $s->execute($values);
        return $s->fetch() ?: null;
    }

    /** @param array<string,mixed> $d from next() @return 'sent'|'refused'|'later'|'unknown'|'dropped'|'taken' taken: another screen is sending it */
    private static function sendOne(array $d): string
    {
        $about = null;
        if ($d['customer_id'] !== null) {
            if ($d['kind'] === 'reminder') { // worked out before the locks: it can write off points that ended
                $r = Reminders::due((int) $d['customer_id'])[$d['event_key']] ?? null;
                $about = $r === null ? null : ['kind' => $r[0], 'text' => MessageText::of(['kind' => $r[0], 'details' => $r[1]], true, array_column(Campaigns::all(), 'name', 'id'))];
            }
            OrderService::retryOnce(static fn (): bool => Db::pdo()->prepare('UPDATE customers SET stop_code = ? WHERE id = ? AND stop_code IS NULL')->execute([bin2hex(random_bytes(16)), $d['customer_id']]));
        }
        $mail = OrderService::retryOnce(static fn (): array|string => Db::tx(static fn (\PDO $pdo): array|string => self::claim($pdo, $d, $about)));
        if (is_string($mail)) {
            return $mail;
        }
        $result = Mailer::deliver($mail['to'], $mail['subject'], $mail['text'], $mail['stop'], self::SECONDS);
        OrderService::retryOnce(static fn (): bool => Db::pdo()->prepare("UPDATE email_deliveries SET tries = tries + 1, state = IF(? = 'waiting' AND tries >= " . self::MAX_TRIES . ", 'failed', ?), changed_at = ? WHERE id = ? AND state = 'sending'")
            ->execute([self::RESULT[$result], self::RESULT[$result], PaymentService::now(), $d['id']]));
        return $result;
    }

    /**
     * The last check, and the mark that this email is being sent.
     * @param array<string,mixed> $d @param array{kind:string, text:string}|null $about the reminder, when it is still true
     * @return array{to:string, subject:string, text:string, stop:string}|'dropped'|'taken'
     */
    private static function claim(\PDO $pdo, array $d, ?array $about): array|string
    {
        $locked = static function (string $sql, mixed $id) use ($pdo): ?array {
            $s = $pdo->prepare($sql);
            $s->execute([$id]);
            return $s->fetch() ?: null;
        };
        $news = $d['news_id'] === null ? null : $locked('SELECT * FROM news WHERE id = ? LOCK IN SHARE MODE', $d['news_id']);
        $c = $locked('SELECT id, email, stop_code, ' . Consent::CHOICES[Consent::EMAILS[$d['kind']]] . ' AS wanted FROM customers WHERE id = ? LOCK IN SHARE MODE', $d['customer_id']);
        $row = $locked('SELECT state FROM email_deliveries WHERE id = ? FOR UPDATE', $d['id']);
        if ($row === null || $row['state'] !== 'waiting') {
            return 'taken';
        }
        $send = $c !== null && (int) $c['wanted'] === 1 && ($d['kind'] === 'news' ? $news !== null && News::read($news)['state'] === 'showing' : $about !== null);
        $pdo->prepare('UPDATE email_deliveries SET state = ?, changed_at = ? WHERE id = ?')->execute([$send ? 'sending' : 'dropped', PaymentService::now(), $d['id']]);
        if (!$send) {
            return 'dropped';
        }
        $stop = self::stopLink($d['kind'], (string) $c['stop_code']);
        return ['to' => (string) $c['email'], 'stop' => $stop] + ($d['kind'] === 'news' ? self::newsText($news, $stop) : self::reminderText($about, $stop));
    }

    /** The address of the page that stops one kind of email. */
    private static function stopLink(string $kind, string $code): string
    {
        return absolute_url('/stop-emails/' . $kind[0] . $code);
    }

    /** Whose link this is, and for which kind of email. @return array{customer:int, kind:string}|null null when it belongs to nobody (any more) */
    public static function stopFor(string $token): ?array
    {
        if (!preg_match('/^([nr])([0-9a-f]{32})$/D', $token, $m)) {
            return null;
        }
        $s = Db::pdo()->prepare('SELECT id FROM customers WHERE stop_code = ?');
        $s->execute([$m[2]]);
        $id = $s->fetchColumn();
        return $id === false ? null : ['customer' => (int) $id, 'kind' => $m[1] === 'n' ? 'news' : 'reminder'];
    }

    /** @param array<string,mixed> $n @return array{subject:string, text:string} */
    private static function newsText(array $n, string $stop): array
    {
        return ['subject' => (string) $n['title'], 'text' => "Hi,\n\n" . self::wrap((string) $n['title']) . "\n\n" . self::wrap((string) $n['body']) . "\n\nUntil " . Campaigns::day((string) $n['last_day']) . ".\n\nT'TO Coffee and Tea\n"
            . "\n--\nYou get this email because you chose news by email in your T'TO account.\nStop news emails, without signing in:\n$stop\n"];
    }

    /** @param array{kind:string, text:string} $about @return array{subject:string, text:string} */
    private static function reminderText(array $about, string $stop): array
    {
        $subject = ['points_ending' => "Your T'TO points end soon", 'campaign_ending' => "A T'TO sticker campaign you joined ends soon", 'card_ending' => "The reward of your T'TO sticker card ends soon"][$about['kind']];
        return ['subject' => $subject, 'text' => "Hi,\n\n" . self::wrap($about['text']) . "\n\nSee your rewards, after signing in:\n" . absolute_url('/account/rewards') . "\n\nT'TO Coffee and Tea\n"
            . "\n--\nYou get this email because you chose emails before your points or rewards end.\nStop reminder emails, without signing in:\n$stop\n"];
    }

    /** Lines of about 72 characters, because a mail server may refuse very long ones. */
    private static function wrap(string $text): string
    {
        return trim((string) preg_replace('/(.{1,72})(?:\s+|$)|(.{150})/u', "$1$2\n", $text));
    }
}
