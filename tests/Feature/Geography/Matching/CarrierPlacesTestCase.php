<?php

namespace Tests\Feature\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Models\BusinessSetting;
use App\Models\CarrierPlaceScope;
use App\Models\IntegrationSetting;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Models\ProviderCitySyncRun;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Matching\CarrierLists;
use App\Services\Geography\Matching\CarrierPlacesSwitch;
use App\Services\Geography\Matching\CarrierPlacesWork;
use App\Services\Geography\Matching\CarrierScopes;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\TorodAddressTestCase;

/** The address world of the Torod tests, the migration of the scopes on top, and one carrier whose list a test writes itself. */
abstract class CarrierPlacesTestCase extends TorodAddressTestCase
{
    protected ScriptedCarrier $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        // The migrations of the tables this one widens, which the older worlds leave out.
        foreach (['2026_12_23_100000_add_country_to_provider_credentials_and_cities', '2027_02_22_100100_keep_each_accounts_lists_apart', '2027_02_22_100000_say_which_account_a_shipment_travels_under', '2027_09_02_100000_keep_what_a_carrier_lists', '2027_09_02_100100_take_a_carriers_list_from_a_file'] as $migration) {
            foreach (glob(database_path('migrations/' . substr($migration, 0, 17) . '*.php')) as $file) {
                (require $file)->up();
            }
        }
        \App\Services\Fulfillment\FulfillmentSchema::flush();
        app()->forgetInstance(CarrierPlacesSwitch::class);
        app()->forgetScopedInstances();

        config(['carrier_places.wait_between_tries_ms' => 0]);
        $this->carrier = new ScriptedCarrier();
        $this->app->instance(ScriptedCarrier::class, $this->carrier);
        $this->app->tag([ScriptedCarrier::class], CarrierLists::TAG);
        $this->switchThePlaces(on: true);
    }

    protected function switchThePlaces(bool $on): void
    {
        BusinessSetting::query()->updateOrInsert(['type' => CarrierPlacesSwitch::SETTING], ['value' => $on ? '1' : '0']);
        clearWebConfigCacheKeys();
        \Illuminate\Support\Facades\Cache::flush();
    }

    protected function account(string $carrier = 'example', string $country = '', array $settings = ['merchant_id' => 'M-1']): int
    {
        return (int) IntegrationSetting::query()->updateOrCreate(['provider' => $carrier, 'country' => $country], ['name' => $carrier, 'enabled' => true, 'base_url' => 'https://carrier.example.test', 'settings' => $settings])->id;
    }

    protected function scope(?int $accountId = null, string $carrier = 'example', string $country = 'SA', string $environment = 'live', ?string $service = null): CarrierPlaceScope
    {
        return app(CarrierScopes::class)->open(new CarrierScope(carrier: $carrier, accountId: $accountId ?? $this->account($carrier), environment: $environment, country: $country, service: $service));
    }

    protected function read(CarrierPlaceScope $scope): ?ProviderCitySyncRun
    {
        return app(CarrierPlacesWork::class)->goOn($scope->refresh())?->refresh();
    }

    /** Our three regions and the ones the carrier lists for them, with one city each that nothing stands against. */
    protected function aListWithRegions(array $cities): void
    {
        $this->carrier->places = [
            'region' => [ScriptedCarrier::region('1', 'منطقة الرياض', 'Riyadh'), ScriptedCarrier::region('2', 'منطقة مكة المكرمة', 'Makkah'), ScriptedCarrier::region('3', 'المنطقة الشرقية', 'Eastern Province')],
            'city' => $cities,
        ];
    }

    protected function linkOf(CarrierPlaceScope $scope, string $handle): ?ProviderCityMapping
    {
        return ProviderCityMapping::query()->where('provider', $scope->listKey())->where('address_city_id', $this->ids[$handle])->where('status', MappingStatus::Approved->value)->first();
    }

    protected function row(CarrierPlaceScope $scope, string $ref, string $level = 'city'): ?ProviderCity
    {
        return ProviderCity::query()->where('provider', $scope->listKey())->where('level', $level)->where('external_ref', $ref)->first();
    }

    protected function anAddressIn(string $handle): void
    {
        DB::table('shipping_addresses')->insert(['customer_id' => '7', 'contact_person_name' => 'Example Person', 'city' => 'x', 'city_id' => $this->ids[$handle], 'created_at' => now(), 'updated_at' => now()]);
    }
}
