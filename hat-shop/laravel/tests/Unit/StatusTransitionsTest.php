<?php

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Shipping\Enums\ShipmentStatus;

it('allows the normal order lifecycle', function () {
    expect(OrderStatus::Pending->canTransitionTo(OrderStatus::Confirmed))->toBeTrue()
        ->and(OrderStatus::Confirmed->canTransitionTo(OrderStatus::Processing))->toBeTrue()
        ->and(OrderStatus::Processing->canTransitionTo(OrderStatus::Shipped))->toBeTrue()
        ->and(OrderStatus::Shipped->canTransitionTo(OrderStatus::Delivered))->toBeTrue();
});

it('forbids skipping steps or going backwards', function (OrderStatus $from, OrderStatus $to) {
    expect($from->canTransitionTo($to))->toBeFalse();
})->with([
    [OrderStatus::Pending, OrderStatus::Shipped],
    [OrderStatus::Pending, OrderStatus::Delivered],
    [OrderStatus::Delivered, OrderStatus::Pending],
    [OrderStatus::Shipped, OrderStatus::Cancelled],      // once shipped it can only be delivered or returned
    [OrderStatus::Cancelled, OrderStatus::Confirmed],
    [OrderStatus::Returned, OrderStatus::Delivered],
]);

it('only restocks automatically when cancelled before shipment', function () {
    expect(OrderStatus::Processing->isCancellableWithAutoRestock())->toBeTrue()
        ->and(OrderStatus::Shipped->isCancellableWithAutoRestock())->toBeFalse();
});

it('treats a collected COD payment as final', function () {
    expect(PaymentStatus::Collected->allowedTransitions())->toBe([])
        ->and(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Collected))->toBeTrue()
        ->and(PaymentStatus::Failed->canTransitionTo(PaymentStatus::Pending))->toBeTrue();
});

it('has no shipment transition out of a terminal state', function (ShipmentStatus $terminal) {
    expect($terminal->allowedTransitions())->toBe([]);
})->with([ShipmentStatus::Delivered, ShipmentStatus::Returned, ShipmentStatus::Cancelled]);
