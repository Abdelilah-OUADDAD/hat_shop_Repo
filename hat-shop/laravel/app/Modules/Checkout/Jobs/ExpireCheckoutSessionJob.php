<?php

namespace App\Modules\Checkout\Jobs;

use App\Modules\Checkout\Enums\CheckoutSessionStatus;
use App\Modules\Checkout\Models\CheckoutSession;
use App\Modules\Inventory\Services\StockReservationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent: running it twice, or from two workers at once, releases the stock exactly once
 * because the inventory service re-checks the reservation state while holding the row locks.
 */
class ExpireCheckoutSessionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public readonly string $checkoutSessionId)
    {
        $this->onQueue('inventory');
    }

    public function handle(StockReservationService $reservations): void
    {
        DB::transaction(function () use ($reservations): void {
            $reservations->expireSession($this->checkoutSessionId);   // lock order: levels -> reservations ...

            CheckoutSession::query()                                  // ... -> session (last, same order as everywhere)
                ->whereKey($this->checkoutSessionId)
                ->where('status', CheckoutSessionStatus::Active->value)
                ->whereRaw('expires_at <= now()')
                ->update(['status' => CheckoutSessionStatus::Expired->value, 'updated_at' => now()]);
        });
    }
}
