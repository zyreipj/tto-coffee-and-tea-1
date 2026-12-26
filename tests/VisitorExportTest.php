<?php
declare(strict_types=1);

// DineFlow Phase 9, Part D: the reports as files for a spreadsheet. Expected amounts are typed in by hand, or compared
// with the screen's own figures. Runs last, because it uses the helpers of the other report tests.

use Tto\App;
use Tto\Audit\ActivityLog;
use Tto\Auth\Auth;
use Tto\Branch;
use Tto\Clock;
use Tto\Db;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Migrator;
use Tto\Payment\PaymentService;
use Tto\Report\Csv;
use Tto\Report\Export;
use Tto\Report\Items;
use Tto\Report\Period;
use Tto\Report\PrepTimes;
use Tto\Report\Sales;

/** @param array<string,string> $with */
function download(string $report, string $from, string $to, array $with = []): Response
{
    return post('/admin/reports/export', $with + ['report' => $report, 'from' => $from, 'to' => $to]);
}

/** The rows of a file, after checking that it is one. @return list<list<string>> */
function fileRows(Response $r): array
{
    same([200, 'text/csv; charset=utf-8', true], [$r->status, $r->headers['Content-Type'], str_starts_with($r->body, "\u{FEFF}Report,")], 'a file');
    truthy(!preg_match('/(?<!\r)\n/', $r->body), 'every line ends the same way');
    $f = fopen('php://memory', 'w+');
    fwrite($f, substr($r->body, 3));
    rewind($f);
    $rows = [];
    while (($row = fgetcsv($f, null, ',', '"', '')) !== false) {
        $rows[] = array_map('strval', $row);
    }
    return $rows;
}

/** The rows under the heading that starts with $first, up to the next empty line. @param list<list<string>> $rows @return list<list<string>> */
function tableUnder(array $rows, string $first, string $second): array
{
    $out = null;
    foreach ($rows as $row) {
        if ($out === null) {
            $out = $row[0] === $first && ($row[1] ?? '') === $second ? [] : null;
        } elseif ($row === ['']) {
            return $out;
        } else {
            $out[] = $row;
        }
    }
    return $out ?? throw new RuntimeException("No table $first, $second");
}

/** @return list<array{int, array<string,mixed>}> who downloaded, and the details, oldest first */
function downloads(): array
{
    return array_map(static fn (array $r): array => [(int) $r['actor_id'], json_decode((string) $r['details'], true)], auditRows('report.downloaded'));
}

check('EXPORTS, CELLS: nothing can start a formula, numbers stay numbers, and any text comes back whole', function () {
    foreach ([
        '=1+1' => "'=1+1", '+63 917' => "'+63 917", '-latte' => "'-latte", '@SUM(A1)' => "'@SUM(A1)", ' =1+1' => "' =1+1", "\t=1+1" => "' =1+1", "\r\n@x" => "' @x", "\u{A0}=1" => "'\u{A0}=1", "\u{200B}=1" => "' =1",
        '"=1+1"' => "'\"=1+1\"", '＝1+1' => "'＝1+1", '－5%' => "'－5%", 'Latte;=1+1' => "Latte;'=1+1", 'Latte; -20%;+x' => "Latte;' -20%;'+x", "Two\nlines" => 'Two lines', '-1+2' => "'-1+2", '-1e5' => "'-1e5", '--5' => "'--5", '-5=' => "'-5=",
        '-100.00' => '-100.00', '-5' => '-5', '0' => '0', '1200.50' => '1200.50', 'Café ₱5, "ñ" = good' => 'Café ₱5, "ñ" = good', 'Half-half' => 'Half-half', '' => '',
    ] as $text => $want) {
        same($want, Csv::cell($text), json_encode($text));
    }
    same(['-100.00', '-0.05', '0.00', '1234567.89'], array_map(Csv::pesos(...), [-10000, -5, 0, 123456789]));
    $csv = new Csv();
    $csv->row(['Café, "ñ"; ₱', -3, '=1', 'back\\slash"']);
    $csv->line(['Total', 5]);
    same(["\u{FEFF}\"Café, \"\"ñ\"\"; ₱\",-3,'=1,\"back\\slash\"\"\"\r\nTotal,5\r\n", 1], [$csv->body(), $csv->rows]);
});

check('EXPORTS, THE WORKED EXAMPLE of the approved plan, with the amounts typed in by hand', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = workedExample();
    Clock::fix(manila('2026-12-02 21:05'));
    asRole($me, 'owner');
    $r = download('sales', '2026-12-01', '2026-12-02');
    same(['attachment; filename="tto-sales-by-day-2026-12-01-to-2026-12-02.csv"', 'no-store'], [$r->headers['Content-Disposition'], $r->headers['Cache-Control']]);
    $branch = (string) Db::pdo()->query('SELECT name FROM branches WHERE is_default = 1')->fetchColumn();
    same([
        ['Report', 'Sales by day'],
        ['Period', '1 December to 2 December 2026, so far'],
        ['Branch', $branch],
        ['Made', '2 December 2026, 9:05 PM, Manila time'],
        ['Demonstration business. Not an accounting record.'],
        [''],
        ['Day', 'Gross sales (PHP)', 'Discounts (PHP)', 'Sales (PHP)', 'Refunds (PHP)', 'Net sales (PHP)', 'Paid orders'],
        ['2026-12-01', '1000.00', '0.00', '1000.00', '0.00', '1000.00', '4'],
        ['2026-12-02', '0.00', '0.00', '0.00', '100.00', '-100.00', '0'],
        ['Total', '1000.00', '0.00', '1000.00', '100.00', '900.00', '4'],
        [''],
    ], array_slice(fileRows($r), 0, 11));
    truthy(str_contains($r->body, ',-100.00,0'), 'a negative amount is a plain number');

    $rows = fileRows(download('payments', '2026-12-01', '2026-12-02'));
    same(['Payments and refunds', $branch], [$rows[0][1], $rows[2][1]]);
    same([
        ['2026-12-01 09:00', 'TTO-0001', 'Payment', 'Counter', 'Cash', 'Partly refunded', '', '300.00', '', ''],
        ['2026-12-01 09:30', 'TTO-0002', 'Payment', 'Online', 'GCash', 'Paid', '', '250.00', '', ''],
        ['2026-12-01 10:00', 'TTO-0003', 'Payment', 'Online', 'Cash', 'Paid', '', '120.00', '', ''],
        ['2026-12-01 11:00', 'TTO-0004', 'Payment', 'Counter', 'Cash', 'Voided', 'Wrong payment method', '', '', '330.00'],
        ['2026-12-01 11:00', 'TTO-0004', 'Payment', 'Counter', 'GCash', 'Paid', '', '330.00', '', ''],
        ['2026-12-02 09:00', 'TTO-0001', 'Refund', 'Counter', 'Cash', '', 'Quality problem', '', '100.00', ''],
        ['Total', '', '', '', '', '', '', '1000.00', '100.00', '330.00'],
    ], tableUnder($rows, 'Date and time', 'Order number'));
    truthy(in_array(['Sales', '1000.00'], $rows, true) && in_array(['Refunds', '100.00'], $rows, true) && in_array(['Net sales', '900.00'], $rows, true), 'the totals of the screen');
    same(['2026-12-02 09:00'], array_column(array_slice(tableUnder(fileRows(download('payments', '2026-12-02', '2026-12-02')), 'Date and time', 'Order number'), 0, -1), 0), 'a refund of an earlier sale is there on its own day');

    $rows = fileRows($r = download('items', '2026-12-01', '2026-12-01'));
    same('attachment; filename="tto-items-and-groups-2026-12-01.csv"', $r->headers['Content-Disposition']);
    same('Tuesday 1 December 2026', $rows[1][1]);
    $group = static fn (string $slug): string => (string) Db::pdo()->query("SELECT name FROM categories WHERE slug = '$slug'")->fetchColumn();
    same([[$group('pastries'), '2', '550.00', '55.00'], [$group('drinks'), '2', '450.00', '45.00'], ['Total, gross sales', '4', '1000.00', '100.00']], tableUnder($rows, 'Group', 'Quantity'));
    same([
        ['Classic Spanish Latte', '1', '330.00', '33.00', '0.00', $group('drinks'), 'Yes'],
        ['Butter Croissant', '1', '300.00', '30.00', '0.00', $group('pastries'), 'Yes'],
        ['Classic Cinnamon Roll', '1', '250.00', '25.00', '0.00', $group('pastries'), 'Yes'],
        ['Caramel Macchiato', '1', '120.00', '12.00', '0.00', $group('drinks'), 'Yes'],
        ['Total, gross sales', '4', '1000.00', '100.00', '0.00'],
        ['Refunds for whole orders or parts of them', '', '', '', '0.00'],
    ], tableUnder($rows, 'Item', 'Quantity'));
    same([2, 6, 1, 6], array_column(array_column(downloads(), 1), 'rows'), 'the rows of figures, without totals');
    Clock::fix(null);
});

check('EXPORTS, A WHOLE MONTH with every kind of case: each file has the figures of its screen', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = wholeMonth();
    $latte = soldOn('2026-11-25 09:00', $me, [['Matcha Latte', 'iced', 2, ['Oat milk']]], 'cash', true, 'new');
    tapOrder($latte, 'preparing', '2026-11-25 09:02:00', $me);
    tapOrder($latte, 'ready', '2026-11-25 09:20:20', $me);
    for ($k = 1; $k <= 10; $k++) { // ten more, on the next day: 1, 2, ... and 10 minutes
        $o = soldOn('2026-11-26 09:00', $me, [['Matcha Latte', 'iced', 1]], 'cash', true, 'new');
        tapOrder($o, 'preparing', '2026-11-26 09:00:00', $me);
        tapOrder($o, 'ready', sprintf('2026-11-26 09:%02d:00', $k), $me);
    }
    Clock::fix(manila('2026-12-02 12:00'));
    asRole($me, 'owner');
    foreach ([['2026-11-01', '2026-11-30'], ['2026-12-01', '2026-12-02'], ['2026-11-01', '2026-12-02'], ['2026-10-01', '2026-10-31']] as [$from, $to]) {
        $p = between($from, $to);
        $s = Sales::forPeriod($p);
        $what = "$from to $to";
        $rows = tableUnder(fileRows(download('sales', $from, $to)), 'Day', 'Gross sales (PHP)');
        $figures = static fn (array $d): array => [...array_map(static fn (string $k): string => Csv::pesos($d[$k]), ['gross', 'discounts', 'sales', 'refunds', 'net']), (string) $d['paid']];
        same([...array_map(static fn (string $day): array => [$day, ...$figures($s['days'][$day])], $p->dates()), ['Total', ...$figures($s)]], $rows, "$what: sales by day");

        $rows = fileRows(download('payments', $from, $to));
        $list = tableUnder($rows, 'Date and time', 'Order number');
        $total = array_pop($list);
        $sum = static fn (int $column): int => (int) array_sum(array_map(static fn (array $r): int => (int) str_replace('.', '', $r[$column]), $list));
        same([$s['sales'] - $s['unrecorded'], $s['refunds'], $s['voided']], [$sum(7), $sum(8), $sum(9)], "$what: each column adds up to the screen's figure");
        same(array_map(Csv::pesos(...), [$sum(7), $sum(8), $sum(9)]), array_slice($total, 7), "$what: and to its total");
        same([$s['paid'] - $s['unrecorded_orders'] + $s['free'], $s['refund_count'], $s['voids']], array_map(static fn (int $c): int => count(array_filter($list, static fn (array $r): bool => $r[$c] !== '')), [7, 8, 9]), "$what: how many");
        same($s['free'], count(array_keys(array_column($list, 5), 'Nothing to pay', true)), "$what: paid by a reward");
        foreach (['Sales' => 'sales', 'Refunds' => 'refunds', 'Net sales' => 'net'] as $label => $k) {
            truthy(in_array([$label, Csv::pesos($s[$k])], $rows, true), "$what: $label");
        }
        same($s['unrecorded_orders'] > 0, in_array(['Before payments were recorded', Csv::pesos($s['unrecorded'])], $rows, true), "$what: before payments");
        foreach (['Cash' => 'cash', 'GCash' => 'gcash'] as $label => $method) {
            $of = array_filter($list, static fn (array $r): bool => $r[4] === $label);
            same([$s['by_method'][$method], $s['refunds_by_method'][$method]], array_map(static fn (int $c): int => (int) array_sum(array_map(static fn (array $r): int => (int) str_replace('.', '', $r[$c]), $of)), [7, 8]), "$what: $label");
        }

        $i = Items::forPeriod($p);
        $rows = fileRows(download('items', $from, $to));
        same([...array_map(static fn (array $g): array => [$g['name'], (string) $g['qty'], Csv::pesos($g['amount'])], $i['groups']), ['Total, gross sales', (string) $i['qty'], Csv::pesos($s['gross'])]], array_map(static fn (array $r): array => array_slice($r, 0, 3), tableUnder($rows, 'Group', 'Quantity')), "$what: groups");
        same([...array_map(static fn (array $x): array => [$x['name'], (string) $x['qty'], Csv::pesos($x['amount']), Csv::pesos($x['refunds']), implode(', earlier ', $x['groups'])], $i['items']), ['Total, gross sales', (string) $i['qty'], Csv::pesos($s['gross']), Csv::pesos($i['refunds']), ''], ['Refunds for whole orders or parts of them', '', '', Csv::pesos($i['other_refunds']), '']],
            array_map(static fn (array $r): array => [$r[0], $r[1], $r[2], $r[4], $r[5] ?? ''], tableUnder($rows, 'Item', 'Quantity')), "$what: items");
        same(array_map(static fn (array $x): array => [$x['name'], (string) $x['qty']], Items::extras($p)), tableUnder($rows, 'Extra', 'Quantity'), "$what: extras");
    }
    // Preparation times: one latte, 18 min 20 s
    $t = PrepTimes::forPeriod(between('2026-11-25', '2026-11-25'));
    $rows = fileRows(download('preparation', '2026-11-25', '2026-11-25'));
    same([
        ['Orders', 'Until started, counter orders', '2.00', '', '1'],
        ['Orders', 'Until ready, counter orders', '20.33', '', '1'],
        ['Orders', 'Until started, online orders', '', '', '0'],
        ['Making an item', 'All items', '18.33', '', '1'],
        ['Making an item', 'Counter orders', '18.33', '', '1'],
        ['Making an item', 'Online orders', '', '', '0'],
        ['Making an item, by group', $t['groups'][0]['name'], '18.33', '', '1'],
    ], tableUnder($rows, 'Part', 'What'));
    same([['Orders', 'Slow counter orders, 15 minutes or longer until ready', '1', '1'], ['Orders', 'Online orders ready on time', '0', '0'], ['Not measured', 'Orders handed over at once', '0', ''], ['Not measured', 'Items never started', '0', ''], ['Not measured', 'Items taken off', '0', ''], ['Not measured', 'Items from before times were recorded', '0', '']],
        array_values(array_filter($rows, static fn (array $r): bool => count($r) === 4 && $r[0] !== 'Part')));
    $rows = tableUnder(fileRows(download('preparation', '2026-11-26', '2026-11-26')), 'Part', 'What');
    same([['Orders', 'Until ready, counter orders', '5.50', '9.00', '10'], ['Making an item', 'All items', '5.50', '9.00', '10']], [$rows[1], $rows[3]], 'with ten measured');
    Clock::fix(null);
});

check('EXPORTS, PRIVACY: no customer, team member, GCash reference or typed note is in any file', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    $pdo = Db::pdo();
    $two = [['Butter Croissant', null, 2], ['Classic Cinnamon Roll', null, 1]];
    $a = soldOn('2026-12-01 09:00', $me, $two, 'gcash', true, 'new', $ana);
    same(true, PaymentService::refund(paymentOf($a), 1000, 'other', 'Zenaida was upset', true, aKey(), $me)['ok']);
    $b = soldOn('2026-12-01 10:00', $me, $two, 'gcash', true, 'new');
    same(true, PaymentService::void(paymentOf($b), 'other', 'Zenaida typed this', false, $me)['ok']);
    soldOn('2026-12-01 10:30', $me, $two, 'gcash', false);
    // Planted in every place a person can type in, and reasons that nobody can choose
    $pdo->exec("UPDATE orders SET customer_name = 'Zenaida Cruz', customer_phone = '0917 555 1234', note = 'Zenaida: less ice'");
    $pdo->exec("UPDATE payments SET reference = 'REF9988776655'");
    $pdo->exec("UPDATE payment_events SET note = 'Zenaida note', detail = 'Zenaida detail'");
    $pdo->exec("UPDATE users SET name = 'Rosalinda Team', email = 'rosalinda@tto.test' WHERE id = $me");
    $pdo->exec("UPDATE customers SET name = 'Zenaida Cruz', email = 'zenaida@example.test'");
    $pdo->exec("UPDATE refunds SET reason = 'Zenaida called'");
    $pdo->exec("UPDATE payment_events SET reason = 'Zenaida called' WHERE event = 'voided'");
    $pdo->exec("UPDATE devices SET name = 'Rosalinda tablet'");
    asRole($me, 'owner');
    foreach (array_keys(Export::REPORTS) as $report) {
        $body = download($report, '2026-12-01', '2026-12-01')->body;
        truthy(str_contains($body, 'Demonstration business. Not an accounting record.'), $report);
        foreach (['Zenaida', 'Cruz', '555 1234', '0917', 'REF99', 'Rosalinda', '@', 'less ice', 'called'] as $private) {
            truthy(!str_contains($body, $private), "$report: no \"$private\"");
        }
    }
    $list = tableUnder(fileRows(download('payments', '2026-12-01', '2026-12-01')), 'Date and time', 'Order number');
    same([['Partly refunded', ''], ['', 'Other'], ['Voided', 'Other'], ['Paid', '']], array_map(static fn (array $r): array => [$r[5], $r[6]], array_slice($list, 0, 4)), 'a reason that is not on the list is "Other"');
    foreach (downloads() as [, $details]) {
        same(['report', 'from', 'to', 'rows'], array_keys($details), 'only these are recorded');
    }
    Clock::fix(null);
});

check('EXPORTS, NAMES typed in the menu that look like a formula are harmless in the file, and unchanged on the screen', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $names = ['Butter Croissant' => '=HYPERLINK("https://x.test","Free")', 'Classic Cinnamon Roll' => '+1 Roll', 'House Blend' => '-Blend, "ñ" ₱5', 'Matcha Latte' => '@Latte;=1+1'];
    $s = Db::pdo()->prepare('UPDATE products SET name = ? WHERE name = ?');
    foreach ($names as $was => $name) {
        $s->execute([$name, $was]);
    }
    Db::pdo()->exec("UPDATE categories SET name = '=Drinks' WHERE slug = 'drinks'");
    Db::pdo()->exec("UPDATE extras SET name = '-Oat' WHERE name = 'Oat milk'");
    Db::pdo()->exec("UPDATE branches SET name = '=Branch' WHERE is_default = 1");
    soldOn('2026-12-01 09:00', $me, [[$names['Butter Croissant'], null, 1], [$names['Classic Cinnamon Roll'], null, 1], [$names['House Blend'], null, 1], [$names['Matcha Latte'], 'iced', 1, ['-Oat']]]);
    asRole($me, 'owner');
    $rows = fileRows(download('items', '2026-12-01', '2026-12-01'));
    $items = array_column(tableUnder($rows, 'Item', 'Quantity'), 0);
    foreach (["'=HYPERLINK(\"https://x.test\",\"Free\")", "'+1 Roll", "'-Blend, \"ñ\" ₱5", "'@Latte;'=1+1"] as $safe) {
        truthy(in_array($safe, $items, true), $safe);
    }
    same(["'=Branch", true, ["'-Oat"]], [$rows[2][1], in_array("'=Drinks", array_column(tableUnder($rows, 'Group', 'Quantity'), 0), true), array_column(tableUnder($rows, 'Extra', 'Quantity'), 0)]);
    foreach (array_keys(Export::REPORTS) as $report) {
        foreach (fileRows(download($report, '2026-12-01', '2026-12-01')) as $row) {
            foreach ($row as $cell) {
                truthy(!preg_match('/^\s*[=+@]|^\s*-(?!\d+(\.\d+)?$)/', $cell), "$report: \"$cell\" can't start a formula");
            }
        }
    }
    truthy(str_contains(reportPage('/admin/reports/items', ['from' => '2026-12-01', 'to' => '2026-12-01']), '>+1 Roll<'), 'the screen shows the name as it is');
    Clock::fix(null);
});

check('EXPORTS, ACCESS: only the owner; each file also needs what its page needs; no file for a wrong report, period or branch', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    soldOn('2026-12-01 09:00', $me, [['Butter Croissant', null, 1]]);
    $day = '2026-12-01';
    $reports = array_keys(Export::REPORTS);
    $statuses = static fn (): array => array_map(static fn (string $r): int => download($r, $day, $day)->status, $reports);
    $pages = ['/admin/reports' => ['Download sales by day', 'Download payments and refunds'], '/admin/reports/items' => ['Download items and groups'], '/admin/reports/preparation' => ['Download preparation times'], '/admin/reports/loyalty' => ['Download discounts and loyalty']];
    foreach (['cashier', 'kitchen', 'manager'] as $role) {
        asRole($me, $role);
        same([403, 403, 403, 403, 403], $statuses(), $role);
    }
    foreach ($pages as $path => $_) {
        truthy(!str_contains(reportPage($path), 'Download'), "$path: nothing to download for a manager");
    }
    same([], downloads(), 'nothing was made');
    asRole($me, 'owner');
    foreach ($pages as $path => $buttons) {
        $b = reportPage($path, ['from' => $day, 'to' => $day]);
        preg_match_all('#<button[^>]+name="report" value="([a-z]+)"[^>]*>([^<]+)</button>#', $b, $m);
        same($buttons, $m[2], $path);
        truthy(str_contains($b, 'method="post" action="/admin/reports/export"') && str_contains($b, '<input type="hidden" name="from" value="2026-12-01"><input type="hidden" name="to" value="2026-12-01">') && !preg_match('/\s(style|on[a-z]+)="/', $b), "$path: its own days");
        foreach ($m[1] as $k) {
            same(200, download($k, $day, $day)->status, $k);
        }
    }
    foreach (['/admin', '/admin/summary', '/admin/activity', '/admin/payments'] as $path) {
        truthy(!str_contains(reportPage($path), 'Download'), "$path has no file");
    }
    same(5, count(downloads()));

    // A role that may download, but not see the payments, or no reports at all
    $drop = static function (string $code): void {
        Db::pdo()->exec("DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code = 'owner' AND rp.permission_code = '$code'");
        Auth::reset();
    };
    $drop('payments.view');
    same([200, 403, 200, 200, 200], $statuses(), 'without payments');
    truthy(!str_contains(reportPage('/admin/reports'), 'Download payments'), 'no button for it either');
    $drop('reports.view');
    same([403, 403, 403, 403, 403], $statuses(), 'without reports');
    Db::pdo()->exec("INSERT INTO role_permissions (role_id, permission_code) SELECT id, c FROM roles JOIN (SELECT 'reports.view' AS c UNION SELECT 'payments.view') x WHERE code = 'owner'");
    $n = count(downloads());

    // No file, and no record of one
    same([404, 404, 404], [download('activity', $day, $day)->status, download('', $day, $day)->status, post('/admin/reports/export', ['report' => ['sales']])->status]);
    same(403, post('/admin/reports/export', ['report' => 'sales', 'from' => $day, 'to' => $day], false)->status, 'without the form check');
    same([405, 404], [App::handle(new Request('GET', '/admin/reports/export', [], ['report' => 'sales']))->status, App::handle(new Request('GET', '/admin/activity/export'))->status], 'a link can\'t start one, and activity has none');
    Clock::fix(manila('2026-12-05 12:00'));
    foreach ([['2026-12-04', '2026-12-01', 'The first date is after the last one.'], ['2026-12-01', '2026-12-06', 'Choose dates up to today.'], ['2025-12-01', '2026-12-05', 'Choose at most 366 days.'], ['=1', '2026-12-05', "That isn't a date."], ['', '2026-12-05', 'Choose both dates.']] as [$from, $to, $why]) {
        foreach ($reports as $report) {
            $r = download($report, $from, $to);
            truthy($r->status === 422 && !isset($r->headers['Content-Disposition']) && str_contains(html_entity_decode($r->body), "$why Today is shown."), "$report, $from to $to: $why");
        }
    }
    same($n, count(downloads()), 'no file, no record');
    newVisitor();
    same(303, download('sales', $day, $day)->status, 'signed out');
    Clock::fix(null);
});

check('EXPORTS, BRANCH: only a branch where this person may download, with its own figures and name', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    soldOn('2026-12-01 09:00', $me, [['Butter Croissant', null, 1]]);          // ₱95 here
    $there = soldOn('2026-12-01 09:30', $me, [['Butter Croissant', null, 4]]); // ₱380 there
    PaymentService::refund(paymentOf($there), 1000, 'quality', '', true, aKey(), $me);
    $pdo = Db::pdo();
    $pdo->exec("INSERT INTO branches (code, name) VALUES ('second', 'Second branch')");
    $two = (int) $pdo->lastInsertId();
    $pdo->exec("UPDATE orders SET branch_id = $two WHERE id = $there");
    $pdo->exec("UPDATE payments SET branch_id = $two WHERE order_id = $there");
    asRole($me, 'owner');
    $day = '2026-12-01';
    $paid = static fn (Response $r): array => array_slice(tableUnder(fileRows($r), 'Date and time', 'Order number')[count(tableUnder(fileRows($r), 'Date and time', 'Order number')) - 1], 7);
    same(['95.00', '0.00', '0.00'], $paid(download('payments', $day, $day)), 'here');
    $r = download('payments', $day, $day, ['branch' => (string) $two]);
    truthy($r->status === 422 && str_contains(html_entity_decode($r->body), "That branch isn't available"), 'no role there');
    $role = static function (string $code) use ($pdo, $me, $two): void {
        $pdo->exec("REPLACE INTO user_roles (user_id, branch_id, role_id) SELECT $me, $two, id FROM roles WHERE code = '$code'");
        Auth::reset();
    };
    $role('manager');
    same(403, download('payments', $day, $day, ['branch' => (string) $two])->status, 'may see it there, but not download');
    $q = ['from' => $day, 'to' => $day, 'branch' => (string) $two];
    truthy(!str_contains(reportPage('/admin/reports', $q), 'Download'), 'so no button');
    same(1, count(downloads()));
    $role('owner');
    truthy(str_contains(reportPage('/admin/reports', $q), '<input type="hidden" name="branch" value="' . $two . '">'), 'the file is about the branch on the page');
    $r = download('payments', $day, $day, ['branch' => (string) $two]);
    same([['380.00', '10.00', '0.00'], 'Second branch'], [$paid($r), fileRows($r)[2][1]], 'there');
    same(['report' => 'payments', 'from' => $day, 'to' => $day, 'rows' => 2, 'branch' => $two], downloads()[1][1]);
    truthy(str_contains(ActivityLog::search(Period::ofDay(new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'))), 'reports')[0]['text'], 'for 1 December 2026, Second branch, with 2 rows.'), 'in the activity records');
    Clock::fix(null);
});

check('EXPORTS, RECORDED: who, which report, which period and how many rows; without the record there is no file', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    soldOn('2026-12-01 09:00', $me, [['Butter Croissant', null, 1]]);
    asRole($me, 'owner');
    Clock::fix(manila('2026-12-01 12:00'));
    $sums = static fn (): array => Db::pdo()->query('CHECKSUM TABLE orders, order_items, order_item_events, payments, payment_events, refunds, reward_redemptions, loyalty_transactions')->fetchAll();
    $was = $sums();
    foreach (array_keys(Export::REPORTS) as $report) {
        download($report, '2026-11-01', '2026-11-30'); // nothing was sold
        download($report, '2026-12-01', '2026-12-01');
    }
    $of = static fn (string $report, int $empty, int $rows): array => [[$me, ['report' => $report, 'from' => '2026-11-01', 'to' => '2026-11-30', 'rows' => $empty]], [$me, ['report' => $report, 'from' => '2026-12-01', 'to' => '2026-12-01', 'rows' => $rows]]];
    same([...$of('sales', 30, 1), ...$of('payments', 0, 1), ...$of('items', 0, 2), ...$of('preparation', 12, 12), ...$of('loyalty', 18, 18)], downloads());
    same($was, $sums(), 'nothing else changed');
    $rows = fileRows(download('payments', '2026-11-01', '2026-11-30'));
    same([[['Total', '', '', '', '', '', '', '0.00', '0.00', '0.00']], true], [tableUnder($rows, 'Date and time', 'Order number'), in_array(['Net sales', '0.00'], $rows, true)], 'an empty period is a whole file');
    $name = (string) Db::pdo()->query("SELECT name FROM users WHERE id = $me")->fetchColumn();
    Db::pdo()->exec("UPDATE audit_logs SET created_at = '2026-12-01 11:00:00'");
    $b = reportPage('/admin/activity', ['kind' => 'reports']);
    truthy(str_contains($b, "$name downloaded the report \"Items and groups\" for 1 November 2026 to 30 November 2026, with 0 rows.") && str_contains($b, "$name downloaded the report \"Sales by day\" for 1 December 2026, with 1 row.") && substr_count($b, 'class="what"') === 11 && !str_contains($b, 'Hidden detail'), 'on the Activity page');

    // The record can't be saved: an error page, and no part of the file
    Db::pdo()->exec('RENAME TABLE audit_logs TO audit_logs_away');
    try {
        foreach (array_keys(Export::REPORTS) as $report) {
            $r = download($report, '2026-12-01', '2026-12-01');
            same([500, 'text/html; charset=utf-8', false], [$r->status, $r->headers['Content-Type'], isset($r->headers['Content-Disposition']) || str_contains($r->body, Export::NOTICE) || str_contains($r->body, '95.00')], $report);
        }
    } finally {
        Db::pdo()->exec('RENAME TABLE audit_logs_away TO audit_logs');
    }
    same([11, false], [count(downloads()), Db::pdo()->inTransaction()]);
    Clock::fix(null);
});

check('EXPORTS, DATABASE: undoing removes the permission and keeps every record; upgrading brings it back', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Clock::fix(null);
    ownerSession();
    $pdo = Db::pdo();
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $go = static function () use ($today): int {
        Auth::reset();
        return download('sales', $today, $today)->status;
    };
    same(200, $go());
    $may = static fn (): array => $pdo->query("SELECT r.code FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE rp.permission_code = 'reports.export'")->fetchAll(PDO::FETCH_COLUMN);
    $rest = static fn (): array => [$pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll(), (int) $pdo->query("SELECT COUNT(*) FROM role_permissions WHERE permission_code <> 'reports.export'")->fetchColumn()];
    $was = $rest();
    same(['owner'], $may());
    $file = '0029_add_export_permission.sql';
    foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . "/scripts/undo/$file")) as $sql) {
        $pdo->exec($sql);
    }
    same([[], $was, 403], [$may(), $rest(), $go()], 'undone: nobody can download, and the records stay');
    truthy(!str_contains(reportPage('/admin/reports'), 'Download'), 'and the page has no button');
    same([$file], (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate());
    same([['owner'], $was, 200], [$may(), $rest(), $go()], 'upgraded again');
});
