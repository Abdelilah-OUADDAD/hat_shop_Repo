<?php

namespace App\Modules\Inventory\Exceptions;

use App\Support\BusinessRuleViolation;

final class ReservationExpiredException extends BusinessRuleViolation
{
    public function __construct(string $checkoutSessionId)
    {
        parent::__construct("Reservation hold expired for checkout session {$checkoutSessionId}");
    }

    public function userMessageKey(): string
    {
        return 'shop.errors.reservation_expired';
    }
}
