<?php

namespace Tests\Feature\Fulfillment\Direct;

use App\Models\DirectAccount;
use App\Models\DirectGood;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Providers\Bosta\BostaAccounts;
use App\Services\Fulfillment\Providers\Direct\DirectAccounts;
use App\Services\Fulfillment\Providers\Direct\DirectCompanies;
use App\Services\Fulfillment\Providers\Direct\DirectParcelRequest;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Direct\DirectService;
use App\Services\Fulfillment\Providers\Direct\DirectStockBook;
use App\Services\Fulfillment\Providers\Direct\DirectSwitch;
use App\Services\Fulfillment\Providers\Flextock\FlextockAccounts;
use App\Services\Fulfillment\Providers\Flextock\FlextockPlaces;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\BostaSimulator;
use Tests\Support\Fulfillment\FlextockSimulator;

/** A shop whose Egyptian market keeps its money in Egyptian pounds, and the two companies played by their simulators. No account, until a test opens one. */
abstract class DirectTestCase extends FulfillmentTestCase
{
    protected BostaSimulator $bosta;

    protected FlextockSimulator $flextock;

    protected function setUp(): void
    {
        parent::setUp();

        DirectSchema::flush();
        foreach ([...glob(database_path('migrations/2027_02_22_100000_*.php')), ...glob(database_path('migrations/2027_09_12_*.php'))] as $file) {
            (require $file)->up();
        }
        FulfillmentSchema::flush();
        $this->ordersCanRecordTheirMarket();
        config([
            'fulfillment.currency' => 'EGP',
            'gcc.storefronts.phone.EG' => ['country_code' => '20', 'national_length' => 10, 'trunk_zero' => true, 'pattern' => '/^1[0125]\d{8}$/'],
        ]);
        DB::table('currencies')->update(['name' => 'Egyptian Pound', 'code' => 'EGP', 'symbol' => 'EGP']);
        RateLimiter::clear('direct:flextock_order_status');
        $this->bosta = BostaSimulator::start();
        $this->flextock = FlextockSimulator::start();
    }

    /** @param list<DirectSwitch>|null $open everything where it is not said */
    protected function bostaShipping(string $key = 'sim-shipping-key', ?array $open = null, array $settings = []): DirectAccount
    {
        $this->bosta->account(BostaSimulator::SHIPPING, $key);

        return $this->opened(app(BostaAccounts::class), DirectService::Shipping, [BostaAccounts::API_KEY => $key], $open, $settings);
    }

    /** @param list<DirectSwitch>|null $open @param array<string, int> $stock free units by SKU */
    protected function bostaWarehouse(string $key = 'sim-warehouse-key', ?array $open = null, array $settings = [], array $stock = ['SKU1' => 10]): DirectAccount
    {
        $this->bosta->account(BostaSimulator::FULFILMENT, $key);
        foreach ($stock as $sku => $free) {
            $this->bosta->product($key, $sku, ['availableQuantity' => $free, 'quantityOnHand' => $free + 1, 'quantityReserved' => 1]);
        }

        return $this->opened(app(BostaAccounts::class), DirectService::Fulfilment, [BostaAccounts::API_KEY => $key], $open, $settings);
    }

    /** @param list<DirectSwitch>|null $open @param array<string, int> $stock */
    protected function flextock(string $user = 'sim-user', ?array $open = null, array $settings = [], array $stock = ['SKU1' => 10]): DirectAccount
    {
        $this->flextock->account($user);
        foreach ($stock as $sku => $free) {
            $this->flextock->product($user, $sku, $free, damaged: 2);
        }

        return $this->opened(app(FlextockAccounts::class), DirectService::Fulfilment, ['username' => $user, 'password' => 'sim-pass', 'key' => 'sim-key'], $open, $settings + ['delivery_by' => 'company']);
    }

    protected function configOf(DirectAccount $account): ProviderConfig
    {
        return app(DirectCompanies::class)->account($account->id);
    }

    /** Places read, products agreed to and stock read: what a parcel of this account needs before it is made. */
    protected function prepared(DirectAccount $account): DirectAccount
    {
        $config = $this->configOf($account);
        $account->provider === FlextockAccounts::CODE
            ? app(FlextockPlaces::class)->import($config, "country,city,area,city_ar,area_ar\nEgypt,Cairo,Heliopolis,القاهرة,مصر الجديدة\nEgypt,Cairo,El Salam,القاهرة,السلام\nEgypt,Ismailia,El Salam,الإسماعيلية,السلام\n")
            : app(DirectCompanies::class)->places($config)->read($config);
        if ($account->service === DirectService::Fulfilment) {
            foreach ([1, 2] as $productId) {
                DirectGood::create(['direct_account_id' => $account->id, 'product_id' => $productId, 'variant_key' => '', 'company_sku' => 'SKU' . $productId, 'state' => DirectGood::AGREED]);
            }
            app(DirectStockBook::class)->read($account->id);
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
    protected function requestOf(Order $order, DirectAccount $account, array $units = [], mixed ...$more): DirectParcelRequest
    {
        $lineOf = DB::table('order_details')->where('order_id', $order->id)->pluck('id', 'product_id');

        return new DirectParcelRequest(...$more + [
            'order' => $order, 'accountId' => $account->id, 'leavesFrom' => $account->service === DirectService::Shipping ? 'loc-1' : null,
            'units' => array_combine(array_map(static fn (int $productId): int => $lineOf[$productId], array_keys($units)), $units),
        ]);
    }

    /** @param array<int, int> $units by product */
    protected function parcelOf(Order $order, DirectAccount $account, array $units = [], mixed ...$more): ProviderFulfillment
    {
        return app(DirectParcels::class)->make($this->requestOf($order, $account, $units, ...$more));
    }

    protected function release(ProviderFulfillment $shipment): ProviderFulfillment
    {
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $shipment->id, manual: true);

        return $shipment->refresh();
    }

    protected function poll(string $code = BostaAccounts::CODE): void
    {
        ProviderFulfillment::query()->update(['last_synced_at' => null]);
        app(FulfillmentRecovery::class)->pollCarrier(app(DirectCompanies::class)->book($code)::identity());
    }

    protected function factsOf(ProviderFulfillment $shipment): DirectParcel
    {
        return DirectParcel::ofShipment($shipment->id);
    }

    protected function assertRefused(string $key, callable $work): void
    {
        try {
            $work();
        } catch (DirectRefusal $refusal) {
            $this->assertSame($key, $refusal->key, $refusal->getMessage());

            return;
        }
        $this->fail("nothing refused it; {$key} was expected");
    }

    /** @param array<string, string> $secrets @param list<DirectSwitch>|null $open */
    private function opened(DirectAccounts $book, DirectService $service, array $secrets, ?array $open, array $settings): DirectAccount
    {
        $account = $book->open(name: 'Simulated account', service: $service, country: 'EG', currency: 'EGP');

        return $book->save(
            id: $account->id,
            enabled: true,
            settings: $settings + [
                'dry_run' => false, 'cod_verified' => true,
                'switches' => array_fill_keys(array_map(static fn (DirectSwitch $switch): string => $switch->value, $open ?? DirectSwitch::cases()), true),
            ],
            secrets: $secrets,
        );
    }
}
