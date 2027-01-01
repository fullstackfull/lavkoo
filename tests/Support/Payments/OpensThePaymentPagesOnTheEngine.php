<?php

namespace Tests\Support\Payments;

use App\Models\LegalEntity;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The shop of {@see OpensThePaymentPages} with nothing standing in for the engine: its tables, its accounts and its versions. */
trait OpensThePaymentPagesOnTheEngine
{
    use OpensThePaymentPages;
    use BuildsPaymentEngineWorld;

    /** @param list<PaymentConnector|GatewayDescription> $known */
    protected function openTheShopOnTheEngine(array $known): void
    {
        $this->openTheShop();
        $companies = LegalEntity::query()->get(['country', 'legal_name', 'trade_name', 'status'])->toArray();
        $this->installTheCompanyAndAccountTables();
        array_map(LegalEntity::query()->create(...), $companies);
        $this->installTheTablesOfTheEngine();
        $this->installWhatTheGatewaysRanOn();
        config(['gcc.storefronts.payment_accounts.enabled' => true, 'gcc.storefronts.payment_accounts.gateways' => ['paymob_accept'], 'gcc.storefronts.currency.enabled' => true]);
        $this->forgetWhatWasRemembered();
        foreach ([MerchantAccounts::class, PaymentSettings::class] as $port) {
            $this->app->forgetInstance($port);
        }
        $this->connectors(...$known);
    }

    /** The settings every shop shared before there were accounts. */
    private function installWhatTheGatewaysRanOn(): void
    {
        Schema::create('addon_settings', static function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }

    protected function companyOf(string $market): LegalEntity
    {
        return LegalEntity::query()->where('country', $market)->firstOrFail();
    }
}
