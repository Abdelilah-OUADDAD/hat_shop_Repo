<?php

namespace App\Modules\Notifications\Enums;

enum SubscriptionType: string
{
    case NewProduct = 'new_product';
    case BackInStock = 'back_in_stock';
}
