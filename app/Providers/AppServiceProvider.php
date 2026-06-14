<?php

namespace App\Providers;

use App\Contracts\PaymentProviderInterface;
use App\Services\PaymentProvider\MockPaymentProvider;
use App\Services\PaymentProvider\PaymobProvider;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        /*
         * Bind the payment provider contract to the mock implementation.
         *
         * To swap in a real provider (e.g. Stripe, Fawry):
         *   1. Create app/Services/PaymentProvider/StripePaymentProvider.php
         *      implementing PaymentProviderInterface.
         *   2. Change the binding below (or use an env-driven factory).
         */
        
        $this->app->bind(PaymentProviderInterface::class, function () {
    return config('revenue.payment_provider') === 'paymob'
        ? new PaymobProvider()
        : new MockPaymentProvider();
});
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}