<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Enums\Fulfillment\OperationMode;
use App\Models\CarrierDesk;
use App\Models\EntrustedGood;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\FrozenDecision;
use App\Services\Fulfillment\OwnGoods\ParcelPlan;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Providers\Bosta\BostaConnector;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedSchema;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedStockBook;
use App\Services\Fulfillment\Providers\Flextock\FlextockConnector;
use App\Services\Fulfillment\Providers\Flextock\FlextockPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\BostaSimulator;
use Tests\Support\Fulfillment\FlextockSimulator;
use Tests\Support\Fulfillment\OpensCarrierAccounts;

/** A shop whose Egyptian market keeps its money in Egyptian pounds, and the two companies played by their simulators. No account, until a test opens one. */
abstract class EntrustedTestCase extends FulfillmentTestCase
{
    use OpensCarrierAccounts;

    protected BostaSimulator $bosta;

    protected FlextockSimulator $flextock;

    protected function setUp(): void
    {
        parent::setUp();

        EntrustedSchema::flush();
        DirectSchema::flush();
        OtoSchema::flush();
        foreach (['2026_12_14_100000', '2027_02_22_100000', '2027_02_22_100100', '2027_09_05', '2027_09_12', '2027_09_14'] as $day) {
            foreach (glob(database_path("migrations/{$day}_*.php")) as $file) {
                (require $file)->up();
            }
        }
        $this->carrierAccountTables();
        FulfillmentSchema::flush();
        $this->ordersCanRecordTheirMarket();
        config([
            'fulfillment.currency' => 'EGP',
            'gcc.storefronts.phone.EG' => ['country_code' => '20', 'national_length' => 10, 'trunk_zero' => true, 'pattern' => '/^1[0125]\d{8}$/'],
        ]);
        DB::table('currencies')->update(['name' => 'Egyptian Pound', 'code' => 'EGP', 'symbol' => 'EGP']);
        RateLimiter::clear('entrusted:flextock_order_status');
        $this->bosta = BostaSimulator::start();
        $this->flextock = FlextockSimulator::start();
    }

    /** @param list<CarrierOperation>|null $open everything where it is not said */
    protected function bostaShipping(string $key = 'sim-shipping-key', ?array $open = null, array $settings = [], array $secrets = []): OpenedAccount
    {
        $this->bosta->account(BostaSimulator::SHIPPING, $key);

        return $this->opened(BostaConnector::CODE, EntrustedService::Shipping, ['shipping_key' => $key] + $secrets, $open, $settings);
    }

    /** @param list<CarrierOperation>|null $open @param array<string, int> $stock free units by SKU */
    protected function bostaWarehouse(string $key = 'sim-warehouse-key', ?array $open = null, array $settings = [], array $stock = ['SKU1' => 10], array $secrets = []): OpenedAccount
    {
        $this->bosta->account(BostaSimulator::FULFILMENT, $key);
        foreach ($stock as $sku => $free) {
            $this->bosta->product($key, $sku, ['availableQuantity' => $free, 'quantityOnHand' => $free + 1, 'quantityReserved' => 1]);
        }

        return $this->opened(BostaConnector::CODE, EntrustedService::Fulfilment, ['fulfilment_key' => $key] + $secrets, $open, $settings);
    }

    /** @param list<CarrierOperation>|null $open @param array<string, int> $stock */
    protected function flextock(string $user = 'sim-user', ?array $open = null, array $settings = [], array $stock = ['SKU1' => 10], array $secrets = []): OpenedAccount
    {
        $this->flextock->account($user);
        foreach ($stock as $sku => $free) {
            $this->flextock->product($user, $sku, $free, damaged: 2);
        }

        return $this->opened(FlextockConnector::CODE, EntrustedService::Fulfilment, ['username' => $user, 'password' => 'sim-pass', 'key' => 'sim-key'] + $secrets, $open, $settings + ['delivery_by' => 'company']);
    }

    protected function configOf(OpenedAccount $account): ProviderConfig
    {
        return app(EntrustedCompanies::class)->account($account->id, $account->service);
    }

    /** Places read, products agreed to and stock read: what a parcel of this account needs before it is made. */
    protected function prepared(OpenedAccount $account): OpenedAccount
    {
        $config = $this->configOf($account);
        $account->provider === FlextockConnector::CODE
            ? app(FlextockPlaces::class)->import($config, "country,city,area,city_ar,area_ar\nEgypt,Cairo,Heliopolis,القاهرة,مصر الجديدة\nEgypt,Cairo,El Salam,القاهرة,السلام\nEgypt,Ismailia,El Salam,الإسماعيلية,السلام\n")
            : app(EntrustedCompanies::class)->places($config)->read($config);
        if ($account->service === EntrustedService::Fulfilment) {
            foreach ([1, 2] as $productId) {
                EntrustedGood::create(['carrier_account_id' => $account->id, 'product_id' => $productId, 'variant_key' => '', 'company_sku' => 'SKU' . $productId, 'state' => EntrustedGood::AGREED]);
            }
            app(EntrustedStockBook::class)->read($account->id);
        }

        return $account;
    }

    /** @param array<int, array{0: int, 1: float}> $lines quantity and total by product */
    protected function orderOf(array $lines, int $orderId = 100, array $overrides = [], array $address = []): Order
    {
        $order = $this->makeOrder($orderId, $overrides + [
            'order_amount' => array_sum(array_column($lines, 1)), 'storefront_country' => 'EG',
            'shipping_address_data' => json_encode($address + [
                'contact_person_name' => 'Mona Hassan Ali', 'phone' => '+201012345678', 'address' => '24 Mohamed Abd El Hady St.', 'city' => 'Heliopolis', 'country' => 'EG',
                'region_name_en' => 'Cairo', 'region_name_ar' => 'القاهرة',
            ], JSON_UNESCAPED_UNICODE),
        ]);
        foreach ($lines as $productId => [$quantity, $total]) {
            DB::table('products')->where('id', $productId)->exists() || $this->makeProduct($productId);
            $lineId = $this->addLine($orderId, $productId, $quantity, $total);
            DB::table('order_details')->where('id', $lineId)->update(['product_details' => json_encode(['id' => $productId, 'name' => "Product {$productId}", 'code' => "SKU{$productId}", 'weight_grams' => 500])]);
        }

        return $order;
    }

    protected function cashOrder(float $owed, array $lines = [1 => [2, 200.0]], int $orderId = 100): Order
    {
        return $this->orderOf($lines, $orderId, ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_amount' => $owed]);
    }

    /** @param array<int, int> $units by product */
    protected function requestOf(Order $order, OpenedAccount $account, array $units = [], mixed ...$more): ParcelPlan
    {
        $lineOf = DB::table('order_details')->where('order_id', $order->id)->pluck('id', 'product_id');
        $ofTheBox = array_intersect_key($more, array_flip(['weightKg', 'lengthCm', 'widthCm', 'heightCm']));
        $isShipping = $account->service === EntrustedService::Shipping;

        return new ParcelPlan(
            order: $order, account: app(EntrustedCompanies::class)->whole($account->id), leavesFrom: $isShipping ? 'loc-1' : '',
            decision: new FrozenDecision(role: ($isShipping ? CarrierRole::DeliveryInside : CarrierRole::Packing)->value, service: $account->service->value, ruleReference: 'rule:1:v1'),
            units: array_combine(array_map(static fn (int $productId): int => $lineOf[$productId], array_keys($units)), $units),
            box: new BoxOfAParcel(...$ofTheBox, wishes: array_diff_key($more, $ofTheBox)),
        );
    }

    /** @param array<int, int> $units by product */
    protected function parcelOf(Order $order, OpenedAccount $account, array $units = [], mixed ...$more): ProviderFulfillment
    {
        return app(ParcelsOfOwnGoods::class)->make($this->requestOf($order, $account, $units, ...$more));
    }

    protected function release(ProviderFulfillment $shipment): ProviderFulfillment
    {
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $shipment->id, manual: true);

        return $shipment->refresh();
    }

    protected function poll(string $code = BostaConnector::CODE): void
    {
        ProviderFulfillment::query()->update(['last_synced_at' => null]);
        app(FulfillmentRecovery::class)->pollCarrier(EntrustedCompanies::identity($code));
    }

    protected function factsOf(ProviderFulfillment $shipment): EntrustedParcel
    {
        return EntrustedParcel::ofShipment($shipment->id);
    }

    protected function accountOf(ProviderFulfillment $shipment): OpenedAccount
    {
        $facts = $this->factsOf($shipment);

        return new OpenedAccount(provider: $shipment->provider, id: $facts->carrier_account_id, service: $facts->service);
    }

    protected function assertRefused(string $key, callable $work): void
    {
        try {
            $work();
        } catch (EntrustedRefusal $refusal) {
            $this->assertSame($key, $refusal->key, $refusal->getMessage());

            return;
        } catch (NotDone $refusal) {
            // The shared book may say which goods it means, after its sentence.
            $this->assertStringStartsWith(translate($key), $refusal->getMessage());

            return;
        }
        $this->fail("nothing refused it; {$key} was expected");
    }

    /** Every step an owner takes: the account, its keys, its road with its cash, and how far each operation goes. @param array<string, string> $secrets @param list<CarrierOperation>|null $open */
    private function opened(string $provider, EntrustedService $service, array $secrets, ?array $open, array $settings): OpenedAccount
    {
        $book = CarrierAccountBook::of($provider);
        $id = $book->open(name: 'Simulated account', branch: 'EG', environment: CarrierEnvironment::Live, facts: ['parcel_currency' => 'EGP', 'cash_currency' => 'EGP', 'settlement_currency' => 'EGP'])->id;
        $book->save(id: $id, enabled: true, settings: $settings + ['cod_verified' => true, 'reads_files' => true], secrets: $secrets);
        $this->serviceOpened($account = new OpenedAccount(provider: $provider, id: $id, service: $service), $open);
        app(CarrierDesks::class)->save($provider, (string) $id, array_fill_keys(CarrierDesk::SWITCHES_OF_RUNNING, true) + ['money_currency' => 'EGP'], by: 1);

        return $account;
    }

    protected function closes(OpenedAccount $account, CarrierOperation $operation): void
    {
        app(WhatAnAccountMayDo::class)->setMode(new AccountOfACompany(provider: $account->provider, id: $account->id), $operation, OperationMode::Closed, $account->service->value);
    }

    /** @param list<CarrierOperation>|null $open */
    protected function serviceOpened(OpenedAccount $account, ?array $open = null): void
    {
        $named = new AccountOfACompany(provider: $account->provider, id: $account->id);
        $this->opensRoad($named, 'EG', 'EG', $account->service->value, cash: true, mode: OperationMode::Closed);
        $describes = app(ProviderRegistry::class)->describe($account->provider);
        foreach ($open ?? CarrierOperation::cases() as $operation) {
            if ($describes->operation($operation, $account->service->value)?->state === HowFarDocumented::Documented) {
                app(WhatAnAccountMayDo::class)->setMode($named, $operation, $operation->isWrite() ? OperationMode::ByItself : OperationMode::ReadOnly, $account->service->value);
            }
        }
    }
}
