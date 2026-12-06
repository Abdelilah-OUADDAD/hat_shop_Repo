<?php

namespace App\Modules\Payments\Models;

use App\Modules\Payments\Enums\CollectionSource;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Status changes go through PaymentService (next phase), which also writes payment_events. */
class Payment extends Model
{
    protected $guarded = ['id', 'status'];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'collection_source' => CollectionSource::class,
            'amount_due' => 'decimal:2',
            'amount_collected' => 'decimal:2',
            'collected_at' => 'datetime',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->orderBy('created_at');
    }
}
