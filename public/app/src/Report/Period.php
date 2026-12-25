<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\Branch;

defined('TTO_PUBLIC') || exit;

/**
 * The days and the branch a report is about (docs/phases/PHASE-9.md). Whole days, midnight to midnight in
 * Manila, the last one included. Stored times are Manila time, because the database session runs at +08:00.
 */
final class Period
{
    public const MAX_DAYS = 366;

    public const CHOICES = ['today' => 'Today', 'yesterday' => 'Yesterday', 'last7' => 'Last 7 days', 'month' => 'This month', 'last_month' => 'Last month'];

    /** Conditions for queries that call orders o, payments p, refunds r, and rows of points, stickers or used rewards t. Each takes the values of the method below it. */
    public const ORDERS = 'COALESCE(o.branch_id, ?) = ? AND o.created_at >= ? AND o.created_at < ?';
    public const PAYMENTS = 'p.branch_id = ? AND p.paid_at >= ? AND p.paid_at < ?';
    public const REFUNDS = 'p.branch_id = ? AND r.refunded_at >= ? AND r.refunded_at < ?';
    public const LOYALTY = 't.branch_id = ? AND t.created_at >= ? AND t.created_at < ?';

    private function __construct(
        public readonly \DateTimeImmutable $first,
        public readonly \DateTimeImmutable $last,
        public readonly \DateTimeImmutable $today,
        public readonly int $branch,
        /** one of CHOICES, or "dates" */
        public readonly string $choice,
        /** what was wrong with the choice, when something else is shown */
        public readonly ?string $problem = null,
    ) {
    }

    /** One day. @param ?int $branch null for the current branch */
    public static function ofDay(\DateTimeImmutable $day, ?int $branch = null): self
    {
        $day = self::midnight($day->format('Y-m-d'));
        return new self($day, $day, self::today(\Tto\Clock::now()), $branch ?? Branch::currentId(), 'dates');
    }

    /**
     * What the address asks for: "period" from CHOICES, or "from" and "to" (Y-m-d). Anything else shows today, with a message.
     * @param array<string,string> $query @param array<int,string> $branches from Branch::allowing()
     */
    public static function fromQuery(array $query, \DateTimeImmutable $now, array $branches = []): self
    {
        $today = self::today($now);
        [$branch, $wrongBranch] = self::branch($query, $branches);
        $make = static fn (\DateTimeImmutable $a, \DateTimeImmutable $b, string $choice, ?string $problem = null): self => new self($a, $b, $today, $branch, $choice, $problem ?? $wrongBranch);
        $wrong = static fn (string $why): self => $make($today, $today, 'today', $why . ' Today is shown.');

        $choice = $query['period'] ?? '';
        $from = trim($query['from'] ?? '');
        $to = trim($query['to'] ?? '');
        if ($choice === '' && $from === '' && $to === '') {
            $choice = 'today';
        }
        $month = $today->modify('first day of this month');
        switch ($choice) {
            case 'today':
                return $make($today, $today, $choice);
            case 'yesterday':
                return $make($today->modify('-1 day'), $today->modify('-1 day'), $choice);
            case 'last7':
                return $make($today->modify('-6 days'), $today, $choice);
            case 'month':
                return $make($month, $today, $choice);
            case 'last_month':
                return $make($month->modify('-1 month'), $month->modify('-1 day'), $choice);
            case '':
                break;
            default:
                return $wrong("That period isn't available.");
        }
        if ($from === '' || $to === '') {
            return $wrong('Choose both dates.');
        }
        $a = self::date($from);
        $b = self::date($to);
        return match (true) {
            $a === null || $b === null => $wrong("That isn't a date."),
            $a > $b => $wrong('The first date is after the last one.'),
            $b > $today => $wrong('Choose dates up to today.'),
            $a->diff($b)->days >= self::MAX_DAYS => $wrong('Choose at most ' . self::MAX_DAYS . ' days.'),
            default => $make($a, $b, 'dates'),
        };
    }

    /** The branch asked for, when this person may see its reports. @param array<string,string> $query @param array<int,string> $branches @return array{int, ?string} the branch, and a message when it's another one */
    public static function branch(array $query, array $branches): array
    {
        $asked = $query['branch'] ?? '';
        $current = Branch::currentId();
        if ($asked === '' || $asked === (string) $current) {
            return [$current, null];
        }
        return ctype_digit($asked) && isset($branches[(int) $asked]) ? [(int) $asked, null] : [$current, "That branch isn't available, so " . ($branches[$current] ?? 'your own branch') . ' is shown.'];
    }

    /** A real Y-m-d date at midnight, or null. */
    public static function date(string $text): ?\DateTimeImmutable
    {
        if (!preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $text)) {
            return null;
        }
        $d = self::midnight($text);
        return $d->format('Y-m-d') === $text ? $d : null; // 30 February would become 2 March
    }

    /** @return list<int|string> for ORDERS. Orders without a branch came from the code before branches. */
    public function forOrders(): array
    {
        return [Branch::currentId(), ...$this->forPayments()];
    }

    /** @return list<int|string> for PAYMENTS, REFUNDS and LOYALTY */
    public function forPayments(): array
    {
        return [$this->branch, $this->first->format('Y-m-d 00:00:00'), $this->last->modify('+1 day')->format('Y-m-d 00:00:00')];
    }

    public function days(): int
    {
        return (int) $this->first->diff($this->last)->days + 1;
    }

    /** @return list<string> every day as Y-m-d */
    public function dates(): array
    {
        $out = [];
        for ($d = $this->first; $d <= $this->last; $d = $d->modify('+1 day')) {
            $out[] = $d->format('Y-m-d');
        }
        return $out;
    }

    public function includesToday(): bool
    {
        return $this->last == $this->today;
    }

    /** "Today, Friday 25 December 2026" or "Last 7 days, 19 December to 25 December 2026" */
    public function label(): string
    {
        $name = self::CHOICES[$this->choice] ?? ($this->days() === 1 && $this->includesToday() ? 'Today' : null);
        return ($name === null ? '' : "$name, ") . $this->datesText();
    }

    /** The label without "Today" or "Last 7 days", for text that is read on another day. */
    public function datesText(): string
    {
        return $this->days() === 1
            ? $this->last->format('l j F Y')
            : $this->first->format($this->first->format('Y') === $this->last->format('Y') ? 'j F' : 'j F Y') . ' to ' . $this->last->format('j F Y');
    }

    /** The same period for another page: "?period=last7". @param ?string $choice another period of CHOICES */
    public function query(?string $choice = null): string
    {
        $choice ??= $this->choice;
        $q = $choice === 'dates' ? ['from' => $this->first->format('Y-m-d'), 'to' => $this->last->format('Y-m-d')] : ['period' => $choice];
        return '?' . http_build_query($q + $this->branchQuery());
    }

    /** @return array<string,int> empty for the current branch */
    public function branchQuery(): array
    {
        return $this->isCurrentBranch() ? [] : ['branch' => $this->branch];
    }

    /** Payment pages show only the current branch, so only then a report links to them. */
    public function isCurrentBranch(): bool
    {
        return $this->branch === Branch::currentId();
    }

    private static function today(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return self::midnight($now->setTimezone(new \DateTimeZone('Asia/Manila'))->format('Y-m-d'));
    }

    private static function midnight(string $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('Asia/Manila')) ?: throw new \InvalidArgumentException('Not a date.');
    }
}
