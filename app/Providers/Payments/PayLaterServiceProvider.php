<?php

namespace App\Providers\Payments;

use App\Services\Payments\Bnpl\Plans\DeemaPlans;
use App\Services\Payments\Bnpl\Plans\TabbyPlans;
use App\Services\Payments\Bnpl\Plans\TalyPlans;
use App\Services\Payments\Bnpl\Plans\TamaraPlans;
use Illuminate\Support\ServiceProvider;

/** Payments: paying later. The connectors of the providers, what each is proved to do, and what may be shown under a price. */
class PayLaterServiceProvider extends ServiceProvider
{
    /** What may be shown under a price, by provider ({@see \App\Services\Payments\Bnpl\Plans\GivesPlans}). */
    private const PLANS = [TabbyPlans::class, TamaraPlans::class, DeemaPlans::class, TalyPlans::class];

    public function register(): void
    {
        $this->app->tag(self::PLANS, 'payments.plans');
    }
}
