<?php

namespace App\Modules\Payments\Enums;

enum CollectionSource: string
{
    case Admin = 'admin';
    case Carrier = 'carrier';
}
