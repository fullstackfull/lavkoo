<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;

/**
 * Sales for the report screens of the two panels, on the platform of {@see BuildsOrderCurrencySurfaces}: amounts are held in a base unit, the
 * operator's own currency is the riyal at 3.75 to the dollar, and a storefront sells in dinars beside it.
 *
 * A sale is written as the rows a delivered checkout leaves -- an order, one line, a settlement -- and not placed through a checkout, because what a
 * report totals is what those rows record, and a test has to be able to say that a sale records a currency, two rates of one, or none at all.
 *
 * The panels are opened as {@see BuildsOrderCurrencySurfaces::openTheAdminPanel()} opens them, so what a test reads is the page a person is served.
 */
trait BuildsReportScreenSales
{
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsTheSettlementTables;
    use TeachesSqliteTheDateFunctionsOfMysql;
    use TeachesSqliteTheStringFunctionsOfMysql;

    /** What a sale records of its money: the code and the rate a storefront's order is stamped with. */
    protected const DINARS = ['currency_code' => 'KWD', 'currency_rate' => 1];

    protected const RIYALS = ['currency_code' => 'SAR', 'currency_rate' => 1];

    /** A sale of the default storefront on a platform that converts, and every sale from before a storefront had a currency. */
    protected const NOTHING_RECORDED = ['currency_code' => null, 'currency_rate' => null];

    protected const FIRST_VENDOR = 1;

    protected const SECOND_VENDOR = 2;

    protected User $buyer;

    protected function buildReportScreenWorld(): void
    {
        // Noon of the day the test runs: half of the date filters ask PHP's own clock what year or month it is, and that one cannot be moved.
        $this->travelTo(now()->startOfDay()->addHours(12));

        // Before the invoice's world makes a shorter one: the panel reads how a later payment of an edited order was made.
        $this->createTheSettlementTables();
        $this->buildOrderCurrencySurfaceWorld();
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->teachSqliteTheStringFunctionsOfMysql();
        $this->addTheOrderColumnsTheReportsRead();
        $this->setSetting('pagination_limit', '25');

        $this->buyer = $this->makeCustomer();
        DB::table('products')->update(['created_at' => now(), 'updated_at' => now()]);

        foreach ([self::FIRST_VENDOR => 'The first shop', self::SECOND_VENDOR => 'The second shop'] as $vendor => $shop) {
            $this->openAShop(vendor: $vendor, name: $shop);
        }
    }

    /**
     * One delivered and settled sale of the first vendor, for cash. The amount is the order's and the settlement's alike, and what the sale records
     * of its money is on all three rows, as the checkout and the settlement stamp it.
     *
     * @param array{currency_code: ?string, currency_rate: float|int|string|null} $money
     * @param array<string, mixed> $order what this order holds besides, or instead
     * @param array<string, mixed> $line the same for its line
     * @param array<string, mixed> $settlement and for its settlement
     */
    protected function sell(
        int $orderId,
        float $amount,
        array $money = self::NOTHING_RECORDED,
        array $order = [],
        array $line = [],
        array $settlement = [],
    ): void {
        $when = ['created_at' => now()->subMinutes(100 - $orderId % 100), 'updated_at' => now()->subMinutes(100 - $orderId % 100)];

        DB::table('orders')->insert($order + $money + $when + [
            'id' => $orderId,
            'customer_id' => $this->buyer->id,
            'customer_type' => 'customer',
            'seller_id' => self::FIRST_VENDOR,
            'seller_is' => 'seller',
            'order_status' => 'delivered',
            'payment_status' => 'paid',
            'payment_method' => 'cash_on_delivery',
            'order_amount' => $amount,
            'init_order_amount' => $order['order_amount'] ?? $amount,
            'discount_amount' => 0,
            'shipping_responsibility' => 'sellerwise_shipping',
        ]);

        $sold = DB::table('orders')->where('id', $orderId)->first();

        DB::table('order_details')->insert($line + $money + $when + [
            'order_id' => $orderId,
            'product_id' => 1,
            'seller_id' => $sold->seller_id,
            'product_details' => json_encode(['id' => 1, 'name' => 'Paracetamol']),
            'qty' => 1,
            'price' => $sold->order_amount,
            'delivery_status' => $sold->order_status === 'delivered' ? 'delivered' : 'pending',
            'payment_status' => 'paid',
        ]);

        DB::table('order_transactions')->insert($settlement + $money + $when + [
            'transaction_id' => 'tx-' . $orderId,
            'order_id' => $orderId,
            'customer_id' => $this->buyer->id,
            'seller_id' => $sold->seller_id,
            'seller_is' => $sold->seller_is,
            'shop_id' => $sold->seller_id,
            'order_amount' => $sold->order_amount,
            'seller_amount' => $sold->order_amount,
            'admin_commission' => 0,
            'received_by' => 'seller',
            'status' => 'disburse',
            'delivery_charge' => 0,
            'tax' => 0,
            'delivered_by' => 'seller',
            'payment_method' => $sold->payment_method,
        ]);
    }

    /** What an operator's edit of a delivered order leaves behind it: more to pay, or money to give back, and how that was settled. */
    protected function editTheOrder(int $orderId, array $edit): void
    {
        DB::table('order_edit_histories')->insert($edit + ['order_id' => $orderId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * The panel opened, and each page served without the sidebar and header around it: the same screen from the same route, its own markup whole, at
     * a tenth of the time. The totals and the rows a report prints are all in that markup.
     */
    protected function openThePanel(string $of, int $vendor = self::FIRST_VENDOR): void
    {
        $of === 'admin' ? $this->openTheAdminPanel() : $this->openTheVendorPanel(vendorId: $vendor);

        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        View::flushFinderCache();
    }

    /** The one switch of the decision these totals follow. */
    protected function printABlockPerCurrency(bool $on = true): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => $on ? 'a_block_per_currency' : 'as_today']);
    }

    private function openAShop(int $vendor, string $name): void
    {
        if (!Schema::hasColumn('shops', 'slug')) {
            Schema::table('shops', fn (Blueprint $table) => $table->string('slug')->default('en'));
        }
        if (!Schema::hasColumn('sellers', 'gst')) {
            Schema::table('sellers', fn (Blueprint $table) => $table->string('gst')->nullable());
        }

        DB::table('sellers')->updateOrInsert(['id' => $vendor], [
            'f_name' => 'Vendor ' . $vendor, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('shops')->updateOrInsert(['seller_id' => $vendor], ['author_type' => 'vendor', 'name' => $name, 'slug' => 'shop-' . $vendor]);
    }

    /** The columns of `orders` the report statements name and the checkout's world has no use for, each as its own migration declares it. */
    private function addTheOrderColumnsTheReportsRead(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            foreach (['delivery_type', 'delivery_service_name', 'third_party_delivery_tracking_id'] as $column) {
                if (!Schema::hasColumn('orders', $column)) {
                    $table->string($column)->nullable();
                }
            }
            if (!Schema::hasColumn('orders', 'deliveryman_charge')) {
                $table->decimal('deliveryman_charge', 40, 20)->default(0);
            }
            if (!Schema::hasColumn('orders', 'edit_due_amount')) {
                $table->decimal('edit_due_amount', 40, 20)->default(0);
            }
            if (!Schema::hasColumn('orders', 'edit_return_amount')) {
                $table->decimal('edit_return_amount', 40, 20)->default(0);
            }
        });
        Cache::flush();
    }
}
