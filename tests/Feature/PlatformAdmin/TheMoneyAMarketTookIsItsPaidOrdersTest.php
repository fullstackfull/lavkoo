<?php

namespace Tests\Feature\PlatformAdmin;

use App\Enums\SessionKey;
use App\Http\Controllers\Admin\Order\OrderController;
use App\Http\Controllers\Admin\POS\POSOrderController;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\Address\AddressSchema;
use App\Services\CustomerWalletService;
use App\Services\OrderEditReturnAmountService;
use App\Services\Refund\RefundClaims;
use App\Services\Storefront\PaymentStorefront;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsPanelOrderEditTables;
use Tests\Support\BuildsPlatformAdminWorld;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\BuildsWhatAHandedOverSaleBooks;
use Tests\Support\SignsInPlatformAdmins;
use Tests\Support\Wallet\OrderDuePayingHost;

/**
 * What a market TOOK, by method, is its paid orders to the last digit (L-13).
 *
 * Every order here is written by the platform's own writer of it: the website's cash checkout, its wallet checkout, the success hook of a
 * gateway, and the counter of the admin panel. Nothing types the column the figure reads, which is the whole of the test: a fixture that fills
 * in a column no checkout fills proves a figure no market has.
 *
 * Three things the figure has to say and one it must not:
 *
 *   - an order that was paid brings its `order_amount`, whichever writer made it;
 *   - an order still waiting for its money is counted and brings nothing;
 *   - an order edited after it was paid brings what was received until the difference is settled, and then the new sum;
 *   - the cash a customer hands over at a counter is not what the sale brought: the change went back.
 */
class TheMoneyAMarketTookIsItsPaidOrdersTest extends ApiAddressTestCase
{
    use BuildsLedgerTables;
    use BuildsPanelOrderEditTables;
    use BuildsPlatformAdminWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use BuildsWhatAHandedOverSaleBooks;
    use SignsInPlatformAdmins;

    private const REPORTS = '/api/platform-admin/v1/reports';

    /** The one product each market of this world sells, and what it costs there. */
    private const PRODUCT_OF = ['SA' => 1, 'AE' => 2, 'KW' => 3];

    private const PRICE_IN = ['SA' => 100, 'AE' => 250, 'KW' => 30];

    private const CURRENCY_OF = ['SA' => 'SAR', 'AE' => 'AED', 'KW' => 'KWD'];

    private const GATEWAY = 'myfatoorah';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->createWalletAndLoyaltyLedgers();
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        $this->createTheTablesTheOrderEditUses();
        $this->createWhatAHandedOverSaleBooks();
        $this->setSetting('wallet_status', '1');
        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $this->buildTheTablesOfThePlatformApi();

        $admin = $this->platformAdmin(null, grantOverrides: ['capabilities' => json_encode(['reports'])]);
        $this->token = $this->mintToken($admin);
    }

    public function test_what_each_market_took_by_method_adds_up_to_its_paid_orders_and_no_two_currencies_are_added(): void
    {
        $this->markPaid(orderId: $this->payByCash(country: 'AE'));
        $this->payByCash(country: 'AE');
        $this->payFromTheWallet();
        $this->sellAtTheCounter(type: 'cash', handedOver: 150);
        $this->sellAtTheCounter(type: 'card');
        $this->payThroughAGateway(country: 'AE');
        $this->payThroughAGateway(country: 'KW');

        $this->assertSame([
            ['method' => 'cash_on_delivery', 'currency' => 'AED', 'orders' => 2, 'paid_orders' => 1, 'unpaid_orders' => 1, 'paid' => '250.00'],
            ['method' => self::GATEWAY, 'currency' => 'AED', 'orders' => 1, 'paid_orders' => 1, 'unpaid_orders' => 0, 'paid' => '250.00'],
        ], $this->takenIn(market: 'AE'));
        $this->assertSame([
            ['method' => self::GATEWAY, 'currency' => 'KWD', 'orders' => 1, 'paid_orders' => 1, 'unpaid_orders' => 0, 'paid' => '30.000'],
        ], $this->takenIn(market: 'KW'));
        $this->assertSame([
            ['method' => 'card', 'currency' => 'SAR', 'orders' => 1, 'paid_orders' => 1, 'unpaid_orders' => 0, 'paid' => '100.00'],
            ['method' => 'cash', 'currency' => 'SAR', 'orders' => 1, 'paid_orders' => 1, 'unpaid_orders' => 0, 'paid' => '100.00'],
            ['method' => 'pay_by_wallet', 'currency' => 'SAR', 'orders' => 1, 'paid_orders' => 1, 'unpaid_orders' => 0, 'paid' => '100.00'],
        ], $this->takenIn(market: 'SA'));

        foreach (self::CURRENCY_OF as $market => $currency) {
            $rows = $this->takenIn(market: $market);

            $this->assertSame([$currency], array_values(array_unique(array_column($rows, 'currency'))), "{$market} is reported in its own money and in no other");
            $this->assertSame($this->paidOrdersOf(market: $market), $this->sumOf($rows), "the methods of {$market} add up to its paid orders");
        }
    }

    public function test_the_cash_handed_over_at_a_counter_is_not_what_the_sale_brought(): void
    {
        $orderId = $this->sellAtTheCounter(type: 'cash', handedOver: 150);

        $this->assertSame(150.0, (float) DB::table('orders')->where('id', $orderId)->value('paid_amount'), 'the counter records what the customer handed over');
        $this->assertSame('100.00', $this->takenIn(market: 'SA')[0]['paid'], 'and the change that went back is no money of the market');
    }

    public function test_an_order_the_website_was_paid_for_is_money_taken_although_no_checkout_fills_the_column_of_the_counter(): void
    {
        $wallet = $this->payFromTheWallet();
        $gateway = $this->payThroughAGateway(country: 'KW');

        $this->assertSame([0.0, 0.0], array_map(static fn (mixed $sum): float => (float) $sum, DB::table('orders')->whereIn('id', [$wallet, $gateway])->pluck('paid_amount')->all()));
        $this->assertSame('100.00', $this->takenIn(market: 'SA')[0]['paid']);
        $this->assertSame('30.000', $this->takenIn(market: 'KW')[0]['paid']);
    }

    public function test_an_edited_order_brings_what_was_received_until_the_difference_is_settled(): void
    {
        $customer = $this->shopper(walletBalance: 1000);
        $orderId = $this->payFromTheWallet(customer: $customer);

        $this->theOfficeEdits(orderId: $orderId, due: 40);
        $this->assertSame('100.00', $this->takenIn(market: 'SA')[0]['paid'], 'what is due has not been received');

        $this->assertTrue(app(OrderDuePayingHost::class)->payFromWallet(orderId: $orderId, customerId: $customer->id)['status']);
        $this->assertSame('140.00', $this->takenIn(market: 'SA')[0]['paid'], 'and once it is paid the market took it');

        $this->theOfficeEdits(orderId: $orderId, return: 65);
        $this->assertSame('140.00', $this->takenIn(market: 'SA')[0]['paid'], 'what is to go back has not gone back');

        $this->giveBack(orderId: $orderId);
        $this->assertSame('75.00', $this->takenIn(market: 'SA')[0]['paid'], 'and once it has, the market no longer has it');
        $this->assertSame($this->paidOrdersOf(market: 'SA'), $this->sumOf($this->takenIn(market: 'SA')));
    }

    /** @return list<array<string, mixed>> what the market took, as the owner's phone reads it */
    private function takenIn(string $market): array
    {
        return (array) $this->getJson(self::REPORTS . '?market=' . $market, $this->bearer($this->token))->assertOk()->json('data.payments.by_method');
    }

    /** @param list<array{paid: ?string}> $rows */
    private function sumOf(array $rows): string
    {
        return array_reduce($rows, static fn (string $sum, array $row): string => bcadd($sum, (string) ($row['paid'] ?? '0'), 6), '0');
    }

    /** The paid orders of the market themselves, read one by one and added here, so that the figure is not checked with the statement that made it. */
    private function paidOrdersOf(string $market): string
    {
        return DB::table('orders')->where('storefront_country', $market)->where('payment_status', 'paid')->get()
            ->reduce(static fn (string $sum, object $order): string => bcadd($sum, number_format((float) $order->order_amount, 6, '.', ''), 6), '0');
    }

    private function shopper(int $walletBalance = 0): User
    {
        return $this->makeCustomer(['email' => Str::random(8) . '@example.test', 'wallet_balance' => $walletBalance]);
    }

    /** The website's cash on delivery, from the cart to the order. */
    private function payByCash(string $country): int
    {
        return $this->checkOut(route: 'checkout-complete', country: $country, customer: $this->shopper());
    }

    /** The website's wallet checkout, which is open in the one market whose money the wallet is kept in. */
    private function payFromTheWallet(?User $customer = null): int
    {
        return $this->checkOut(route: 'checkout-complete-wallet', country: 'SA', customer: $customer ?? $this->shopper(walletBalance: 1000));
    }

    private function checkOut(string $route, string $country, User $customer): int
    {
        $address = $this->fillACartOf(customer: $customer, country: $country);

        return $this->theOrderWrittenBy(country: $country, sale: fn () => $this->withHeaders(['X-Storefront' => $country])
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->post(route($route), ['payment_method' => 'cash_on_delivery', 'bring_change_amount' => 0]));
    }

    /** One unit of what the market sells in the cart of a customer who is signed in, in a session of their own, and has an address. */
    private function fillACartOf(User $customer, string $country): ShippingAddress
    {
        $this->flushSession();
        $this->actingAs($customer, 'customer');
        $this->fillTheCartFrom(customer: $customer, country: $country, productId: self::PRODUCT_OF[$country]);

        return $this->makeStructuredAddress($this->ids, $customer->id);
    }

    /** A payment a gateway confirmed, handed to the hook that builds its order in the storefront it was started in. */
    private function payThroughAGateway(string $country): int
    {
        $customer = $this->shopper();
        $address = $this->fillACartOf(customer: $customer, country: $country);
        $payment = [
            'id' => (string) Str::uuid(), 'payment_method' => self::GATEWAY, 'transaction_id' => 'TXN-' . $country, 'payment_amount' => self::PRICE_IN[$country],
            'currency_code' => self::CURRENCY_OF[$country], 'is_paid' => 1,
            'additional_data' => json_encode([
                'customer_id' => $customer->id, 'is_guest' => 0, 'is_guest_in_order' => 0, 'address_id' => $address->id, 'billing_address_id' => $address->id,
                'order_note' => null, 'coupon_code' => null, 'payment_mode' => 'web', 'new_customer_id' => 0, PaymentStorefront::KEY => $country,
            ]),
        ];
        DB::table('payment_requests')->insert($payment + ['created_at' => now(), 'updated_at' => now()]);

        return $this->theOrderWrittenBy(country: $country, sale: static fn () => digital_payment_success($payment));
    }

    /** The admin panel's counter: one unit of the Saudi product. */
    private function sellAtTheCounter(string $type, ?int $handedOver = null): int
    {
        $cartId = 'walking-customer-' . random_int(100, 999);
        session([SessionKey::CURRENT_USER => $cartId, SessionKey::CART_NAME => [$cartId], $cartId => [[
            'id' => self::PRODUCT_OF['SA'], 'customerId' => 0, 'customerOnHold' => false, 'quantity' => 1, 'price' => self::PRICE_IN['SA'], 'name' => 'Paracetamol',
            'productType' => 'physical', 'image' => null, 'discount' => 0, 'variant' => '', 'variations' => [],
        ]]]);

        $this->signInAtTheTillOf(tillClass: POSOrderController::class, sellerId: 0);
        $request = Request::create('/pos/place-order', 'POST', array_filter([
            'amount' => self::PRICE_IN['SA'], 'paid_amount' => $handedOver, 'type' => $type, 'fulfillment' => 'instant',
        ], static fn (mixed $value): bool => $value !== null));

        return $this->theOrderWrittenBy(country: 'SA', sale: static fn () => app(POSOrderController::class)->placeOrder($request));
    }

    /** The office marks an order paid, as the order page does once the courier brought the cash. */
    private function markPaid(int $orderId): void
    {
        app(OrderController::class)->updatePaymentStatus(Request::create('/admin/orders/payment-status', 'POST', ['id' => $orderId, 'payment_status' => 'paid']));

        $this->assertSame('paid', DB::table('orders')->where('id', $orderId)->value('payment_status'));
    }

    /** What the order editor leaves on an order that was already paid ({@see \App\Traits\OrderEditManager::generateEditOrderSummary}): the difference, and nothing of the amount. */
    private function theOfficeEdits(int $orderId, int $due = 0, int $return = 0): void
    {
        DB::table('orders')->where('id', $orderId)->update(['edited_status' => 1, 'edit_due_amount' => $due, 'edit_return_amount' => $return]);
        DB::table('order_edit_histories')->insert([
            'u_id' => (string) Str::uuid(), 'order_id' => $orderId, 'edit_by' => 'admin', 'order_due_amount' => $due, 'order_due_payment_status' => $due > 0 ? 'unpaid' : '',
            'order_return_amount' => $return, 'order_return_payment_status' => $return > 0 ? 'pending' : '', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The office gives back what an edited order owes the customer, on the screen it does it on. */
    private function giveBack(int $orderId): void
    {
        $owed = DB::table('orders')->where('id', $orderId)->value('edit_return_amount');

        app(OrderController::class)->orderReturnAmountToCustomer(
            Request::create('/admin/orders/customer-return-amount', 'POST', [
                'order_id' => $orderId, 'amount' => $owed, 'order_return_payment_method' => 'wallet', 'order_return_payment_note' => 'returned by the office',
            ]),
            app(CustomerWalletService::class),
            app(OrderEditReturnAmountService::class),
            app(RefundClaims::class),
        );
    }

    /** The one order a sale wrote, and in the market it was made in. */
    private function theOrderWrittenBy(string $country, callable $sale): int
    {
        $before = DB::table('orders')->pluck('id');
        $sale();
        $written = DB::table('orders')->whereNotIn('id', $before)->get(['id', 'storefront_country']);

        $this->assertSame([$country], $written->pluck('storefront_country')->all(), "the sale in {$country} writes one order of that market");

        return (int) $written->sole()->id;
    }

    /** The admins, the grants, the sessions and the trail of the platform API, in a world that already has a shop. */
    private function buildTheTablesOfThePlatformApi(): void
    {
        Schema::create('admins', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->unsignedBigInteger('admin_role_id')->default(1);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        Schema::create('refund_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_details_id')->default(0);
            $table->unsignedBigInteger('customer_id')->default(0);
            $table->string('status');
            $table->decimal('amount', 40, 20)->default(0);
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('order_id')->default(0);
            $table->longText('refund_reason');
            $table->timestamps();
        });
        $this->runPlatformAdminMigrations();
        $this->runPlatformAdminPhaseTwoMigrations();
        $this->runPlatformAdminPhaseThreeMigrations();

        config(['gcc.platform_admin.enabled' => true, 'gcc.platform_admin.mfa.required' => false]);
    }
}
