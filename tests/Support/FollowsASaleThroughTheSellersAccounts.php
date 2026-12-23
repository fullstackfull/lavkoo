<?php

namespace Tests\Support;

use App\Models\User;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * One line of a vendor's, sold through the real checkout of its storefront, and every figure the platform gives of that sale's money afterwards (d:146).
 *
 * The sale is lived through real routes: the customer's app places it, the seller's app edits it, the panel delivers it and pays the refund. What is said of
 * it is read where it is kept (the order, its line, the commission recorded for the line, the ledger, the payment, the wallet) and where a seller sees it (the
 * breakdown, the statement, the reconciliation, the payout screen, the overview, the fee preview, the return).
 *
 * It is a world and a reader and not a measurement: nothing here rounds a figure, says what one should be, or leaves one out for being different. The tables a
 * dump installs and no migration of this repository makes are inferred from the code that writes them, as in every fixture this one is built from.
 *
 * For a test case that extends ApiAddressTestCase.
 */
trait FollowsASaleThroughTheSellersAccounts
{
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use BuildsPanelOrderEditTables;
    use BuildsReturnDumpTables;
    use BuildsSellerLedgerWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsTaxModuleWorld;

    protected const SAUDI_PRODUCT = 1;

    protected const KUWAITI_PRODUCT = 3;

    protected const BAHRAINI_PRODUCT = 5;

    protected const OMANI_PRODUCT = 6;

    private const SELLER_APP_TOKEN = 'the-token-of-the-seller-app-longer-than-thirty-characters';

    /** What the wallet of the shop holds before the sale: seedThePlatformWallets(). */
    private const EARNED_BEFORE_THE_SALE = 1000;

    protected function buildTheWorldOfASellersSale(string $commissionPercentage = '7.5'): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');

        $this->buildOrderCurrencySurfaceWorld();
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
        $this->createReturnDumpTables();
        $this->createTaxModuleTables();
        $this->seedTheTaxRates();

        // The surfaces world leaves the ledger out and gives the edit history fewer columns than an edit writes.
        foreach (['vendor_ledger_entries', 'order_item_commissions', 'order_edit_histories'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->createSellerLedgerTables();
        $this->createTheTablesTheOrderEditUses();
        $this->createTheTablesTheSellerAppReads();

        $this->setSetting(type: 'sales_commission', value: $commissionPercentage);
        $this->setSetting(type: 'vendor_can_edit_order', value: '1');
        Cache::flush();
    }

    /** The columns the seller app signs in with, the payouts it lists and the page titles an edit looks for. */
    private function createTheTablesTheSellerAppReads(): void
    {
        $missing = array_filter(
            ['auth_token', 'l_name', 'phone', 'image', 'email', 'cm_firebase_token'],
            static fn (string $column): bool => !Schema::hasColumn('sellers', $column),
        );

        Schema::table('sellers', static function (Blueprint $table) use ($missing): void {
            foreach ($missing as $column) {
                $table->string($column)->nullable();
            }
            if (!Schema::hasColumn('sellers', 'sales_commission_percentage')) {
                $table->decimal('sales_commission_percentage', 40, 20)->nullable();
            }
        });
        DB::table('sellers')->where('id', self::TILL_SELLER)->update(['auth_token' => self::SELLER_APP_TOKEN]);

        if (!Schema::hasTable('product_seos')) {
            Schema::create('product_seos', static function (Blueprint $table): void {
                $table->id();
                $table->integer('product_id');
                $table->timestamps();
            });
        }

        $this->createThePayoutRequestsTable();
    }

    /**
     * One line of the vendor's product, bought by a customer of its storefront, who may hand in a coupon.
     *
     * @return object the order as the checkout saved it, with its `customer`
     */
    protected function sellThroughTheCheckout(
        string $country,
        int $productId,
        float $price,
        float $discount = 0,
        ?int $tax = null,
        int $quantity = 1,
        ?string $coupon = null,
    ): object {
        return $this->sellSeveralThroughTheCheckout(
            country: $country,
            productId: $productId,
            lines: [['price' => $price, 'discount' => $discount, 'quantity' => $quantity]],
            tax: $tax,
            coupon: $coupon,
        );
    }

    /**
     * Several products of the vendor in one cart, bought together: one order of as many lines. The first is the storefront's own product and the others are
     * made of it.
     *
     * @param list<array{price: float, discount?: float, discount_type?: string, quantity?: int}> $lines
     * @return object the order as the checkout saved it, with its `customer`
     */
    protected function sellSeveralThroughTheCheckout(string $country, int $productId, array $lines, ?int $tax = null, ?string $coupon = null): object
    {
        $customer = $this->makeCustomer();
        $this->putTheLinesInTheCartOf(customer: $customer, country: $country, productId: $productId, lines: $lines, tax: $tax);

        $this->asTheApp(customer: $customer, country: $country)
            ->getJson('/api/v1/customer/order/place' . ($coupon === null ? '' : '?coupon_code=' . $coupon))
            ->assertOk();

        return $this->theOrderJustPlacedBy($customer);
    }

    protected function theOrderJustPlacedBy(User $customer): object
    {
        $order = DB::table('orders')->latest('id')->first();
        $order->customer = $customer;

        return $order;
    }

    /**
     * The same lines, as far as the cart: for a customer who has a cart and has not paid yet, whichever way they will.
     *
     * @param list<array{price: float, discount?: float, discount_type?: string, quantity?: int}> $lines
     */
    protected function putTheLinesInTheCartOf(User $customer, string $country, int $productId, array $lines, ?int $tax = null): void
    {
        $this->giveTheTillItsOwnStock(productId: $productId);

        if ($tax !== null) {
            $this->openTheTaxSetup(taxIds: [$tax], country: $country === 'SA' ? null : $country);
        }
        if ($tax !== null && $country !== 'SA') {
            $this->approveTheTaxSetupOf($country);
        }

        foreach ($lines as $position => $line) {
            $id = $this->theProductOfALine(productId: $productId, position: $position, line: $line);
            $this->asTheApp(customer: $customer, country: $country)
                ->postJson('/api/v1/cart/add', ['id' => $id, 'quantity' => $line['quantity'] ?? 1])
                ->assertOk()
                ->assertJsonPath('status', 1);
        }

        foreach (DB::table('carts')->distinct()->pluck('cart_group_id') as $group) {
            DB::table('cart_shippings')->insert(['cart_group_id' => $group, 'shipping_method_id' => 1, 'shipping_cost' => 25]);
        }
    }

    /** One line of the storefront's own product, as far as the cart. */
    protected function putTheLineInTheCartOf(
        User $customer,
        string $country,
        int $productId,
        float $price,
        float $discount = 0,
        ?int $tax = null,
        int $quantity = 1,
    ): void {
        $this->putTheLinesInTheCartOf(
            customer: $customer,
            country: $country,
            productId: $productId,
            lines: [['price' => $price, 'discount' => $discount, 'quantity' => $quantity]],
            tax: $tax,
        );
    }

    /** @param array{price: float, discount?: float, discount_type?: string} $line */
    private function theProductOfALine(int $productId, int $position, array $line): int
    {
        $id = $productId + $position * 100;

        if ($position > 0) {
            $copy = (array) DB::table('products')->where('id', $productId)->first();
            DB::table('products')->updateOrInsert(['id' => $id], ['id' => $id, 'slug' => $copy['slug'] . '-' . $id, 'code' => $copy['code'] . '-' . $id] + $copy);
        }
        DB::table('products')->where('id', $id)->update([
            'unit_price' => $line['price'], 'discount' => $line['discount'] ?? 0, 'discount_type' => $line['discount_type'] ?? 'flat',
        ]);

        return $id;
    }

    /** The order's one line, saved by its seller from the seller app: with the units it had, or with others. */
    protected function saveTheOrderFromTheSellerApp(object $order, ?int $quantity = null): void
    {
        $line = DB::table('order_details')->where('order_id', $order->id)->sole();
        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'confirmed']);

        $this->sellerApp(method: 'post', uri: 'orders/edit-order-submit', data: [
            'order_id' => (string) $order->id,
            'products' => json_encode([[
                'id' => (int) $line->product_id, 'price' => (float) $line->price, 'discount_amount' => (float) $line->discount / (int) $line->qty,
                'quantity' => $quantity ?? (int) $line->qty, 'tax_amount' => 0, 'variant' => null, 'tax_model' => 'exclude',
                'is_order_product' => true, 'color' => null, 'choice' => [],
            ]]),
        ])->assertOk()->assertJsonPath('status', 'success');
    }

    /** Another product of the same shop and shelf, at a price of its own. */
    protected function anotherProductLike(int $productId, float $price): int
    {
        $product = (array) DB::table('products')->where('id', $productId)->first();
        unset($product['id']);
        foreach (['slug', 'code'] as $unique) {
            if (array_key_exists($unique, $product)) {
                $product[$unique] = "another-{$unique}";
            }
        }

        return DB::table('products')->insertGetId(['unit_price' => $price, 'discount' => 0] + $product);
    }

    /**
     * The order saved by its seller with other lines than it had.
     *
     * @param array<int, float> $prices the products the seller saves the order with, one of each
     */
    protected function saveTheOrderAs(object $order, array $prices): void
    {
        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'confirmed']);
        $sold = DB::table('order_details')->where('order_id', $order->id)->pluck('product_id')->all();
        $products = array_map(static fn (int $id, float $price): array => [
            'id' => $id, 'price' => $price, 'discount_amount' => 0, 'quantity' => 1, 'tax_amount' => 0, 'variant' => null, 'tax_model' => 'exclude',
            'is_order_product' => in_array($id, $sold), 'color' => null, 'choice' => [],
        ], array_keys($prices), $prices);

        $this->sellerApp(method: 'post', uri: 'orders/edit-order-submit', data: ['order_id' => (string) $order->id, 'products' => json_encode($products)])
            ->assertOk()->assertJsonPath('status', 'success');
    }

    /** The goods sent back and the money returned, as the returns desk does it: the refund is asked for, approved, which opens its return, and then paid. */
    protected function returnTheGoodsOf(object $order): void
    {
        $refund = $this->fileRefundOn(order: $order, customer: $order->customer);

        $this->openTheAdminPanel();
        $this->postJson(route('admin.refund-section.refund.refund-status-update'), [
            'id' => $refund->id, 'refund_status' => 'approved', 'approved_note' => 'The customer is sending it back',
        ])->assertOk();

        $this->approveTheRefund($refund);
        $this->flushHeaders();
    }

    /** One request of the seller app, signed in as the vendor whose sale it is, with nothing left over from the customer or the panel before it. */
    protected function sellerApp(string $method, string $uri, array $data = []): TestResponse
    {
        $this->flushSession();
        $this->flushHeaders();
        app()->forgetInstance(StorefrontContext::class);
        app('auth')->forgetGuards();
        app('auth')->shouldUse('customer');

        $answer = $this->withHeaders(['Authorization' => 'Bearer ' . self::SELLER_APP_TOKEN, 'Accept' => 'application/json'])
            ->json($method, '/api/v3/seller/' . $uri, $data);
        $this->flushHeaders();

        return $answer;
    }

    /**
     * What each place that holds or shows the money of a sale says of it: the place, the figure by its name, and the amount.
     *
     * @return array<string, array<string, float|null>>
     */
    protected function whatIsSaidOfTheSale(object $order): array
    {
        return $this->asAmounts($this->whatIsKeptOfTheSale($order) + $this->whatTheSellerAppShowsOfTheSale($order));
    }

    /** @return array<string, array<string, mixed>> */
    private function whatIsKeptOfTheSale(object $order): array
    {
        $saved = DB::table('orders')->where('id', $order->id)->sole();
        $line = DB::table('order_details')->where('order_id', $order->id)->sole();
        $recorded = DB::table('order_item_commissions')->where('order_id', $order->id)->sole();
        $entries = DB::table('vendor_ledger_entries')->orderBy('id')->get();
        $payment = DB::table('order_transactions')->where('order_id', $order->id)->first();
        $wallet = DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->sole();

        $kept = [
            'the order' => ['total' => $saved->order_amount, 'tax' => $saved->total_tax_amount, 'commission' => $saved->admin_commission],
            'its line' => [
                'price' => $line->price, 'discount' => $line->discount, 'tax' => $line->tax,
                'sale' => (float) $line->price * (int) $line->qty - (float) $line->discount,
            ],
            'the commission recorded for the line' => [
                'sale' => $recorded->commissionable_amount, 'commission' => $recorded->commission_amount, 'net' => $recorded->seller_net_amount,
            ],
            'the ledger' => ['sale' => $entries[0]->credit, 'commission' => $entries[1]->debit, 'net' => $entries[1]->balance_after],
        ];

        if ($payment !== null) {
            $kept['the payment'] = [
                'total' => $payment->order_amount, 'tax' => $payment->tax, 'commission' => $payment->admin_commission, 'net' => $payment->seller_amount,
            ];
            $kept['the wallet'] = [
                'tax' => $wallet->total_tax_collected, 'commission' => $wallet->commission_given,
                'net' => (float) $wallet->total_earning - self::EARNED_BEFORE_THE_SALE - (float) $wallet->total_tax_collected,
            ];
        }

        return $kept;
    }

    /** @return array<string, array<string, mixed>> */
    private function whatTheSellerAppShowsOfTheSale(object $order): array
    {
        $productId = DB::table('order_details')->where('order_id', $order->id)->value('product_id');

        $fees = $this->sellerApp('get', 'orders/' . $order->id . '/breakdown')->assertOk()->json('fees');
        $statement = $this->sellerApp('get', 'seller-center/statement')->assertOk()->json();
        $entries = array_reverse($statement['entries']);
        $reconciliation = $this->sellerApp('get', 'seller-center/finance/reconciliation')->assertOk()->json();
        $preview = $this->sellerApp('get', 'seller-center/finance/fee-simulator?product_id=' . $productId)->assertOk()->json();

        return [
            'the breakdown' => [
                'total' => $fees['order_total'], 'price' => $fees['items']['price'], 'discount' => $fees['items']['discount'], 'tax' => $fees['items']['tax'],
                'sale' => $fees['commissionable_amount'], 'commission' => $fees['commission_amount'], 'net' => $fees['seller_receives'],
            ],
            'the rule in the breakdown' => [
                'sale' => $fees['commission_rules'][0]['commissionable_amount'], 'commission' => $fees['commission_rules'][0]['commission_amount'],
            ],
            'the ledger in the breakdown' => ['sale' => $fees['ledger'][0]['credit'], 'commission' => $fees['ledger'][1]['debit']],
            'the lines of the statement' => [
                'sale' => $entries[0]['credit'], 'commission' => $entries[1]['debit'], 'net' => $entries[1]['balance_after'],
            ],
            'the totals of the statement' => [
                'credits' => $statement['summary']['range']['credits'], 'debits' => $statement['summary']['range']['debits'],
                'credits less debits' => $statement['summary']['range']['net'], 'balance' => $statement['summary']['buckets']['balance'],
            ],
            'the reconciliation' => [
                'delivered' => $reconciliation['delivered']['gross'], 'commission' => $reconciliation['recorded']['commission'],
                'net' => $reconciliation['recorded']['net'], 'credited' => $reconciliation['credited']['amount'],
            ],
            'the payout screen' => ['balance' => $this->sellerApp('get', 'seller-center/payouts')->assertOk()->json('balances.balance')],
            'the overview' => ['balance' => $this->sellerApp('get', 'seller-center/overview')->assertOk()->json('finance.balance')],
            'the briefing' => ['balance' => $this->sellerApp('get', 'seller-center/control-tower/briefing')->assertOk()->json('balance.pending')],
            'the fee preview' => [
                'price' => $preview['unit_price'], 'discount' => $preview['discount_per_unit'], 'sale' => $preview['commissionable_amount'],
                'commission' => $preview['commission_amount'], 'net' => $preview['seller_receives'],
            ],
        ];
    }

    /**
     * What the refund of the sale did, in each place that says so. A place that leaves a figure out says null.
     *
     * @return array<string, array<string, float|null>>
     */
    protected function whatIsSaidOfTheReturn(object $order): array
    {
        $line = DB::table('order_details')->where('order_id', $order->id)->sole();
        $recorded = DB::table('order_item_commissions')->where('order_id', $order->id)->sole();
        [$debit, $credit] = DB::table('vendor_ledger_entries')->where('reference_type', 'refund_order_details')->orderBy('id')->get()->all();
        $statement = array_reverse($this->sellerApp('get', 'seller-center/statement')->assertOk()->json('entries'));
        $returnId = DB::table('return_shipments')->where('order_details_id', $line->id)->value('id');
        $return = $this->sellerApp('get', 'seller-center/returns/' . $returnId)->assertOk()->json('ledger');

        return $this->asAmounts([
            'the ledger' => ['sale' => $debit->debit, 'commission' => $credit->credit, 'left' => $credit->balance_after],
            'the lines of the statement' => ['sale' => $statement[2]['debit'], 'commission' => $statement[3]['credit'], 'left' => $statement[3]['balance_after']],
            'the return' => ['sale' => $return[0]['debit'] ?? null, 'commission' => $return[1]['credit'] ?? null],
            'the commission recorded for the line' => ['commission' => $recorded->reversed_amount],
            'the breakdown' => ['commission' => $this->sellerApp('get', 'orders/' . $order->id . '/breakdown')->assertOk()->json('fees.reversed_amount')],
            'the refund' => ['total' => DB::table('refund_requests')->where('order_id', $order->id)->value('amount')],
            'the money paid back' => ['total' => DB::table('refund_transactions')->where('order_id', $order->id)->value('amount')],
        ]);
    }

    /**
     * Amounts as numbers, whether a column, a JSON answer or this reader's own arithmetic held them. Six decimals are three more than any coin has: what they
     * drop is the noise of the machine's arithmetic and never money.
     *
     * @param array<string, array<string, mixed>> $said
     * @return array<string, array<string, float|null>>
     */
    private function asAmounts(array $said): array
    {
        return array_map(
            static fn (array $figures): array => array_map(
                static fn (mixed $amount): ?float => $amount === null ? null : round((float) $amount, 6) + 0.0,
                $figures,
            ),
            $said,
        );
    }
}
