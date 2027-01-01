<?php

namespace App\Providers\Payments;

use App\Services\Payments\Kashier\KashierConnector;
use Illuminate\Support\ServiceProvider;

/** Payments: the connector of Kashier, for every shop. */
class KashierServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(KashierConnector::class, 'payments.connectors');
    }
}
