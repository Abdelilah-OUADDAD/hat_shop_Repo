<?php

use App\Modules\Checkout\Enums\CheckoutSessionStatus;
use App\Modules\Checkout\Jobs\DispatchExpiredCheckoutSessionsJob;
use App\Modules\Checkout\Jobs\ExpireCheckoutSessionJob;
use App\Modules\Checkout\Models\CheckoutSession;
use App\Modules\Inventory\Services\StockReservationService;
use Illuminate\Support\Facades\Queue;

it('queues one job per overdue checkout session and ignores live ones', function () {
    Queue::fake();
    $variant = sellableVariant(10);
    [$overdue, $live] = [newCheckoutSession(), newCheckoutSession()];
    $reservations = app(StockReservationService::class);
    $reservations->reserve($overdue, [$variant->id => 1]);
    $reservations->reserve($live, [$variant->id => 1]);
    makeReservationsOverdue($overdue);

    (new DispatchExpiredCheckoutSessionsJob)->handle();

    Queue::assertPushed(ExpireCheckoutSessionJob::class, 1);
    Queue::assertPushed(ExpireCheckoutSessionJob::class, fn ($job) => $job->checkoutSessionId === $overdue);
});

it('releases the stock and marks the session expired, and is safe to run twice', function () {
    $variant = sellableVariant(10);
    $session = newCheckoutSession();
    app(StockReservationService::class)->reserve($session, [$variant->id => 4]);
    makeReservationsOverdue($session);

    app()->call([new ExpireCheckoutSessionJob($session), 'handle']);
    app()->call([new ExpireCheckoutSessionJob($session), 'handle']);

    expect(stockOf($variant->id))->toBe(['on_hand' => 10, 'reserved' => 0, 'available' => 10])
        ->and(CheckoutSession::find($session)->status)->toBe(CheckoutSessionStatus::Expired);
});
