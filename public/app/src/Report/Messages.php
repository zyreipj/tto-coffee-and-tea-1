<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\Customer\Consent;
use Tto\Db;
use Tto\Message\Messages as Mine;

defined('TTO_PUBLIC') || exit;

/**
 * Messages, emails and choices, as totals only (docs/modules/MESSAGES.md, "The report"). It reads kinds and dates, never the details
 * of a message or who it is for. Messages and emails belong to no branch. A message counts on the day of its last change.
 */
final class Messages
{
    /** What the rows are called => the kinds in it */
    public const KINDS = [
        'Orders' => ['order'],
        'Full sticker cards' => ['card'],
        'Corrections of points and stickers' => ['points_corrected', 'stickers_corrected'],
        'Invitations' => ['invitation', 'invited'],
        'Reminders of a last day' => Mine::REMINDERS,
        'News' => ['news'],
    ];

    public const EMAILS = ['news' => 'News', 'reminder' => 'Reminders of a last day'];

    /**
     * @return array{kinds: array<string, array{n:int, read:int}>, all: array{n:int, read:int}, emails: array<string, array{sent:int, failed:int, unknown:int}>, choices: array<string,int>, incomplete: bool}
     */
    public static function forPeriod(Period $p): array
    {
        [, $from, $to] = $p->forPayments();
        $rows = static function (string $sql) use ($from, $to): array {
            $s = Db::pdo()->prepare($sql);
            $s->execute([$from, $to]);
            return $s->fetchAll();
        };
        $kinds = array_fill_keys(array_keys(self::KINDS), ['n' => 0, 'read' => 0]);
        $all = ['n' => 0, 'read' => 0];
        foreach ($rows('SELECT kind, COUNT(*) AS n, COUNT(read_at) AS `read` FROM notifications WHERE happened_at >= ? AND happened_at < ? GROUP BY kind') as $r) {
            foreach (self::KINDS as $label => $of) {
                if (in_array($r['kind'], $of, true)) {
                    foreach (['n', 'read'] as $k) {
                        $kinds[$label][$k] += (int) $r[$k];
                        $all[$k] += (int) $r[$k];
                    }
                }
            }
        }
        $emails = array_fill_keys(array_keys(self::EMAILS), ['sent' => 0, 'failed' => 0, 'unknown' => 0]);
        foreach ($rows("SELECT kind, state, COUNT(*) AS n FROM email_deliveries WHERE changed_at >= ? AND changed_at < ? AND state IN ('sent', 'failed', 'unknown') GROUP BY kind, state") as $r) {
            $emails[$r['kind']][$r['state']] = (int) $r['n'];
        }
        return ['kinds' => $kinds, 'all' => $all, 'emails' => $emails, 'choices' => Consent::totals(), 'incomplete' => $p->first < $p->today->modify('-' . Mine::KEEP_MONTHS . ' months')];
    }
}
