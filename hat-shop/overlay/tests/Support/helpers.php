<?php

use App\Modules\Cart\Models\Cart;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Checkout\Models\CheckoutSession;
use App\Modules\Inventory\Models\InventoryLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

function sellableVariant(int $stock): ProductVariant
{
    return ProductVariant::factory()->withStock($stock)->create();
}

function newCheckoutSession(int $ttlMinutes = 15): string
{
    $cart = Cart::create(['guest_token' => (string) Str::uuid(), 'status' => 'active']);

    return CheckoutSession::create([
        'cart_id' => $cart->id, 'status' => 'active', 'quoted_subtotal' => 100, 'expires_at' => now()->addMinutes($ttlMinutes),
    ])->id;
}

/** @return array{on_hand: int, reserved: int, available: int} */
function stockOf(int $variantId): array
{
    $level = InventoryLevel::query()->findOrFail($variantId);

    return ['on_hand' => $level->on_hand, 'reserved' => $level->reserved, 'available' => $level->available];
}

function insertOrderFor(string $sessionId, float $subtotal = 100.0): int
{
    return DB::table('orders')->insertGetId([
        'number' => 'HT-'.DB::selectOne("select nextval('order_number_seq') as n")->n,
        'checkout_session_id' => $sessionId,
        'customer_name' => 'Test', 'customer_email' => 'test@example.test', 'customer_phone' => '0612345678',
        'ship_recipient_name' => 'Test', 'ship_phone' => '0612345678',
        'ship_city_name' => json_encode(['fr' => 'Rabat']), 'ship_zone_name' => json_encode(['fr' => 'Rabat-Salé-Kénitra']),
        'ship_address_line' => '1 rue test',
        'subtotal' => $subtotal, 'shipping_fee' => 0, 'total' => $subtotal,
    ]);
}

/** Make a reservation overdue without waiting (the DB clock is the authority, so we edit expires_at). */
function makeReservationsOverdue(string $sessionId): void
{
    DB::table('inventory_reservations')->where('checkout_session_id', $sessionId)->update(['expires_at' => DB::raw("now() - interval '1 minute'")]);
    DB::table('checkout_sessions')->where('id', $sessionId)->update(['expires_at' => DB::raw("now() - interval '1 minute'")]);
}

/**
 * Starts one real OS process per entry (own PHP process, own PostgreSQL connection), releases them all
 * at the same instant, and returns their decoded results.
 *
 * @param  list<list<string>>  $workers  CLI arguments of each worker
 * @return list<array<string, mixed>>
 */
/** Environment for child processes: pinned to the test database no matter what the shell/Docker says. */
function testWorkerEnv(): array
{
    return ['APP_ENV' => 'testing', 'DB_DATABASE' => config('database.connections.'.config('database.default').'.database')];
}

function runConcurrentWorkers(array $workers, float $startInSeconds = 5.0): array
{
    $startAt = microtime(true) + $startInSeconds;
    $processes = array_map(function (array $args) use ($startAt): Process {
        $process = new Process([PHP_BINARY, base_path('artisan'), 'shop:testing:worker', ...$args, "--start-at={$startAt}"], base_path(), testWorkerEnv());
        $process->setTimeout(120);
        $process->start();

        return $process;
    }, $workers);

    return array_map(fn (Process $p): array => decodeWorkerOutput($p), $processes);
}

/** @return array<string, mixed> */
function decodeWorkerOutput(Process $process): array
{
    $process->wait();
    foreach (array_reverse(explode("\n", $process->getOutput())) as $line) {
        if (str_starts_with($line, 'RESULT:')) {
            return json_decode(substr($line, 7), true);
        }
    }

    return ['result' => 'worker-crashed', 'message' => $process->getOutput().$process->getErrorOutput()];
}
