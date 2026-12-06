<?php

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Model;

/** Append-only audit trail of payment changes. */
class PaymentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['payment_id', 'from_status', 'to_status', 'actor_id', 'source', 'amount', 'note'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
