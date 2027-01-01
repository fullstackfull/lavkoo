<?php

namespace App\Providers\Payments;

use App\Events\OrderChangedStatus;
use App\Http\Controllers\Payment_Methods\PaymentAttemptController;
use App\Models\Order;
use App\Services\Payments\Engine\Abilities\GatewayAbilities;
use App\Services\Payments\Engine\Accounts\AccountsOnRecord;
use App\Services\Payments\Engine\Attempts\AttemptRegister;
use App\Services\Payments\Engine\Attempts\HearsThatAnOrderWasCancelled;
use App\Services\Payments\Engine\Attempts\RefundsOfAnAttempt;
use App\Services\Payments\Engine\ConnectorRegistry;
use App\Services\Payments\Engine\Contracts\FindsAttempts;
use App\Services\Payments\Engine\Contracts\GivesBack;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Contracts\TriesSettings;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Routing\PaymentRouter;
use App\Services\Payments\Engine\Routing\TheShopsOwnWays;
use App\Services\Payments\Engine\StartsAPayment;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: accounts, assignments, who sells, the choice, attempts, versions of the settings, moving over from the old ones. */
class EngineServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentConnectors::class, static fn (Application $app): ConnectorRegistry => new ConnectorRegistry(
            tagged: $app->tagged('payments.connectors'),
            described: $app->tagged('payments.gateways'),
        ));
        $this->app->singleton(GatewayAbilities::class, static fn (Application $app): GatewayAbilities => new GatewayAbilities(
            shipped: $app->tagged('payments.abilities'),
            connectors: $app->make(PaymentConnectors::class),
            tables: $app->make(EngineTables::class),
        ));
        $this->app->tag([TheShopsOwnWays::class], 'payments.gateways');
        $this->app->singleton(PaymentRouter::class);
        $this->app->alias(PaymentRouter::class, RoutesPayments::class);
        $this->app->alias(PaymentRouter::class, TriesSettings::class);
        $this->app->alias(PaymentRouter::class, ListsWaysToPay::class);
        $this->app->singleton(AttemptRegister::class);
        $this->app->alias(AttemptRegister::class, PaymentAttempts::class);
        $this->app->alias(AttemptRegister::class, FindsAttempts::class);
        $this->app->bind(GivesBack::class, RefundsOfAnAttempt::class);
        $this->app->bind(OpensAccounts::class, AccountsOnRecord::class);
    }

    public function boot(): void
    {
        Event::listen(OrderChangedStatus::class, [HearsThatAnOrderWasCancelled::class, 'orderChangedStatus']);
        Order::updated(fn (Order $order) => $this->app->make(HearsThatAnOrderWasCancelled::class)->updated(order: $order));
        Route::middleware('web')->group(base_path('routes/admin/payments/engine.php'));
        Route::middleware(['web', 'throttle:public-payment-endpoints'])->prefix('pay/attempt')->whereUuid('attempt')->group(static function (): void {
            Route::get('{attempt}', [PaymentAttemptController::class, 'start'])->name(StartsAPayment::START);
            Route::match(['get', 'post'], '{attempt}/back', [PaymentAttemptController::class, 'return'])->name(StartsAPayment::RETURN);
        });
    }
}
