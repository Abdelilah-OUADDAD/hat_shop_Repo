<?php

namespace App\Modules\Inventory\Exceptions;

use App\Support\BusinessRuleViolation;

/** Raised when something tries to convert a reservation that is not active (e.g. already converted). */
final class ReservationNotActiveException extends BusinessRuleViolation
{
    public function __construct(string $checkoutSessionId)
    {
        parent::__construct("Checkout session {$checkoutSessionId} has no active reservations to convert");
    }

    public function userMessageKey(): string
    {
        return 'shop.errors.reservation_not_active';
    }
}
