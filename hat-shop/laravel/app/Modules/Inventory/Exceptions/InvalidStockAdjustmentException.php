<?php

namespace App\Modules\Inventory\Exceptions;

use App\Support\BusinessRuleViolation;

final class InvalidStockAdjustmentException extends BusinessRuleViolation
{
    public function userMessageKey(): string
    {
        return 'shop.errors.invalid_stock_adjustment';
    }
}
