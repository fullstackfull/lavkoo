<?php

namespace App\Providers\Payments;

use App\Services\Payments\Fawry\FawryConnector;
use App\Services\Payments\Fawry\HoldOfAnAttempt;
use App\Services\Payments\Fawry\KnowsTheHold;
use Illuminate\Support\ServiceProvider;

/** Payments: FawryPay in Egypt. */
class FawryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(KnowsTheHold::class, HoldOfAnAttempt::class);
        $this->app->tag(FawryConnector::class, 'payments.connectors');
    }
}
