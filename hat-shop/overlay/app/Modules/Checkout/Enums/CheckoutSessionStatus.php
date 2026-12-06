<?php

namespace App\Modules\Checkout\Enums;

enum CheckoutSessionStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
