<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Models\Order;
use App\Models\OtoAccount;
use App\Models\OtoChoiceRule;
use App\Models\OtoParcel;
use App\Models\OtoPickupPlace;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use App\Services\Fulfillment\Providers\Oto\OtoParcelRequest;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use App\Services\Fulfillment\Providers\Oto\OtoPickupPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\Support\ProviderAccount;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\OtoSimulator;

/** A shop with the tables of OTO, and OTO itself played by the simulator. No account, until a test opens one. */
abstract class OtoTestCase extends FulfillmentTestCase
{
    protected OtoSimulator $oto;

    protected function setUp(): void
    {
        parent::setUp();

        OtoSchema::flush();
        foreach ([...glob(database_path('migrations/2027_02_22_100000_*.php')), ...glob(database_path('migrations/2027_09_04_*.php'))] as $file) {
            (require $file)->up();
        }
        FulfillmentSchema::flush();
        $this->oto = OtoSimulator::start();
    }

    /** @param list<OtoSwitch> $open @param array<string, mixed> $facts what the simulated account holds */
    protected function otoAccount(
        string $refreshToken = 'sim-refresh-one',
        array $open = [],
        string $plan = 'EnterprisePackage',
        string $country = 'SA',
        OtoEnvironment $environment = OtoEnvironment::Test,
        array $facts = [],
    ): OtoAccount {
        $this->oto->account(refreshToken: $refreshToken, plan: $plan, base: $environment->baseUrl(), facts: $facts);
        $account = $this->accounts()->open(name: 'Simulated account', environment: $environment, country: $country);

        return $this->accounts()->save(
            id: $account->id,
            enabled: true,
            settings: ['switches' => array_fill_keys(array_map(static fn (OtoSwitch $switch): string => $switch->value, $open), true)],
            secrets: [OtoAccounts::REFRESH_TOKEN => $refreshToken],
        );
    }

    protected function accounts(): OtoAccounts
    {
        return app(OtoAccounts::class);
    }

    protected function handle(OtoAccount $account): ProviderAccount
    {
        return $this->accounts()->configOf($account->refresh())->account();
    }

    /** An account that may send, with one warehouse in Riyadh, the cities of the country read, and two carriers the owner allows. */
    protected function accountThatSends(string $refreshToken = 'sim-refresh-one', array $settings = [], array $facts = []): OtoAccount
    {
        $account = $this->otoAccount(refreshToken: $refreshToken, open: OtoSwitch::cases(), facts: $facts + [
            'pickup_locations' => [['code' => 'RUH-1', 'name' => 'Main warehouse', 'city' => 'Riyadh', 'country' => 'SA', 'type' => 'warehouse']],
        ]);
        $account = $this->accounts()->save(id: $account->id, settings: $settings + ['dry_run' => false, 'cod_verified' => true]);
        $config = $this->accounts()->configOf($account);
        app(OtoPlaces::class)->read($config, 'SA');
        app(OtoPickupPlaces::class)->read($config);
        OtoPickupPlace::where('oto_account_id', $account->id)->update(['is_used' => true]);
        OtoChoiceRule::create(['oto_account_id' => $account->id, 'title' => 'Everywhere', 'rank_by' => OtoChoiceRule::CHEAPEST, 'carriers' => ['smsa', 'delivernow']]);

        return $account;
    }

    /** @param array<int, array{0: int, 1: float}> $lines quantity and total by product */
    protected function orderOf(array $lines, int $orderId = 100, array $overrides = []): Order
    {
        $order = $this->makeOrder($orderId, $overrides + [
            'order_amount' => array_sum(array_column($lines, 1)),
            'shipping_address_data' => json_encode(['contact_person_name' => 'Sara Alharbi', 'phone' => '0551234567', 'address' => 'King Fahd Rd 12', 'city' => 'Riyadh', 'country' => 'SA']),
        ]);
        foreach ($lines as $productId => [$quantity, $total]) {
            DB::table('products')->where('id', $productId)->exists() || $this->makeProduct($productId);
            $lineId = $this->addLine($orderId, $productId, $quantity, $total);
            DB::table('order_details')->where('id', $lineId)->update(['product_details' => json_encode(
                ['id' => $productId, 'name' => "Product {$productId}", 'code' => "SKU{$productId}", 'weight_grams' => 500, 'category_ids' => [['id' => '7', 'position' => 1]], 'origin_country' => 'SA'],
            )]);
        }

        return $order;
    }

    /** @param array<int, int> $units by product */
    protected function planOf(Order $order, OtoAccount $account, array $units = [], mixed ...$more): OtoParcelRequest
    {
        $lineOf = DB::table('order_details')->where('order_id', $order->id)->pluck('id', 'product_id');

        return new OtoParcelRequest(...$more + [
            'order' => $order, 'accountId' => $account->id, 'pickupCode' => 'RUH-1', 'units' => array_combine(array_map(static fn (int $productId): int => $lineOf[$productId], array_keys($units)), $units),
        ]);
    }

    /** @param array<int, int> $units by product */
    protected function parcelOf(Order $order, OtoAccount $account, array $units = [], mixed ...$more): ProviderFulfillment
    {
        return app(OtoParcels::class)->make($this->planOf($order, $account, $units, ...$more));
    }

    protected function release(ProviderFulfillment $shipment): ProviderFulfillment
    {
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $shipment->id, manual: true);

        return $shipment->refresh();
    }

    protected function poll(): void
    {
        ProviderFulfillment::query()->update(['last_synced_at' => null]);
        app(FulfillmentRecovery::class)->pollCarrier(OtoAccounts::identity());
    }

    protected function factsOf(ProviderFulfillment $shipment): OtoParcel
    {
        return OtoParcel::where('provider_fulfillment_id', $shipment->id)->firstOrFail();
    }
}
