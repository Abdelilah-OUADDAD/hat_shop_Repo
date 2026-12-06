<?php

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Enums\ReservationStatus;
use App\Modules\Inventory\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Exceptions\ReservationExpiredException;
use App\Modules\Inventory\Exceptions\ReservationNotActiveException;
use App\Modules\Inventory\Models\InventoryMovement;
use App\Modules\Inventory\Models\InventoryReservation;
use App\Modules\Inventory\Services\InventoryReconciler;
use App\Modules\Inventory\Services\StockReservationService;

beforeEach(fn () => $this->service = app(StockReservationService::class));

afterEach(fn () => expect(app(InventoryReconciler::class)->findDiscrepancies())->toBeEmpty());

it('reserves stock without touching physical stock', function () {
    $variant = sellableVariant(5);
    $this->service->reserve(newCheckoutSession(), [$variant->id => 2]);

    expect(stockOf($variant->id))->toBe(['on_hand' => 5, 'reserved' => 2, 'available' => 3]);
    expect(InventoryMovement::where('variant_id', $variant->id)->where('type', MovementType::ReservationCreated->value)->count())->toBe(1);
});

it('reserves several variants in one checkout', function () {
    [$a, $b] = [sellableVariant(3), sellableVariant(4)];
    $this->service->reserve(newCheckoutSession(), [$a->id => 1, $b->id => 2]);

    expect(stockOf($a->id)['reserved'])->toBe(1)->and(stockOf($b->id)['reserved'])->toBe(2);
});

it('reserves nothing at all when one variant is short', function () {
    [$plenty, $scarce] = [sellableVariant(10), sellableVariant(1)];
    $session = newCheckoutSession();

    expect(fn () => $this->service->reserve($session, [$plenty->id => 2, $scarce->id => 5]))
        ->toThrow(InsufficientStockException::class);

    expect(stockOf($plenty->id)['reserved'])->toBe(0)
        ->and(InventoryReservation::where('checkout_session_id', $session)->count())->toBe(0);
});

it('refuses variants that cannot be sold (inactive or unpublished product)', function () {
    $inactive = ProductVariant::factory()->withStock(5)->create(['is_active' => false]);
    expect(fn () => $this->service->reserve(newCheckoutSession(), [$inactive->id => 1]))->toThrow(InsufficientStockException::class);
});

it('reports exactly what is short', function () {
    $variant = sellableVariant(2);
    try {
        $this->service->reserve(newCheckoutSession(), [$variant->id => 5]);
    } catch (InsufficientStockException $e) {
        expect($e->shortages[$variant->id])->toBe(['requested' => 5, 'available' => 2]);
    }
});

it('converts a reservation: on-hand and reserved both drop, available is unchanged', function () {
    $variant = sellableVariant(5);
    $session = newCheckoutSession();
    $this->service->reserve($session, [$variant->id => 2]);
    $orderId = insertOrderFor($session);

    $this->service->convertSession($session, $orderId);

    expect(stockOf($variant->id))->toBe(['on_hand' => 3, 'reserved' => 0, 'available' => 3]);
    $reservation = InventoryReservation::where('checkout_session_id', $session)->first();
    expect($reservation->status)->toBe(ReservationStatus::Converted)->and($reservation->order_id)->toBe($orderId);
    expect(InventoryMovement::where('type', MovementType::ReservationConverted->value)->count())->toBe(1);
});

it('never converts the same reservation twice', function () {
    $variant = sellableVariant(5);
    $session = newCheckoutSession();
    $this->service->reserve($session, [$variant->id => 2]);
    $orderId = insertOrderFor($session);
    $this->service->convertSession($session, $orderId);

    expect(fn () => $this->service->convertSession($session, $orderId))->toThrow(ReservationNotActiveException::class);
    expect(stockOf($variant->id)['on_hand'])->toBe(3);
});

it('does not honour an expired hold that the sweeper has not processed yet', function () {
    $variant = sellableVariant(5);
    $session = newCheckoutSession();
    $this->service->reserve($session, [$variant->id => 1]);
    $orderId = insertOrderFor($session);
    makeReservationsOverdue($session);

    expect(fn () => $this->service->convertSession($session, $orderId))->toThrow(ReservationExpiredException::class);
    expect(stockOf($variant->id)['on_hand'])->toBe(5);
});

it('releases stock when checkout is cancelled, and releasing twice is harmless', function () {
    $variant = sellableVariant(5);
    $session = newCheckoutSession();
    $this->service->reserve($session, [$variant->id => 3]);

    expect($this->service->releaseSession($session))->toBe(1)
        ->and($this->service->releaseSession($session))->toBe(0);

    expect(stockOf($variant->id))->toBe(['on_hand' => 5, 'reserved' => 0, 'available' => 5]);
    expect(InventoryReservation::where('checkout_session_id', $session)->first()->status)->toBe(ReservationStatus::Released);
    expect(InventoryMovement::where('type', MovementType::ReservationReleased->value)->count())->toBe(1);
});

it('expires only holds that are really overdue', function () {
    $variant = sellableVariant(5);
    $fresh = newCheckoutSession();
    $this->service->reserve($fresh, [$variant->id => 1]);

    expect($this->service->expireSession($fresh))->toBe(0);   // still within its 15 minutes

    makeReservationsOverdue($fresh);
    expect($this->service->expireSession($fresh))->toBe(1)
        ->and($this->service->expireSession($fresh))->toBe(0);
    expect(InventoryReservation::where('checkout_session_id', $fresh)->first()->status)->toBe(ReservationStatus::Expired);
    expect(stockOf($variant->id)['reserved'])->toBe(0);
});

it('rejects invalid input before touching the database', function () {
    expect(fn () => $this->service->reserve(newCheckoutSession(), []))->toThrow(InvalidArgumentException::class);
    expect(fn () => $this->service->reserve(newCheckoutSession(), [1 => 0]))->toThrow(InvalidArgumentException::class);
});
