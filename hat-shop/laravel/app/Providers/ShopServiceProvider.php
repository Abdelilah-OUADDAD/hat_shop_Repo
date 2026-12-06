<?php

namespace App\Providers;

use App\Modules\Checkout\Jobs\DispatchExpiredCheckoutSessionsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class ShopServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Surface N+1 problems immediately in development and tests; never break production pages.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Releases stock held by abandoned checkouts. Needs the `scheduler` process to be running.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new DispatchExpiredCheckoutSessionsJob)->everyMinute()->name('expire-checkout-sessions')->withoutOverlapping();
        });
    }
}
