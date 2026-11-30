<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderProductMapping;
use App\Models\User;
use App\Services\Fulfillment\Exceptions\UnknownFulfillmentSourceException;
use App\Services\Fulfillment\Support\WhatAnUnknownSourceDoes;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * D1-09: a provider-owned order line is frozen AT PLACEMENT -- inside the order's own transaction, by the real checkout.
 *
 * `OwnershipSnapshotTest` proves what the snapshot holds, what it refuses and that it cannot be changed afterwards, and it proves all
 * of that by calling `OrderItemOwnershipSnapshotter::capture()` directly. So the words the criterion turns on were held by nothing:
 * AT PLACEMENT. A snapshotter that is correct and is never called, or is called after the order is committed, passes every one of
 * those thirteen tests while a real order comes out with no owner and its lines fall through to in-house packing -- which is the one
 * outcome `WhatAnUnknownSourceDoes` says the owner never chose.
 *
 * What runs here is `OrderManager::generateOrder` itself, the same call the website, REST v1 and v2 and the settlement hook make. The
 * transaction claim is proved the only way it can be, by making the capture FAIL and finding the order gone: an order, its line, the
 * stock it took and the snapshot are one unit of work or they are not, and no assertion about source order can tell you which.
 */
class AProviderLineIsFrozenWhenTheOrderIsPlacedTest extends ApiAddressTestCase
{
    private const PROVIDER_PRODUCT = 1;

    private const IN_HOUSE_PRODUCT = 2;

    private const UNIT_PRICE = 100;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        // The pipeline fixture's products table predates the carriers, and its carts table has no variations column. Both come from
        // the real migrations so that what is measured is the schema the platform runs, not one typed here.
        foreach ([
            '2026_11_05_100000_create_provider_fulfillment_tables.php',
            '2026_11_05_100100_add_fulfillment_provider_to_products_table.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        if (!Schema::hasColumn('carts', 'variations')) {
            Schema::table('carts', static fn (Blueprint $table) => $table->longText('variations')->nullable());
        }

        config(['fulfillment.enabled' => true, 'fulfillment.currency' => 'SAR']);
        $this->customer = $this->makeCustomer();
    }

    /**
     * A provider code no installation has: it is neither `m5azn` nor `torod_point`, the only two `ProviderCode` cases.
     *
     * **Short on purpose.** `products.fulfillment_provider` is `string('fulfillment_provider', 32)`
     * (`2026_11_05_100100`), and this was a 40-character sentence. SQLite stores a varchar overlong without
     * complaint, so the suite was green; MariaDB under strict mode raised `1406 Data too long` and the two tests
     * below errored in CI before they could assert anything. The value carries no meaning beyond "not a provider",
     * so it is the length that had to give, not the column and not the assertions.
     */
    private const A_PROVIDER_NOBODY_HAS = 'no_such_provider';

    private function addProduct(int $productId, ?string $provider): void
    {
        DB::table('products')->insert([
            'id' => $productId, 'name' => 'Product ' . $productId, 'added_by' => 'admin', 'user_id' => 1,
            'unit_price' => self::UNIT_PRICE, 'current_stock' => 10, 'variation' => '[]', 'fulfillment_provider' => $provider,
        ]);
    }

    private function approvedMappingFor(int $productId): ProviderProductMapping
    {
        return ProviderProductMapping::create([
            'provider' => ProviderCode::M5azn->value, 'product_id' => $productId, 'variant_key' => '',
            'external_id' => 'M5-' . $productId, 'external_variant_id' => '', 'external_sku' => 'XSKU' . $productId,
            'supplier_cost' => 60, 'supplier_cost_currency' => 'SAR', 'status' => MappingStatus::Approved,
        ]);
    }

    private function addCartLine(int $productId, int $quantity = 2): void
    {
        DB::table('carts')->insert([
            'customer_id' => $this->customer->id, 'is_guest' => false, 'cart_group_id' => 'group-' . $this->customer->id . 'c',
            'product_id' => $productId, 'variant' => null, 'variations' => '[]', 'quantity' => $quantity, 'price' => self::UNIT_PRICE,
            'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<int> the order ids the checkout wrote, exactly as the callers of generateOrder receive them */
    private function placeOrder(): array
    {
        request()->merge(['user' => $this->customer]);
        request()->setUserResolver(fn () => $this->customer);
        $address = $this->makeLegacyAddress($this->customer->id);

        return OrderManager::generateOrder(data: [
            'is_guest' => 0, 'customer_id' => $this->customer->id, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid', 'transaction_ref' => '', 'requestObj' => request(), 'address_id' => $address->id,
        ]);
    }

    private function snapshots(): array
    {
        return DB::table('provider_fulfillment_items')->get()->all();
    }

    public function test_a_provider_owned_line_is_frozen_with_its_provider_mapping_and_price_by_the_checkout_itself(): void
    {
        $this->addProduct(self::PROVIDER_PRODUCT, ProviderCode::M5azn->value);
        $mapping = $this->approvedMappingFor(self::PROVIDER_PRODUCT);
        $this->addCartLine(self::PROVIDER_PRODUCT);

        $orderIds = $this->placeOrder();

        $this->assertCount(1, $orderIds, 'the order was placed');
        $snapshots = $this->snapshots();
        $this->assertCount(1, $snapshots, 'the provider line is frozen, once');
        $frozen = $snapshots[0];
        $line = DB::table('order_details')->where('order_id', $orderIds[0])->first();

        $this->assertSame((int) $orderIds[0], (int) $frozen->order_id);
        $this->assertSame((int) $line->id, (int) $frozen->order_detail_id, 'the snapshot names the line the checkout wrote, not a line of its own');
        $this->assertSame(ProviderCode::M5azn->value, $frozen->provider);
        $this->assertSame($mapping->id, (int) $frozen->mapping_id);
        $this->assertSame('M5-1', $frozen->external_product_id);
        $this->assertSame('XSKU1', $frozen->external_sku);
        $this->assertSame(2, (int) $frozen->quantity);
        $this->assertSame((float) self::UNIT_PRICE, (float) $frozen->unit_price);
    }

    public function test_an_in_house_line_of_the_same_checkout_is_frozen_to_nobody(): void
    {
        $this->addProduct(self::PROVIDER_PRODUCT, ProviderCode::M5azn->value);
        $this->approvedMappingFor(self::PROVIDER_PRODUCT);
        $this->addProduct(self::IN_HOUSE_PRODUCT, null);
        $this->addCartLine(self::PROVIDER_PRODUCT);
        $this->addCartLine(self::IN_HOUSE_PRODUCT);

        $this->placeOrder();

        $snapshots = $this->snapshots();
        $this->assertCount(1, $snapshots, 'the absence of a snapshot IS the in-house default, so only one line is frozen');
        $this->assertSame(self::PROVIDER_PRODUCT, (int) $snapshots[0]->product_id);
        $this->assertSame(2, DB::table('order_details')->count(), 'both lines were sold all the same');
    }

    /**
     * The transaction claim, and the only way to prove it: the capture is made to FAIL on the second line of a cart whose first line
     * is already written, and then nothing at all may remain -- not the order, not the first line, not the first line's snapshot and
     * not the stock either line took.
     *
     * `fulfillment.unknown_source = refuse` is the owner's REFUSE rule, which exists for exactly this: a line naming a carrier this
     * installation cannot resolve may not be sold. The rule is the lever; what is being measured is the boundary of the transaction.
     *
     * The refusal leaves `generateOrder` as `UnknownFulfillmentSourceException` and NOTHING in `app/` or `Modules/` catches it, so
     * under this rule a shopper would meet a server error rather than a message. That is recorded here and not repaired: WHICH of the
     * two safe answers is in force is the owner's decision ({@see WhatAnUnknownSourceDoes}), the rule ships off, and giving the
     * refusal a customer-facing shape changes what a checkout answers.
     */
    public function test_a_line_that_cannot_be_frozen_takes_the_whole_order_with_it(): void
    {
        config(['fulfillment.unknown_source' => WhatAnUnknownSourceDoes::REFUSE]);
        $this->addProduct(self::PROVIDER_PRODUCT, ProviderCode::M5azn->value);
        $this->approvedMappingFor(self::PROVIDER_PRODUCT);
        $this->addProduct(self::IN_HOUSE_PRODUCT, self::A_PROVIDER_NOBODY_HAS);
        $this->addCartLine(self::PROVIDER_PRODUCT);
        $this->addCartLine(self::IN_HOUSE_PRODUCT);

        try {
            $this->placeOrder();
            $this->fail('A line nobody can fulfil must not be sold while the rule refuses it.');
        } catch (UnknownFulfillmentSourceException $refused) {
            $this->assertSame(self::IN_HOUSE_PRODUCT, $refused->productId);
        }

        $this->assertSame(0, DB::table('orders')->count(), 'no order row');
        $this->assertSame(0, DB::table('order_details')->count(), 'no order line');
        $this->assertCount(0, $this->snapshots(), 'not even the snapshot of the line that could be frozen');
        $this->assertSame([10, 10], [
            (int) DB::table('products')->where('id', self::PROVIDER_PRODUCT)->value('current_stock'),
            (int) DB::table('products')->where('id', self::IN_HOUSE_PRODUCT)->value('current_stock'),
        ], 'the stock of both products is where it was');
    }

    /** Today's platform, unchanged: an unresolvable carrier is packed in-house and the order is placed, because that is the default. */
    public function test_with_the_default_rule_an_unresolvable_carrier_is_sold_and_frozen_to_nobody(): void
    {
        $this->assertSame(WhatAnUnknownSourceDoes::IN_HOUSE_TODAY, WhatAnUnknownSourceDoes::rule(), 'the shipped rule');
        $this->addProduct(self::PROVIDER_PRODUCT, self::A_PROVIDER_NOBODY_HAS);
        $this->addCartLine(self::PROVIDER_PRODUCT);

        $this->assertCount(1, $this->placeOrder());

        $this->assertCount(0, $this->snapshots());
        $this->assertSame(8, (int) DB::table('products')->where('id', self::PROVIDER_PRODUCT)->value('current_stock'));
    }
}
