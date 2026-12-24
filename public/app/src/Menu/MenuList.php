<?php
declare(strict_types=1);

namespace Tto\Menu;

use Tto\Audit\Audit;
use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** What groups, items and extras share: moving up and down, and the records of what changed. */
final class MenuList
{
    /** Swaps a row with its neighbour. Table and column names come from the app, never from a request. */
    public static function move(string $table, int $id, bool $up, ?string $within = null): void
    {
        Db::tx(static function (\PDO $pdo) use ($table, $id, $up, $within): void {
            $where = $within === null ? '' : " WHERE $within = (SELECT $within FROM $table WHERE id = " . $id . ')';
            $ids = array_map('intval', $pdo->query("SELECT id FROM $table$where ORDER BY sort_order, id FOR UPDATE")->fetchAll(\PDO::FETCH_COLUMN));
            $at = array_search($id, $ids, true);
            $to = $at === false ? -1 : $at + ($up ? -1 : 1);
            if (!isset($ids[$to])) {
                return; // already first or last
            }
            [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
            $s = $pdo->prepare("UPDATE $table SET sort_order = ? WHERE id = ?");
            foreach ($ids as $i => $x) {
                $s->execute([$i + 1, $x]);
            }
        });
    }

    /**
     * Records each kind of change once. Call it inside the transaction that saves the change.
     * @param array<string,mixed>|null $before null for a new row @param array<string,mixed> $after
     */
    public static function record(string $type, int $id, ?array $before, array $after): void
    {
        $name = (string) $after['name'];
        if ($before === null) {
            Audit::record("$type.created", $type, $id, ['name' => $name] + (isset($after['price']) ? ['price' => (int) $after['price']] : []));
            return;
        }
        if ($before['name'] !== $name) {
            Audit::record("$type.renamed", $type, $id, ['from' => $before['name'], 'to' => $name]);
        }
        if (isset($after['price']) && (int) $before['price'] !== (int) $after['price']) {
            Audit::record("$type.price_changed", $type, $id, ['name' => $name, 'from' => (int) $before['price'], 'to' => (int) $after['price']]);
        }
        if ((int) $before['is_active'] !== (int) $after['is_active']) {
            Audit::record((int) $after['is_active'] === 1 ? "$type.shown" : "$type.hidden", $type, $id, ['name' => $name]);
        }
        foreach (['note', 'intro'] as $text) {
            if (array_key_exists($text, $after) && (string) $before[$text] !== (string) $after[$text]) {
                Audit::record("$type.text_changed", $type, $id, ['name' => $name]);
                break;
            }
        }
    }
}
