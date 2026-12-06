<?php

namespace App\Modules\Inventory\Events;

/** Dispatched AFTER the database commit when a sold-out variant has stock again. */
final readonly class VariantRestocked
{
    public function __construct(public int $variantId) {}
}
