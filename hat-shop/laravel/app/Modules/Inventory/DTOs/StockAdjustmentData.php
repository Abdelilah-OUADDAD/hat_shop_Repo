<?php

namespace App\Modules\Inventory\DTOs;

/** A manual stock correction by an administrator. A reason is mandatory for the audit trail. */
final readonly class StockAdjustmentData
{
    public function __construct(
        public int $variantId,
        public int $delta,
        public string $reason,
        public ?int $actorId = null,
    ) {}
}
