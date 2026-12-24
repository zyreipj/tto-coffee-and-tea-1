<?php
declare(strict_types=1);

namespace Tto\Audit;

use Tto\Auth\Auth;
use Tto\Branch;
use Tto\Db;

defined('TTO_PUBLIC') || exit;

/**
 * Activity records: who changed what, and when. There is deliberately no update or delete here.
 * Call it inside Db::tx() with the change itself, so a change is never saved without its record.
 * Never pass passwords, tokens, or a customer's name, email or phone.
 */
final class Audit
{
    /** @param array<string,mixed> $details short facts, such as the old and new price */
    public static function record(string $action, ?string $subjectType = null, ?int $subjectId = null, array $details = []): void
    {
        $id = Auth::user()['id'] ?? null;
        self::write($id !== null ? 'team' : 'system', $id !== null ? (int) $id : null, $action, $subjectType, $subjectId, $details);
    }

    /** @param array<string,mixed> $details */
    public static function recordCustomer(int $customerId, string $action, array $details = []): void
    {
        self::write('customer', $customerId, $action, 'customer', $customerId, $details);
    }

    /**
     * For a change whose maker is already known, such as a guest (no id) or the system.
     * @param 'team'|'customer'|'system' $actorType @param array<string,mixed> $details
     */
    public static function recordAs(string $actorType, ?int $actorId, string $action, ?string $subjectType = null, ?int $subjectId = null, array $details = []): void
    {
        self::write($actorType, $actorId, $action, $subjectType, $subjectId, $details);
    }

    /** @param array<string,mixed> $details */
    private static function write(string $actorType, ?int $actorId, string $action, ?string $subjectType, ?int $subjectId, array $details): void
    {
        foreach (array_keys($details) as $k) {
            if (preg_match('/pass|token|secret|hash|email|phone/i', (string) $k)) {
                throw new \LogicException("Audit details must not contain \"$k\".");
            }
        }
        Db::pdo()->prepare('INSERT INTO audit_logs (branch_id, actor_type, actor_id, action, subject_type, subject_id, details) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([Branch::currentId(), $actorType, $actorId, $action, $subjectType, $subjectId, $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);
    }
}
