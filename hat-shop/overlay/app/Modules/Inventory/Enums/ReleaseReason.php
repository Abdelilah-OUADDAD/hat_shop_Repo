<?php

namespace App\Modules\Inventory\Enums;

enum ReleaseReason: string
{
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Replaced = 'replaced';
}
