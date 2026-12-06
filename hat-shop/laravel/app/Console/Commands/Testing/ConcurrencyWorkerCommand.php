<?php

namespace App\Console\Commands\Testing;

use App\Modules\Cart\Models\Cart;
use App\Modules\Checkout\Models\CheckoutSession;
use App\Modules\Inventory\Services\StockReservationService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * Used ONLY by the automated concurrency tests: each OS process started from the tests runs this command,
 * so every worker has its own PHP process and its own PostgreSQL connection (genuine concurrency).
 * It refuses to run outside the `testing` environment.
 */
class ConcurrencyWorkerCommand extends Command
{
    protected $signature = 'shop:testing:worker {action : reserve|expire} {--lines= : "variantId:qty,variantId:qty"} {--session=} {--start-at=}';

    protected $description = 'Test-only worker for concurrency tests';

    protected $hidden = true;

    public function handle(StockReservationService $reservations): int
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! app()->environment('testing') || ! str_ends_with($database, '_testing')) {
            $this->error("Refusing to run: environment must be 'testing' and the database a *_testing one (got '{$database}').");

            return self::FAILURE;
        }

        $sessionId = $this->option('session');
        $lines = $this->parseLines((string) $this->option('lines'));

        if ($this->argument('action') === 'reserve') {
            $sessionId = $this->newSession();          // prepared BEFORE the start barrier
        }

        $startAt = (float) $this->option('start-at');  // all workers spin until the same instant
        while ($startAt > 0 && microtime(true) < $startAt) {
            usleep(200);
        }

        try {
            $result = match ($this->argument('action')) {
                'reserve' => ['result' => 'ok', 'count' => $reservations->reserve($sessionId, $lines)->count()],
                'expire' => ['result' => 'ok', 'released' => $reservations->expireSession($sessionId)],
            };
        } catch (Throwable $e) {
            $result = ['result' => class_basename($e), 'message' => $e->getMessage()];
        }

        $this->line('RESULT:'.json_encode($result));

        return self::SUCCESS;
    }

    /** @return array<int, int> */
    private function parseLines(string $raw): array
    {
        $lines = [];
        foreach (array_filter(explode(',', $raw)) as $pair) {
            [$variantId, $quantity] = explode(':', $pair);
            $lines[(int) $variantId] = (int) $quantity;
        }

        return $lines;
    }

    private function newSession(): string
    {
        $cart = Cart::create(['guest_token' => (string) Str::uuid(), 'status' => 'active']);

        return CheckoutSession::create([
            'cart_id' => $cart->id, 'status' => 'active', 'quoted_subtotal' => 100, 'expires_at' => now()->addMinutes(15),
        ])->id;
    }
}
