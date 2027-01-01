<?php

namespace Tests\Feature\Fulfillment\Aramex;

use App\Enums\Geography\PlaceService;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexPlanner;
use App\Services\Fulfillment\Providers\Aramex\AramexSwitch;
use App\Services\Fulfillment\Providers\Direct\DirectParcelRequest;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\AramexSimulator;

/** A shop with the tables of the direct carriers, and Aramex itself played by the simulator. No account, until a test opens one. */
abstract class AramexTestCase extends FulfillmentTestCase
{
    protected AramexSimulator $aramex;

    protected function setUp(): void
    {
        parent::setUp();
        OtoSchema::flush();
        DirectSchema::flush();
        foreach ([...glob(database_path('migrations/2026_12_23_100000_*.php')), ...glob(database_path('migrations/2027_02_22_100000_*.php')), ...glob(database_path('migrations/2027_09_04_*.php')), ...glob(database_path('migrations/2027_09_13_*.php'))] as $file) {
            (require $file)->up();
        }
        FulfillmentSchema::flush();
        $this->aramex = AramexSimulator::start();
        config(['gcc.storefronts.phone.EG' => ['country_code' => '20', 'national_length' => 10, 'trunk_zero' => true, 'pattern' => '/^1[0125]\d{8}$/'], 'fulfillment.currency' => 'EGP']);
        DB::table('currencies')->update(['name' => 'Egyptian Pound', 'code' => 'EGP', 'symbol' => 'EGP']);
        $this->linkPlaces([1 => ['City' => 'Cairo', 'StateOrProvinceCode' => 'C'], 2 => ['City' => 'El Salam', 'StateOrProvinceCode' => 'GZ']]);
    }

    /** What the links a person made say, in place of the whole engine that keeps them. @param array<int, array<string, string>> $fields by our number of the place */
    protected function linkPlaces(array $fields): void
    {
        $this->app->instance(ResolvesPlacesForCarriers::class, new class($fields) implements ResolvesPlacesForCarriers {
            /** @param array<int, array<string, string>> $fields */
            public function __construct(private array $fields)
            {
            }

            public function resolve(CarrierScope $scope, int $placeId): CarrierPlace
            {
                return isset($this->fields[$placeId]) ? new CarrierPlace(service: PlaceService::Unknown, fields: $this->fields[$placeId]) : new CarrierPlace(service: PlaceService::NeedsLink);
            }
        });
    }

    /** @param list<AramexSwitch> $open @param array<string, mixed> $settings */
    protected function accountOf(string $country = 'EG', array $open = [], array $settings = [], string $number = '20001', array $facts = []): AramexAccount
    {
        $this->aramex->account($number, $facts);
        app(ProviderConnectionManager::class)->save(
            provider: AramexAccount::identity(),
            enabled: true,
            baseUrl: AramexSimulator::TEST,
            settings: $settings + [
                'switches' => array_fill_keys(array_map(static fn (AramexSwitch $switch): string => $switch->value, $open), true),
            ] + AramexSimulator::settings($country, $number),
            secrets: AramexSimulator::SECRETS,
            country: $country,
        );

        return AramexAccount::ofCountry($country);
    }

    protected function accountThatSends(array $settings = [], array $facts = []): AramexAccount
    {
        return $this->accountOf(open: array_values(array_filter(AramexSwitch::cases(), static fn (AramexSwitch $switch): bool => $switch !== AramexSwitch::International)), settings: $settings, facts: $facts);
    }

    /** @param array<int, array{0: int, 1: float}> $lines quantity and total by product */
    protected function orderOf(array $lines, int $orderId = 100, array $overrides = [], int $placeId = 1): Order
    {
        $order = $this->makeOrder($orderId, $overrides + [
            'order_amount' => array_sum(array_column($lines, 1)), 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid',
            'shipping_address_data' => json_encode(['contact_person_name' => 'Mona Adel', 'phone' => '01012345678', 'address' => 'Tahrir St 9', 'city' => 'Cairo', 'country' => 'EG', 'place_id' => $placeId]),
        ]);
        foreach ($lines as $productId => [$quantity, $total]) {
            DB::table('products')->where('id', $productId)->exists() || $this->makeProduct($productId);
            $lineId = $this->addLine($orderId, $productId, $quantity, $total);
            DB::table('order_details')->where('id', $lineId)->update(['product_details' => json_encode(['id' => $productId, 'name' => "Product {$productId}", 'code' => "SKU{$productId}", 'weight_grams' => 500])]);
        }

        return $order;
    }

    /** @param array<int, int> $units by product */
    protected function requestOf(Order $order, array $units = [], mixed ...$more): DirectParcelRequest
    {
        $lineOf = DB::table('order_details')->where('order_id', $order->id)->pluck('id', 'product_id');

        return new DirectParcelRequest(...$more + [
            'order' => $order, 'accountCountry' => 'EG', 'placeCode' => 'MAIN', 'units' => array_combine(array_map(static fn (int $productId): int => $lineOf[$productId], array_keys($units)), $units),
        ]);
    }

    /** @param array<int, int> $units by product */
    protected function parcelOf(Order $order, array $units = [], mixed ...$more): DirectParcel
    {
        return app(DirectParcels::class)->make($this->requestOf($order, $units, ...$more), app(AramexPlanner::class));
    }

    protected function release(DirectParcel $parcel): ProviderFulfillment
    {
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $parcel->provider_fulfillment_id, manual: true);
        $parcel->refresh();

        return ProviderFulfillment::findOrFail($parcel->provider_fulfillment_id);
    }

    protected function poll(): void
    {
        ProviderFulfillment::query()->update(['last_synced_at' => null]);
        app(FulfillmentRecovery::class)->pollCarrier(AramexAccount::identity());
    }

    protected function handle(AramexAccount $account): ProviderAccount
    {
        return $account->config->account();
    }
}
