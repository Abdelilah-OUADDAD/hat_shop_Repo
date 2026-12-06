<?php

namespace App\Modules\Customers\Models;

use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['name', 'email', 'message', 'locale', 'ip_hash'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}
