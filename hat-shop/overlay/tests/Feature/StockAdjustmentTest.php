<?php

use App\Modules\Inventory\DTOs\StockAdjustmentData;
use App\Modules\Inventory\Events\VariantRestocked;
use App\Modules\Inventory\Exceptions\InvalidStockAdjustmentException;
use App\Modules\Inventory\Models\InventoryMovement;
use App\Modules\Inventory\Services\InventoryReconciler;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockReservationService;
use Illuminate\Support\Facades\Event;

beforeEach(fn () => $this->stock = app(StockAdjustmentService::class));

afterEach(fn () => expect(app(InventoryReconciler::class)->findDiscrepancies())->toBeEmpty());

it('records initial stock as a movement', function () {
    $variant = sellableVariant(7);
    $movement = InventoryMovement::where('variant_id', $variant->id)->sole();
    expect($movement->type->value)->toBe('initial_stock')->and($movement->on_hand_after)->toBe(7);
});

it('announces back-in-stock only when a sold-out variant gets stock again', function () {
    Event::fake([VariantRestocked::class]);
    $variant = sellableVariant(0);

    $this->stock->restock($variant->id, 5);
    Event::assertDispatchedTimes(VariantRestocked::class, 1);

    $this->stock->restock($variant->id, 5);       // already in stock: no second announcement
    Event::assertDispatchedTimes(VariantRestocked::class, 1);
});

it('will not lower stock below what customers have reserved', function () {
    $variant = sellableVariant(5);
    app(StockReservationService::class)->reserve(newCheckoutSession(), [$variant->id => 4]);

    expect(fn () => $this->stock->adjust(new StockAdjustmentData($variant->id, -3, 'stocktake')))->toThrow(InvalidStockAdjustmentException::class);
    $this->stock->adjust(new StockAdjustmentData($variant->id, -1, 'damaged item'));
    expect(stockOf($variant->id)['on_hand'])->toBe(4);
});

it('requires a reason for manual adjustments', function () {
    $variant = sellableVariant(5);
    expect(fn () => $this->stock->adjust(new StockAdjustmentData($variant->id, -1, '  ')))->toThrow(InvalidStockAdjustmentException::class);
});
