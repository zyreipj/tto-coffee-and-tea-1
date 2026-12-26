<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\Audit\Audit;
use Tto\Auth\Auth;
use Tto\Branch;
use Tto\Clock;
use Tto\Db;
use Tto\Loyalty\Rewards;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * The reports as files for a spreadsheet (docs/phases/PHASE-9.md, Parts D and E). The figures come from the same
 * calculations as the screens. No file has a customer's name or contact details, a GCash reference, a typed note or a
 * team member's name: payments() doesn't even read them.
 */
final class Export
{
    /** What can be downloaded => [its name, the page it belongs to] */
    public const REPORTS = [
        'sales' => ['Sales by day', ''],
        'payments' => ['Payments and refunds', ''],
        'items' => ['Items and groups', 'items'],
        'preparation' => ['Preparation times', 'preparation'],
        'loyalty' => ['Discounts and loyalty', 'loyalty'],
    ];

    public const NOTICE = 'Demonstration business. Not an accounting record.';

    /** Whether the signed-in person may download this report of this branch. The route has checked reports.export already. */
    public static function allowed(string $report, int $branch): bool
    {
        foreach (['reports.export', 'reports.view', ...($report === 'payments' ? ['payments.view'] : [])] as $permission) {
            if (!Auth::can($permission) || ($branch !== Branch::currentId() && !isset(Branch::allowing((int) Auth::user()['id'], $permission)[$branch]))) {
                return false;
            }
        }
        return true;
    }

    /**
     * Makes the file and records the download. When the record can't be saved, this throws and there is no file.
     * One transaction, so a payment that comes in meanwhile is in all of the file or in none of it.
     * @param string $report a key of REPORTS @return array{name: string, body: string, rows: int}
     */
    public static function file(string $report, Period $p): array
    {
        return Db::tx(static function (\PDO $pdo) use ($report, $p): array {
            [$name] = self::REPORTS[$report];
            $s = $pdo->prepare('SELECT name FROM branches WHERE id = ?');
            $s->execute([$p->branch]);
            $csv = new Csv();
            $csv->line(['Report', $name]);
            $csv->line(['Period', $p->datesText() . ($p->includesToday() ? ', so far' : '')]);
            $csv->line(['Branch', (string) $s->fetchColumn()]);
            $csv->line(['Made', Clock::now()->setTimezone(new \DateTimeZone('Asia/Manila'))->format('j F Y, g:i A') . ', Manila time']);
            $csv->line([self::NOTICE]);
            $csv->line();
            match ($report) {
                'sales' => self::sales($csv, $p),
                'payments' => self::payments($csv, $p, $pdo),
                'items' => self::items($csv, $p),
                'preparation' => self::preparation($csv, $p),
                'loyalty' => self::loyalty($csv, $p),
            };
            [$from, $to] = [$p->first->format('Y-m-d'), $p->last->format('Y-m-d')];
            Audit::record('report.downloaded', null, null, ['report' => $report, 'from' => $from, 'to' => $to, 'rows' => $csv->rows] + ($p->isCurrentBranch() ? [] : ['branch' => $p->branch]));
            return ['name' => 'tto-' . str_replace(' ', '-', strtolower($name)) . "-$from" . ($from === $to ? '' : "-to-$to") . '.csv', 'body' => $csv->body(), 'rows' => $csv->rows];
        });
    }

    private static function sales(Csv $csv, Period $p): void
    {
        $s = Sales::forPeriod($p);
        $cells = static fn (array $d): array => [...array_map(static fn (string $k): string => Csv::pesos($d[$k]), ['gross', 'discounts', 'sales', 'refunds', 'net']), $d['paid']];
        $csv->line(['Day', 'Gross sales (PHP)', 'Discounts (PHP)', 'Sales (PHP)', 'Refunds (PHP)', 'Net sales (PHP)', 'Paid orders']);
        foreach ($s['days'] as $date => $d) {
            $csv->row([$date, ...$cells($d)]);
        }
        $csv->line(['Total', ...$cells($s)]);
        self::notes($csv, ['Sales count on the day the order was paid, refunds on the day the money was given back.', 'Net sales are sales minus refunds. Not income or profit.']);
    }

    private static function items(Csv $csv, Period $p): void
    {
        $r = Items::forPeriod($p);
        $share = static fn (int $amount): string => number_format($r['gross'] > 0 ? $amount / $r['gross'] * 100 : 0, 2, '.', '');
        $figures = static fn (array $x): array => [$x['qty'], Csv::pesos($x['amount']), $share($x['amount'])];
        $total = $figures(['qty' => $r['qty'], 'amount' => $r['gross']]);
        $csv->line(['Group', 'Quantity', 'Amount (PHP)', 'Share of gross sales (%)']);
        foreach ($r['groups'] as $g) {
            $csv->row([$g['name'], ...$figures($g)]);
        }
        $csv->line(['Total, gross sales', ...$total]);
        $csv->line();
        $csv->line(['Item', 'Quantity', 'Amount (PHP)', 'Share of gross sales (%)', 'Refunds for this item (PHP)', 'Group', 'Still on the menu']);
        foreach ($r['items'] as $i) {
            $csv->row([$i['name'], ...$figures($i), Csv::pesos($i['refunds']), implode(', earlier ', $i['groups']), $i['on_menu'] ? 'Yes' : 'No']);
        }
        $csv->line(['Total, gross sales', ...$total, Csv::pesos($r['refunds'])]);
        $csv->line(['Refunds for whole orders or parts of them', '', '', '', Csv::pesos($r['other_refunds'])]);
        $csv->line();
        $csv->line(['Extra', 'Quantity']);
        foreach (Items::extras($p) as $x) {
            $csv->row([$x['name'], $x['qty']]);
        }
        self::notes($csv, [
            'Amounts are menu prices with extras, before discounts and refunds. They count on the day the order was paid.',
            'The price of an extra is already in the amount of the item it was added to.',
            ...($r['unsaved'] > 0 ? ["Order lines from before the group was saved with each sale: {$r['unsaved']}. They are counted in the group the item is in today."] : []),
        ]);
    }

    /** A row for each payment and each refund, oldest first. Voided payments have their own column, so each column adds up to the figure on the screen. */
    private static function payments(Csv $csv, Period $p, \PDO $pdo): void
    {
        $csv->line(['Date and time', 'Order number', 'What', 'Counter or online', 'Method', 'State', 'Reason', 'Payment (PHP)', 'Refund (PHP)', 'Voided (PHP)']);
        $s = $pdo->prepare("SELECT p.paid_at AS at, 0 AS is_refund, p.id, o.order_number, o.channel, p.method, p.amount_centavos AS amount, p.status, e.reason, (SELECT COALESCE(SUM(b.amount_centavos), 0) FROM refunds b WHERE b.payment_id = p.id) AS back
                FROM payments p JOIN orders o ON o.id = p.order_id LEFT JOIN payment_events e ON e.payment_id = p.id AND e.event = 'voided'
                WHERE p.status IN ('paid', 'voided') AND NOT (p.status = 'voided' AND p.amount_centavos = 0 AND e.reason IS NULL) AND " . Period::PAYMENTS . '
            UNION ALL SELECT r.refunded_at, 1, r.id, o.order_number, o.channel, r.method, r.amount_centavos, p.status, r.reason, 0
                FROM refunds r JOIN payments p ON p.id = r.payment_id JOIN orders o ON o.id = p.order_id WHERE ' . Period::REFUNDS . '
            ORDER BY at, is_refund, id');
        $s->execute([...$p->forPayments(), ...$p->forPayments()]);
        $methods = PaymentService::METHODS + [PaymentService::REWARD => 'Reward'];
        $sum = ['paid' => 0, 'refund' => 0, 'voided' => 0];
        while ($r = $s->fetch()) {
            [$amount, $back] = [(int) $r['amount'], (int) $r['back']];
            $kind = (int) $r['is_refund'] === 1 ? 'refund' : (string) $r['status'];
            $sum[$kind] += $amount;
            $state = match (true) {
                $kind === 'refund' => '',
                $kind === 'voided' => 'Voided',
                $r['method'] === PaymentService::REWARD => 'Nothing to pay',
                $back === 0 => 'Paid',
                default => $back < $amount ? 'Partly refunded' : 'Refunded',
            };
            // Only the reasons that can be chosen, so nothing that was typed can get in
            $reason = $kind === 'paid' ? '' : ($r['reason'] === null ? 'No reason recorded' : ($kind === 'refund' ? PaymentService::REFUND_REASONS : PaymentService::VOID_REASONS)[$r['reason']] ?? 'Other');
            $csv->row([substr((string) $r['at'], 0, 16), (string) $r['order_number'], $kind === 'refund' ? 'Refund' : 'Payment', $r['channel'] === 'pos' ? 'Counter' : 'Online', $methods[$r['method']] ?? 'Other', $state, $reason,
                ...array_map(static fn (string $k): string => $k === $kind ? Csv::pesos($amount) : '', array_keys($sum))]);
        }
        $csv->line(['Total', '', '', '', '', '', '', ...array_map(Csv::pesos(...), array_values($sum))]);
        $all = Sales::forPeriod($p);
        $csv->line();
        if ($all['unrecorded_orders'] > 0) {
            $csv->line(['Payments', Csv::pesos($sum['paid'])]);
            $csv->line(['Before payments were recorded', Csv::pesos($all['unrecorded'])]);
        }
        $csv->line(['Sales', Csv::pesos($all['sales'])]);
        $csv->line(['Refunds', Csv::pesos($all['refunds'])]);
        $csv->line(['Net sales', Csv::pesos($all['net'])]);
        self::notes($csv, ['The state of a payment is as of the time this file was made. A refund has its own row, on the day the money was given back.', 'Voided payments were entered by mistake. They are not in sales.']);
    }

    private static function preparation(Csv $csv, Period $p): void
    {
        $t = PrepTimes::forPeriod($p);
        $minutes = static fn (?int $seconds): string => $seconds === null ? '' : number_format($seconds / 60, 2, '.', '');
        $csv->line(['Part', 'What', 'Half within (minutes)', '9 of 10 within (minutes)', 'Measured']);
        foreach ([
            ['Orders', 'Until started, counter orders', $t['started']['pos']], ['Orders', 'Until ready, counter orders', $t['ready']], ['Orders', 'Until started, online orders', $t['started']['website']],
            ['Making an item', 'All items', $t['items']['all']], ['Making an item', 'Counter orders', $t['items']['pos']], ['Making an item', 'Online orders', $t['items']['website']],
            ...array_map(static fn (array $g): array => ['Making an item, by group', $g['name'], $g], $t['groups']),
        ] as [$part, $what, $stat]) {
            $csv->row([$part, $what, $minutes($stat['half']), $minutes($stat['most']), $stat['n']]);
        }
        $csv->line();
        $csv->line(['Part', 'What', 'Number', 'Out of']);
        $left = $t['left_out'];
        foreach ([
            ['Orders', 'Slow counter orders, ' . $t['late_minutes'] . ' minutes or longer until ready', $t['late'], $t['ready']['n']],
            ['Orders', 'Online orders ready on time', $t['on_time'], $t['online']],
            ['Not measured', 'Orders handed over at once', $left['handed'], ''],
            ['Not measured', 'Items never started', $left['unstarted'], ''],
            ['Not measured', 'Items taken off', $left['removed'], ''],
            ['Not measured', 'Items from before times were recorded', $left['before'], ''],
        ] as $cells) {
            $csv->row($cells);
        }
        self::notes($csv, [
            'These times run from tap to tap on the kitchen and orders screens. They measure taps, not work.',
            '"9 of 10 within" is empty with fewer than ' . PrepTimes::FEW . ' measured.',
            ...($t['unsaved'] > 0 ? ["Items from before the group was saved with each sale: {$t['unsaved']}. They are counted in the group the item is in today."] : []),
        ]);
    }

    private static function loyalty(Csv $csv, Period $p): void
    {
        $l = Loyalty::forPeriod($p);
        $gross = Sales::forPeriod($p)['gross'];
        $figures = static fn (array $d): array => [$d['n'], Csv::pesos($d['amount']), number_format($gross > 0 ? $d['amount'] / $gross * 100 : 0, 2, '.', '')];
        $kind = static fn (array $d): array => [Rewards::KINDS[$d['kind']] ?? '', Loyalty::SOURCES[$d['source']]];
        $csv->line(['Reward', 'Kind', 'Paid with', 'Orders', 'Discount (PHP)', 'Share of gross sales (%)']);
        foreach ($l['discounts']['rewards'] as $d) {
            $csv->row([$d['name'], ...$kind($d), ...$figures($d)]);
        }
        $csv->line(['Total', '', '', ...$figures($l['discounts'])]);
        $csv->line();
        $csv->line(['Paid on', 'Order number', 'Counter or online', 'Reward', 'Kind', 'Paid with', 'Discount (PHP)']);
        foreach (array_reverse(Loyalty::orders($p, null)) as $o) {
            $csv->row([substr($o['at'], 0, 16), $o['order_number'], $o['channel'] === 'pos' ? 'Counter' : 'Online', $o['reward'], ...$kind($o), Csv::pesos($o['amount'])]);
        }
        $csv->line(['Total', '', '', '', '', '', Csv::pesos($l['discounts']['amount'])]);
        $csv->line();
        $csv->line(['Invitations', 'Times']);
        foreach (Loyalty::INVITATIONS as $k => $label) {
            $csv->row([$label[0], $l['invitations'][$k]]);
        }
        foreach ([['Points', Loyalty::POINTS, $l['points']], ['Stickers', Loyalty::STICKERS, $l['stickers']]] as [$what, $labels, $t]) {
            $csv->line();
            $csv->line([$what, 'Times', $what === 'Points' ? 'Number of points' : 'Number of stickers']);
            foreach ($t['rows'] as $k => $r) {
                $csv->row([$labels[$k][0], $r['n'], $r['sum']]);
            }
            $csv->line(['Change in this period', '', $t['sum']]);
        }
        $csv->line();
        $csv->line(['Sticker campaign', 'Stickers given', 'Cards completed', 'Rewards used']);
        foreach ($l['campaigns'] as $c) {
            $csv->row([$c['name'], $c['given'], $c['completed'], $c['used']]);
        }
        $csv->line(['Total', $l['stickers']['rows']['collected']['sum'], $l['cards']['completed'], $l['cards']['used']]);
        $csv->line();
        $csv->line(['Points customers held when this file was made, at every branch', $l['held']['points']]);
        self::notes($csv, [
            'Discounts count on the day the order was paid. They stay when the order is refunded later: the refund is in Refunds.',
            'Points and stickers count on the day they were given, used or taken back, so they can be on another day than the payment.',
        ]);
    }

    /** @param list<string> $notes */
    private static function notes(Csv $csv, array $notes): void
    {
        $csv->line();
        foreach ([...$notes, 'Days run midnight to midnight, Manila time.'] as $note) {
            $csv->line([$note]);
        }
    }
}
