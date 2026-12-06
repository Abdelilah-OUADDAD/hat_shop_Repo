<?php

namespace App\Modules\Cart\Enums;

enum CartStatus: string
{
    case Active = 'active';
    case Converted = 'converted';
    case Merged = 'merged';
    case Abandoned = 'abandoned';
}
