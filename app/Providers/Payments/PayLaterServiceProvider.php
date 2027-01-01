<?php

namespace App\Providers\Payments;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentAttempt;
use App\Services\Payments\Bnpl\ChosenByTheEngine;
use App\Services\Payments\Bnpl\Connectors\AbilitiesOfPayingLater;
use App\Services\Payments\Bnpl\Connectors\DeemaConnector;
use App\Services\Payments\Bnpl\Connectors\MadfuConnector;
use App\Services\Payments\Bnpl\Connectors\PromisesOfTheEngine;
use App\Services\Payments\Bnpl\Connectors\TabbyConnector;
use App\Services\Payments\Bnpl\Connectors\TamaraConnector;
use App\Services\Payments\Bnpl\Connectors\TalyConnector;
use App\Services\Payments\Bnpl\Plans\DeemaPlans;
use App\Services\Payments\Bnpl\Plans\PaymobBankWidget;
use App\Services\Payments\Bnpl\Plans\TabbyPlans;
use App\Services\Payments\Bnpl\Plans\TalyPlans;
use App\Services\Payments\Bnpl\Plans\TamaraPlans;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

/** Payments: paying later. The connectors of the providers, what each is proved to do, and what may be shown under a price. */
class PayLaterServiceProvider extends ServiceProvider
{
    /** What may be shown under a price, by provider ({@see \App\Services\Payments\Bnpl\Plans\GivesPlans}). */
    private const PLANS = [TabbyPlans::class, TamaraPlans::class, DeemaPlans::class, TalyPlans::class];

    private const CONNECTORS = [TabbyConnector::class, TamaraConnector::class, DeemaConnector::class, MadfuConnector::class, TalyConnector::class];

    public function register(): void
    {
        $this->app->tag(self::CONNECTORS, 'payments.connectors');
        $this->app->tag(AbilitiesOfPayingLater::class, 'payments.abilities');
        $this->app->scoped(ChosenByTheEngine::class);
        $this->app->tag(self::PLANS, 'payments.plans');
        $this->app->tag(PaymobBankWidget::class, 'payments.way_plans');
    }

    /** The two ledgers hear each other once what was written is there for good. Whatever goes wrong is reported, and heard again with the next news. */
    public function boot(): void
    {
        PaymentAttempt::updated(static fn (PaymentAttempt $attempt) => DB::afterCommit(
            static fn () => rescue(static fn () => app(PromisesOfTheEngine::class)->heardOf(attempt: $attempt)),
        ));
        BnplPaymentAttempt::updated(static fn (BnplPaymentAttempt $promise) => $promise->wasChanged('status') && $promise->statusEnum() === AttemptStatus::Captured
            ? DB::afterCommit(static fn () => rescue(static fn () => app(PromisesOfTheEngine::class)->wasTakenWhole(promise: $promise)))
            : null);
    }
}
