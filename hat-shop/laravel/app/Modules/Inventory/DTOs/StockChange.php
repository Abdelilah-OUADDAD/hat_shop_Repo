<?php

namespace App\Modules\Inventory\DTOs;

/** Result of a stock operation, so callers can react (e.g. back-in-stock emails) after commit. */
final readonly class StockChange
{
    public function __construct(
        public int $variantId,
        public int $onHandAfter,
        public int $reservedAfter,
        public int $availableBefore,
        public int $availableAfter,
        public int $movementId,
    ) {}

    public function becameAvailable(): bool
    {
        return $this->availableBefore <= 0 && $this->availableAfter > 0;
    }
}
