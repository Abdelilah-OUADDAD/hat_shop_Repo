<?php

namespace App\Modules\Customers\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Admin = 'admin';
}
