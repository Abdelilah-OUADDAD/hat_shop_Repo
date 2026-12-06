<?php

namespace App\Modules\Checkout\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** Runs every minute (Scheduler). Finds overdue holds and fans out one small job per checkout session. */
class DispatchExpiredCheckoutSessionsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct()
    {
        $this->onQueue('inventory');
    }

    public function handle(): void
    {
        DB::table('inventory_reservations')              // served by the partial index on (expires_at) WHERE active
            ->where('status', 'active')
            ->whereRaw('expires_at <= now()')
            ->distinct()
            ->limit((int) config('shop.expiry_batch_size'))
            ->pluck('checkout_session_id')
            ->each(fn (string $sessionId) => ExpireCheckoutSessionJob::dispatch($sessionId));
    }
}
