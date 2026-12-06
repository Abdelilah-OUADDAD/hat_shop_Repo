<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Enums\SubscriptionType;
use Illuminate\Database\Eloquent\Model;

class EmailSubscription extends Model
{
    protected $fillable = ['user_id', 'email', 'locale', 'type', 'variant_id', 'unsubscribe_token', 'confirmed_at', 'unsubscribed_at', 'notified_at'];

    protected function casts(): array
    {
        return [
            'type' => SubscriptionType::class,
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }
}
