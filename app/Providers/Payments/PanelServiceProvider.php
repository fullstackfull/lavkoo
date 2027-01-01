<?php

namespace App\Providers\Payments;

use App\Contracts\Repositories\PaymentAccountCheckRepositoryInterface;
use App\Contracts\Repositories\PaymentAccountSwitchesRepositoryInterface;
use App\Contracts\Repositories\PaymentSettingsDraftRepositoryInterface;
use App\Repositories\PaymentAccountCheckRepository;
use App\Repositories\PaymentAccountSwitchesRepository;
use App\Repositories\PaymentSettingsDraftRepository;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Engine\AccountsOfTheEngine;
use App\Services\Payments\Panel\Engine\SettingsOfTheEngine;
use App\Services\Payments\Panel\NewsOfTheGateways;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: the settings pages, the preview, the history and the permissions. */
class PanelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentSettingsDraftRepositoryInterface::class, PaymentSettingsDraftRepository::class);
        $this->app->bind(PaymentAccountCheckRepositoryInterface::class, PaymentAccountCheckRepository::class);
        $this->app->bind(PaymentAccountSwitchesRepositoryInterface::class, PaymentAccountSwitchesRepository::class);
        $this->app->bind(PaymentSettings::class, SettingsOfTheEngine::class);
        $this->app->bind(MerchantAccounts::class, AccountsOfTheEngine::class);
        $this->app->bind(NewsOfTheGateways::class, static fn (Application $app): NewsOfTheGateways => new NewsOfTheGateways(tellers: $app->tagged(NewsOfTheGateways::TAG)));
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/panel.php'));
    }
}
