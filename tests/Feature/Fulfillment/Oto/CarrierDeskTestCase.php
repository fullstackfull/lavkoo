<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\PatternOfAPlace;
use App\Models\CarrierDesk;
use App\Models\CarrierGood;
use App\Models\CarrierPlace;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\GoodsOfACarrier;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\Depots\StockPlaces;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\Oto\AsksOto;
use App\Services\Fulfillment\ShipmentAccounts;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\Fulfillment\FakeGulfAdapter;
use Tests\Support\Fulfillment\SimulatedOto;

/** A shop with accounts of OTO, against the simulator. Every figure is made up for the test. */
abstract class CarrierDeskTestCase extends AdminPagesTestCase
{
    protected const OTO = 'oto';

    protected SimulatedOto $oto;

    protected function setUp(): void
    {
        parent::setUp();
        $before = ['2026_11_25_100000_add_storefront_country_to_products.php', '2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php', '2026_12_23_100000_add_country_to_provider_credentials_and_cities.php',
            '2027_02_22_100000_record_the_account_a_shipment_is_sent_under.php', '2027_02_22_100100_keep_each_accounts_lists_apart.php'];
        foreach ([...$before, '2027_09_05_100000_create_carrier_places_and_goods_tables.php', '2027_09_05_100100_create_carrier_money_tables.php', '2027_09_05_100200_keep_what_the_owner_decides_for_a_desk.php'] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        FulfillmentSchema::flush();
        $this->app->forgetInstance(ProviderConnectionManager::class);
        config(['fulfillment.enabled' => true, 'fulfillment.providers.' . self::OTO => [
            'label' => 'OTO', 'reference_code' => 'OT', 'adapter' => FakeGulfAdapter::class, 'routes' => ['SA:SA', 'KW:KW'], 'secret_keys' => ['refresh_token'],
        ]]);
        if (!Schema::hasTable('return_shipments')) {
            Schema::create('return_shipments', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->unsignedBigInteger('order_details_id')->nullable();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->integer('qty')->default(1);
                $table->string('status')->default('authorized');
                $table->boolean('restock')->default(false);
                $table->timestamp('received_at')->nullable();
                $table->timestamps();
            });
        }
        $connections = app(ProviderConnectionManager::class);
        foreach ([null, 'KW'] as $country) {
            $connections->save(provider: ConfiguredProvider::fromConfig(self::OTO), enabled: true, baseUrl: null, settings: [], country: $country);
        }
        $this->oto = new SimulatedOto();
        $this->app->instance(AsksOto::class, $this->oto);
    }

    protected function switchOn(array $switches, string $accountKey = '', array $with = []): CarrierDesk
    {
        return app(CarrierDesks::class)->save(self::OTO, $accountKey, array_fill_keys($switches, true) + $with, by: 1);
    }

    protected function itHasAWarehouse(string $accountKey = ''): void
    {
        $desks = app(CarrierDesks::class);
        $desks->learnWarehouseSystem($desks->of(self::OTO, $accountKey), hasOne: true);
    }

    protected function place(string $code, PatternOfAPlace $pattern = PatternOfAPlace::WarehouseSystem, string $accountKey = '', array $with = []): CarrierPlace
    {
        $pattern === PatternOfAPlace::WarehouseSystem && $this->itHasAWarehouse($accountKey);

        return app(StockPlaces::class)->save(self::OTO, $accountKey, $with + ['place_code' => $code, 'name' => 'Place ' . $code, 'pattern' => $pattern->value], by: 1);
    }

    protected function product(int $id, array $with = []): int
    {
        DB::table('products')->insert($with + [
            'id' => $id, 'name' => 'Product ' . $id, 'code' => 'SKU' . $id, 'barcode' => 'BC' . $id, 'added_by' => 'admin', 'product_type' => 'physical', 'unit_price' => 10,
            'current_stock' => 50, 'variation' => '[]', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** A product of the shop that stands in the list of an account under the same sku, and is matched with it. */
    protected function matchedProduct(int $id, string $accountKey = ''): int
    {
        DB::table('products')->where('id', $id)->exists() || $this->product($id);
        $this->oto->products[$accountKey]['SKU' . $id] = ['sku' => 'SKU' . $id, 'name' => 'Product ' . $id, 'barcode' => 'BC' . $id];
        $this->switchOn(['matches_goods'], $accountKey);
        app(GoodsOfACarrier::class)->readTheList(self::OTO, $accountKey);
        app(GoodsOfACarrier::class)->match(self::OTO, $accountKey, by: 1);
        $this->assertSame(CarrierGood::MATCHED, CarrierGood::query()->where('account_key', $accountKey)->where('product_id', $id)->value('state'));

        return $id;
    }

    /** @param array<int, int> $lines units by product */
    protected function parcel(string $reference, array $lines, int $orderId = 100, string $accountKey = '', array $with = []): ProviderFulfillment
    {
        if (!DB::table('orders')->where('id', $orderId)->exists()) {
            DB::table('orders')->insert(['id' => $orderId, 'customer_id' => 1, 'order_status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'ssl_commerz', 'order_amount' => 100, 'created_at' => now(), 'updated_at' => now()]);
        }
        $parcel = new ProviderFulfillment();
        $parcel->forceFill($with + [
            'order_id' => $orderId, 'provider' => self::OTO, 'reference' => $reference, 'status' => 'in_transit', 'currency' => 'SAR', 'payment_mode' => 'prepaid', 'cod_amount' => 0, 'idempotency_key' => $reference, 'generation' => ProviderFulfillment::query()->where('order_id', $orderId)->count() + 1,
        ] + [ShipmentAccounts::COUNTRY_COLUMN => $accountKey])->save();
        foreach ($lines as $product => $units) {
            $detail = DB::table('order_details')->insertGetId(['order_id' => $orderId, 'product_id' => $product, 'qty' => $units, 'price' => 10, 'product_details' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            ProviderFulfillmentItem::create([
                'provider_fulfillment_id' => $parcel->id, 'order_id' => $orderId, 'order_detail_id' => $detail, 'product_id' => $product, 'variant_key' => '', 'provider' => self::OTO, 'sku' => 'SKU' . $product,
                'name' => 'Product ' . $product, 'quantity' => $units, 'unit_price' => 10, 'line_total' => 10 * $units, 'status' => 'routed',
            ]);
        }

        return $parcel->refresh();
    }

    protected function assertRefused(Closure $ask): void
    {
        try {
            $ask();
        } catch (NotDone) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('it was done');
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    protected function days(): array
    {
        return [CarbonImmutable::parse('2026-12-01')->startOfDay(), CarbonImmutable::parse('2026-12-31')->endOfDay()];
    }
}
