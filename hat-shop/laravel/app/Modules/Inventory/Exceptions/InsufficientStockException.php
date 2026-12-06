<?php

namespace App\Modules\Inventory\Exceptions;

use App\Support\BusinessRuleViolation;

final class InsufficientStockException extends BusinessRuleViolation
{
    /** @param array<int, array{requested: int, available: int}> $shortages keyed by variant id */
    public function __construct(public readonly array $shortages)
    {
        parent::__construct('Insufficient stock for variants: '.implode(',', array_keys($shortages)));
    }

    public function userMessageKey(): string
    {
        return 'shop.errors.insufficient_stock';
    }
}
