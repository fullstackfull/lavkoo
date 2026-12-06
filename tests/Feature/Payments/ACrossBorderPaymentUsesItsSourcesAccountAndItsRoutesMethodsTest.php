<?php

namespace Tests\Feature\Payments;

use App\Services\Payments\PaymentMethodsOnTheRoute;
use App\Services\Storefront\StorefrontCatalog;
use App\Traits\OrderEditManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\TestCase;

/**
 * D2-V2: ONE cross-border payment through all three things the criterion names at once -- the source company's ACCOUNT, the source
 * market's CURRENCY, and only the METHODS its route allows.
 *
 * **Why one test and not three.** Each of the three had a suite of its own and the criterion stayed CODED for a reason its own card
 * stated plainly: "no test carries ONE cross-border payment through the account, the currency and the method together. The account and
 * currency halves are each proved for a payment of a market, not for a payment whose goods leave one country and arrive in another."
 * A payment of a Kuwaiti market is not a payment from Saudi Arabia into Kuwait, and the difference is the whole requirement.
 *
 * **And asking the question found a hole.** `PaymentMethodsOnTheRoute::refusalForOrder()` was written for exactly this -- a payment
 * started when the order already exists, judged on the route the ORDER records rather than on a cart that has been emptied -- and
 * NOTHING in `app/` or `Modules/` called it: every production caller asked `refusalForCheckout()`, which is the six checkouts that MAKE
 * an order. The surface that starts a payment for an order that exists is the order-edit DUE payment
 * ({@see OrderEditManager::payEditOrderDueByDigitalPayment()}), reached by eight controllers, and it asked the methods switch, the
 * gateway's currency and the confirmation register -- all three of `generate_link`'s guards -- and not the route. So a cross-border
 * order's due payment could be taken by the very gateway that order's FIRST payment was refused: the same money, over the same border,
 * by the method the route forbids. The call is now made, in this method's own refusal shape, and the first two cases here are the
 * measurement of it.
 *
 * Dormant twice over, which is the third case: the route switch ships off with an empty list and answers null before reading anything,
 * and a LOCAL order is never judged against the list even with the switch on -- every order this platform has taken is local, and a
 * deny-by-default list applied to local orders would refuse every payment there is.
 */
class ACrossBorderPaymentUsesItsSourcesAccountAndItsRoutesMethodsTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;

    /** The market the goods leave: the platform's own, so what is measured is today's shop selling outwards. */
    private const SOURCE = 'SA';

    /** The country they arrive in. */
    private const DESTINATION = 'KW';

    private const ORDER = 700;

    private const DUE = 25.0;

    /** A second gateway, so "only the methods its route allows" has something to refuse and something to allow. */
    private const OTHER_GATEWAY = 'stripe';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheCompanyAndAccountTables();
        $this->thePlatformPaymobRow();
        $this->theBrandingRowsThisPathReads();
        $this->theOrderAndItsLine();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();
        Schema::dropIfExists('order_details');
        Schema::dropIfExists('products');

        parent::tearDown();
    }

    /**
     * An order of ONE Saudi line going to Kuwait, as the order itself records it: the market on the product of its line and the country
     * in the address copy the order keeps. Both are what `refusalForOrder()` reads, and neither is a cart.
     */
    private function theOrderAndItsLine(): void
    {
        Schema::table('orders', static function (Blueprint $table): void {
            $table->text('shipping_address_data')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('edit_due_amount', 40, 20)->default(0);
        });
        DB::table('orders')->insert([
            'id' => self::ORDER,
            'shipping_address_data' => json_encode(['country' => self::DESTINATION]),
            'order_amount' => 100,
            'edit_due_amount' => self::DUE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::dropIfExists('products');
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string(StorefrontCatalog::COLUMN)->nullable();
            $table->string('fulfillment_provider')->nullable();
            $table->timestamps();
        });
        DB::table('products')->insert(['id' => 1, 'name' => 'A Saudi product', StorefrontCatalog::COLUMN => self::SOURCE]);

        Schema::dropIfExists('order_details');
        Schema::create('order_details', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->integer('qty')->default(1);
            $table->timestamps();
        });
        DB::table('order_details')->insert(['order_id' => self::ORDER, 'product_id' => 1, 'qty' => 1]);
    }

    /** The route list as an operator would fill it: this pair may be paid by one gateway and not by the other. */
    private function theRouteAllowsOnly(string $gateway): void
    {
        config([
            'gcc.payments.route_methods.enabled' => true,
            'gcc.payments.route_methods.routes' => [self::SOURCE . ':' . self::DESTINATION => [$gateway]],
        ]);
    }

    /** The due payment of the order, started the way the eight controllers start it. */
    private function theDuePaymentOf(string $gateway): array
    {
        $writer = new class {
            use OrderEditManager;
        };

        return $writer->payEditOrderDueByDigitalPayment(
            request: new Request(['payment_method' => $gateway, 'payment_platform' => 'web']),
            order: (array) DB::table('orders')->where('id', self::ORDER)->first(),
            customer: (array) DB::table('users')->where('id', 1)->first(),
        );
    }

    /**
     * The two branding rows the due-payment path reads on its way to the gateway.
     *
     * `getWebConfig('company_web_logo')['path']` is read without a guard, so a missing row is a TypeError rather than a logo nobody
     * sees -- the same shape as the `fav_icon` read of the admin layout that round 12 handed to the owner (owner-decisions item 15).
     * Unreachable on an installation, because the installer writes both rows; seeded here because this world is inferred.
     */
    private function theBrandingRowsThisPathReads(): void
    {
        DB::table('business_settings')->insert([
            ['type' => 'company_name', 'value' => 'Lavkoo', 'created_at' => now(), 'updated_at' => now()],
            ['type' => 'company_web_logo', 'value' => json_encode(['path' => 'logo.png', 'storage' => 'public']), 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function aCustomer(): void
    {
        DB::table('users')->insert([
            'id' => 1, 'f_name' => 'A', 'l_name' => 'Customer', 'email' => 'customer@example.invalid', 'phone' => '0500000000',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_due_payment_of_a_cross_border_order_is_refused_for_a_method_its_route_does_not_allow(): void
    {
        $this->aCustomer();
        $this->theRouteAllowsOnly(self::PAYMOB);

        $answer = $this->theDuePaymentOf(self::OTHER_GATEWAY);

        $this->assertFalse($answer['status'], 'the route does not allow this gateway from Saudi Arabia into Kuwait');
        $this->assertNull($answer['redirect_link'], 'and the customer is not handed to it');
        $this->assertSame('payment-method', $answer['refusal'] ?? null, 'named so the app answers 403 rather than signing the customer out');
        $this->assertSame(0, DB::table('payment_requests')->count(), 'nothing was written before the refusal');
    }

    public function test_the_same_payment_through_the_method_its_route_allows_names_the_sources_account_and_the_sources_currency(): void
    {
        $this->aCustomer();
        $this->theRouteAllowsOnly(self::PAYMOB);
        $saudi = $this->aCompanyIn(self::SOURCE);
        $destination = $this->aCompanyIn(self::DESTINATION);
        $saudiAccount = $this->anAccountFor(country: self::SOURCE, secrets: ['secret_key' => 'saudi-secret'], company: (int) $saudi->id);
        $destinationAccount = $this->anAccountFor(country: self::DESTINATION, secrets: ['secret_key' => 'kuwait-secret'], company: (int) $destination->id);
        $this->turnCompanyAccountsOn();

        $answer = $this->inStorefront(self::SOURCE, fn (): array => $this->theDuePaymentOf(self::PAYMOB));

        $this->assertTrue($answer['status'], 'the route allows this gateway: ' . ($answer['message'] ?? ''));
        $payment = DB::table('payment_requests')->firstOrFail();
        $record = $this->theRecordOf($payment);

        $this->assertSame(
            (int) $saudiAccount->id,
            $record?->accountId,
            'ONE payment, all three questions: the account is the SOURCE company\'s, the market the goods leave',
        );
        $this->assertNotSame((int) $destinationAccount->id, $record?->accountId, 'and never the destination\'s, which sells nothing here');
        $this->assertSame((int) $saudi->id, $record?->companyId);
        $this->assertSame(self::SOURCE, $record?->market);
        $this->assertSame('SAR', (string) $payment->currency_code, 'the currency is the source market\'s, not the country the parcel arrives in');
        $this->assertEqualsWithDelta(self::DUE, (float) $payment->payment_amount, 0.000001, 'and the amount is the due amount of the order');
    }

    public function test_a_local_order_is_paid_exactly_as_today_with_the_switch_on_and_with_it_off(): void
    {
        $this->aCustomer();
        DB::table('orders')->where('id', self::ORDER)->update(['shipping_address_data' => json_encode(['country' => self::SOURCE])]);

        // The switch ON, with a list that names no local route: a deny-by-default list applied to a local order would refuse every
        // payment the platform takes, and this is the case that says it does not.
        $this->theRouteAllowsOnly(self::PAYMOB);
        $this->assertTrue($this->theDuePaymentOf(self::OTHER_GATEWAY)['status'], 'a Saudi order to a Saudi address is not judged against the route list');

        DB::table('payment_requests')->delete();

        // And OFF, which is how it ships.
        config(['gcc.payments.route_methods.enabled' => false, 'gcc.payments.route_methods.routes' => []]);
        DB::table('orders')->where('id', self::ORDER)->update(['shipping_address_data' => json_encode(['country' => self::DESTINATION])]);

        $this->assertTrue(
            $this->theDuePaymentOf(self::OTHER_GATEWAY)['status'],
            'off by default: even the cross-border order is paid exactly as it is paid today',
        );
        $this->assertFalse(PaymentMethodsOnTheRoute::isAsked(), 'and the judge says so itself');
    }
}
