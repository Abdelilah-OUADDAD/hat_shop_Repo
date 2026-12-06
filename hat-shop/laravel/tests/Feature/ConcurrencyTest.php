<?php

use App\Modules\Inventory\Models\InventoryMovement;
use App\Modules\Inventory\Models\InventoryReservation;
use App\Modules\Inventory\Services\InventoryReconciler;
use App\Modules\Inventory\Services\StockReservationService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 | GENUINE concurrency: every worker is a separate PHP process with its own PostgreSQL connection,
 | all released at the same instant. These tests are slow on purpose (process start-up) and need the
 | real PostgreSQL test database: SQLite cannot reproduce row-level locking.
 */

afterEach(fn () => expect(app(InventoryReconciler::class)->findDiscrepancies())->toBeEmpty());

it('lets exactly one of six simultaneous customers reserve the last unit', function () {
    $variant = sellableVariant(1);

    $results = runConcurrentWorkers(array_fill(0, 6, ['reserve', "--lines={$variant->id}:1"]));

    expect(collect($results)->where('result', 'ok'))->toHaveCount(1)
        ->and(collect($results)->where('result', 'InsufficientStockException'))->toHaveCount(5);
    expect(stockOf($variant->id))->toBe(['on_hand' => 1, 'reserved' => 1, 'available' => 0]);
    expect(InventoryReservation::where('variant_id', $variant->id)->where('status', 'active')->count())->toBe(1);
    expect(InventoryMovement::where('variant_id', $variant->id)->where('type', 'reservation_created')->count())->toBe(1);
});

it('never deadlocks when checkouts lock the same variants in opposite order', function () {
    [$a, $b] = [sellableVariant(10), sellableVariant(10)];

    $results = runConcurrentWorkers([
        ['reserve', "--lines={$a->id}:1,{$b->id}:1"], ['reserve', "--lines={$b->id}:1,{$a->id}:1"],
        ['reserve', "--lines={$a->id}:1,{$b->id}:1"], ['reserve', "--lines={$b->id}:1,{$a->id}:1"],
    ]);

    expect(collect($results)->pluck('result')->unique()->all())->toBe(['ok']);
    expect(stockOf($a->id)['reserved'])->toBe(4)->and(stockOf($b->id)['reserved'])->toBe(4);
});

it('leaves no partial reservation when a multi-variant checkout loses the race', function () {
    [$scarce, $plenty] = [sellableVariant(3), sellableVariant(100)];

    $results = runConcurrentWorkers(array_fill(0, 5, ['reserve', "--lines={$scarce->id}:1,{$plenty->id}:1"]));

    expect(collect($results)->where('result', 'ok'))->toHaveCount(3);
    expect(stockOf($scarce->id)['reserved'])->toBe(3)->and(stockOf($plenty->id)['reserved'])->toBe(3);   // failures held nothing
});

it('releases an expired reservation exactly once when four workers race to expire it', function () {
    $variant = sellableVariant(5);
    $session = newCheckoutSession();
    app(StockReservationService::class)->reserve($session, [$variant->id => 2]);
    makeReservationsOverdue($session);

    $results = runConcurrentWorkers(array_fill(0, 4, ['expire', "--session={$session}"]));

    expect(collect($results)->sum('released'))->toBe(1);
    expect(stockOf($variant->id))->toBe(['on_hand' => 5, 'reserved' => 0, 'available' => 5]);
    expect(InventoryMovement::where('type', 'reservation_released')->count())->toBe(1);
});

it('really blocks a second checkout on the same inventory row until the first transaction ends', function () {
    $variant = sellableVariant(1);
    $cfg = config('database.connections.pgsql');
    $holder = new PDO("pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']}", $cfg['username'], $cfg['password']);
    $holder->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $holder->beginTransaction();
    $holder->exec("SELECT 1 FROM inventory_levels WHERE variant_id = {$variant->id} FOR UPDATE");   // "customer A" holds the row

    $worker = new Process([PHP_BINARY, base_path('artisan'), 'shop:testing:worker', 'reserve', "--lines={$variant->id}:1"], base_path(), testWorkerEnv());
    $worker->setTimeout(60);
    $worker->start();                                                                             // "customer B" arrives

    $deadline = microtime(true) + 20;
    do {                                                                                          // wait until PostgreSQL says B is waiting on a lock
        usleep(100_000);
        $waiting = DB::selectOne("select count(*) as n from pg_stat_activity where wait_event_type = 'Lock' and query ilike '%inventory_levels%'")->n;
    } while ($waiting < 1 && microtime(true) < $deadline);

    expect((int) $waiting)->toBeGreaterThanOrEqual(1)->and($worker->isRunning())->toBeTrue();

    $holder->exec("UPDATE inventory_levels SET reserved = 1 WHERE variant_id = {$variant->id}");  // A takes the last unit
    $holder->commit();

    expect(decodeWorkerOutput($worker)['result'])->toBe('InsufficientStockException');            // B then sees the truth
});

it('rolls everything back when the transaction fails midway through reservation creation', function () {
    [$first, $second] = [sellableVariant(5), sellableVariant(5)];
    $session = newCheckoutSession();

    DB::unprepared("
        CREATE FUNCTION test_fail_second_reservation() RETURNS trigger LANGUAGE plpgsql AS \$\$
        BEGIN IF NEW.variant_id = {$second->id} THEN RAISE EXCEPTION 'injected failure'; END IF; RETURN NEW; END; \$\$;
        CREATE TRIGGER test_fail_second BEFORE INSERT ON inventory_reservations FOR EACH ROW EXECUTE FUNCTION test_fail_second_reservation();");

    try {
        expect(fn () => app(StockReservationService::class)->reserve($session, [$first->id => 1, $second->id => 1]))->toThrow(Exception::class);
    } finally {
        DB::unprepared('DROP TRIGGER IF EXISTS test_fail_second ON inventory_reservations; DROP FUNCTION IF EXISTS test_fail_second_reservation();');
    }

    expect(InventoryReservation::where('checkout_session_id', $session)->count())->toBe(0);
    expect(stockOf($first->id)['reserved'])->toBe(0)->and(stockOf($second->id)['reserved'])->toBe(0);
    expect(InventoryMovement::where('type', 'reservation_created')->count())->toBe(0);
});
