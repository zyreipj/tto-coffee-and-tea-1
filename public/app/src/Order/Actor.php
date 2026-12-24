<?php
declare(strict_types=1);

namespace Tto\Order;

defined('TTO_PUBLIC') || exit;

/** Who changes an order or its items, from which screen, and on which registered device. */
final class Actor
{
    /** @param 'team'|'customer'|'system' $type */
    public function __construct(
        public readonly string $type,
        public readonly ?int $id,
        public readonly string $source,
        public readonly ?int $deviceId = null,
    ) {
    }
}
