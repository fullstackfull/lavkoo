<?php

namespace Tests\Feature\Payments;

use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\HookOfASettledPayment;
use App\Services\Payments\PaymentFollowUps;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\BuildsTheFootOfALetter;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;

/**
 * No payment is lost: money a gateway took is settled without its customer, a paid payment gets the order it was made for, and what cannot be ordered
 * stands in the list of the administration while the customer is told, once.
 */
class APaymentNobodyCameBackFromIsFinishedTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use BuildsTheFootOfALetter;
    use DrivesTheWebsitesPaymentPage;
    use KeepsOrderDebugLogClean;
    use PaysAtAnHonestGateway {
        BuildsStorefrontMoneyWorld::inStorefront insteadof PaysAtAnHonestGateway;
    }

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->openTheGateways();
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();

        $this->customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $this->customer, country: 'SA', productId: 1);
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    public function test_a_payment_whose_customer_closed_the_page_is_settled_and_ordered_once(): void
    {
        $this->theCustomerPaysAndClosesThePage();

        $this->followUp();
        $this->assertSame(0, DB::table('orders')->count(), 'a customer may still be at the gateway');

        $this->travel(16)->minutes();
        $this->followUp();
        $this->travel(16)->minutes();
        $this->followUp();

        $this->assertTheOneOrderIsPaid();
        $this->assertSame([], $this->productsInTheCart());
        $this->assertSame(0, PaymentFollowUp::query()->openCases()->count());
    }

    public function test_a_dry_run_asks_and_writes_nothing(): void
    {
        $this->theCustomerPaysAndClosesThePage();
        $this->travel(16)->minutes();

        $this->artisan(FollowsUpPayments::COMMAND, ['--dry-run' => true])->assertSuccessful();

        $this->assertSame([0, 0, 0], [DB::table('orders')->count(), PaymentRequest::where('is_paid', 1)->count(), PaymentFollowUp::count()]);
    }

    public function test_nothing_is_asked_while_the_shop_has_switched_it_off(): void
    {
        $this->theCustomerPaysAndClosesThePage();
        $this->travel(16)->minutes();
        $this->setSetting(FollowsUpPayments::SWITCH, '0');
        Cache::flush();

        $this->followUp();

        $this->assertSame(0, PaymentRequest::where('is_paid', 1)->count());
    }

    public function test_a_payment_that_is_not_paid_is_asked_about_a_few_times_and_then_left(): void
    {
        $this->theCustomerPaysAndClosesThePage();
        // Kept with no attempt, a payment has nothing to be asked by: the answer is that nothing is known.
        PaymentRequest::query()->update(['additional_data' => json_encode(['customer_id' => 1, 'is_guest' => 0])]);

        for ($minutes = 0; $minutes < 9 * 1440; $minutes += 10) {
            $this->travel(10)->minutes();
            if ($minutes % 120 === 0 || $minutes < 200) {
                $this->followUp();
            }
        }

        $case = PaymentFollowUp::sole();
        $this->assertSame([PaymentFollowUp::ASKING, 9, null], [$case->state, $case->times_asked, $case->next_ask_at]);
        $this->assertSame(0, PaymentRequest::where('is_paid', 1)->count());
    }

    public function test_money_that_does_not_match_the_payment_settles_nothing_and_stands_in_the_list(): void
    {
        $this->theShopWritesLetters();
        $this->theGatewayTakesLessBy('25');
        $this->theCustomerPaysAndClosesThePage();
        $this->travel(16)->minutes();

        $this->followUp();

        $this->assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED], $this->theCase());
        $this->assertSame([0, 0], [DB::table('orders')->count(), PaymentRequest::where('is_paid', 1)->count()]);
        $this->assertSame([], $this->letters(), 'nothing is told of money nobody is sure of');
    }

    public function test_a_payment_whose_product_is_gone_stands_in_the_list_and_the_customer_is_told_once(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        DB::table('products')->where('id', 1)->delete();
        $this->theShopWritesLetters();

        $this->theCustomerPaysAt(self::PAYTABS, $start);
        $this->followUpFor(hours: 30);

        $this->assertSame([PaymentFollowUp::UNBUILT, PaidBasketCannotBeOrderedException::PRODUCT_GONE], $this->theCase());
        $this->assertSame(1, (int) PaymentRequest::query()->value('is_paid'), 'the money stays where it is');
        $letters = $this->letters();
        $this->assertCount(1, $letters);
        $this->assertStringContainsString('125.00 SAR', $letters[0]);
        $this->assertNotNull(PaymentFollowUp::sole()->customer_told_at);
    }

    public function test_a_basket_that_was_ordered_another_way_meanwhile_is_not_ordered_a_second_time(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->travel(1)->minutes();
        $this->asCustomer($this->customer)->withHeader('X-Storefront', 'SA')
            ->getJson('/api/v1/customer/order/place?address_id=' . $this->makeLegacyAddress(customerId: $this->customer->id)->id)
            ->assertOk();
        $this->assertSame(1, DB::table('orders')->count(), 'the customer paid cash for it');
        $this->theShopWritesLetters();

        $this->theCustomerPaysAt(self::PAYTABS, $start);
        $this->followUpFor(hours: 2);

        $this->assertSame([PaymentFollowUp::UNBUILT, PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY], $this->theCase());
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertCount(1, $this->letters());
    }

    public function test_two_payments_for_one_basket_make_one_order_and_the_second_stands_in_the_list(): void
    {
        $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk();
        $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk();
        foreach (PaymentRequest::query()->get() as $number => $payment) {
            $payment->update(['is_paid' => 1, 'transaction_id' => 'T-' . $number]);
            app(HookOfASettledPayment::class)->run(payment: $payment);
        }

        $this->assertSame(['T-0'], DB::table('orders')->pluck('transaction_ref')->all());
        $this->assertSame([PaymentFollowUp::UNBUILT, PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY], $this->theCase());
        $this->assertSame('T-1', PaymentFollowUp::query()->openCases()->sole()->payment->transaction_id);
    }

    public function test_an_order_that_broke_off_is_written_by_the_next_run_and_the_customer_is_not_bothered(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        Schema::rename('order_status_histories', 'away_for_a_moment');

        $this->theCustomerPaysAt(self::PAYTABS, $start);
        $this->assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::COULD_NOT_BE_WRITTEN], $this->theCase());
        $this->assertSame(0, DB::table('orders')->count());

        Schema::rename('away_for_a_moment', 'order_status_histories');
        $this->travel(11)->minutes();
        $this->followUp();

        $this->assertTheOneOrderIsPaid();
        $this->assertSame([PaymentFollowUp::CLOSED, null], [PaymentFollowUp::sole()->state, PaymentFollowUp::sole()->customer_told_at]);
    }

    public function test_an_order_that_keeps_breaking_off_is_tried_a_few_times_and_the_customer_is_told(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        Schema::rename('order_status_histories', 'away_for_good');
        $this->theShopWritesLetters();

        $this->theCustomerPaysAt(self::PAYTABS, $start);
        $this->followUpFor(hours: 48);

        $case = PaymentFollowUp::sole();
        $this->assertSame([6, null], [$case->build_attempts, $case->next_build_at]);
        $this->assertCount(1, $this->letters());
    }

    public function test_a_paid_payment_nobody_noticed_is_found_and_only_a_kept_basket_is_ordered(): void
    {
        $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk();
        $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk();
        [$withItsBasket, $without] = PaymentRequest::query()->get()->all();
        $kept = json_decode($without->additional_data, true);
        unset($kept[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS]);
        $without->update(['is_paid' => 1, 'transaction_id' => 'T-old', 'additional_data' => json_encode($kept)]);
        $withItsBasket->update(['is_paid' => 1, 'transaction_id' => 'T-new']);

        $this->travel(11)->minutes();
        $this->followUp();

        $this->assertSame(['T-new'], DB::table('orders')->pluck('transaction_ref')->all());
        $this->assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::BASKET_NOT_KEPT], $this->theCase());
        $this->assertSame($without->id, PaymentFollowUp::query()->openCases()->sole()->payment_id);
    }

    public function test_an_order_that_costs_more_than_was_paid_stands_in_the_list_until_the_rest_is_paid(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $kept = json_decode(PaymentRequest::query()->value('additional_data'), true);
        unset($kept[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS]);
        PaymentRequest::query()->update(['additional_data' => json_encode($kept)]);
        DB::table('carts')->update(['quantity' => 2]);

        $this->theCustomerPaysAt(self::PAYTABS, $start);
        $this->followUp();

        $case = PaymentFollowUp::sole();
        $this->assertSame([PaymentFollowUp::SHORT, 125.0, 225.0], [$case->state, $case->paid_amount, $case->ordered_amount]);
        $this->assertSame(DB::table('orders')->value('order_group_id'), $case->order_group_id);

        DB::table('orders')->update(['payment_status' => 'paid']);
        $this->followUp();
        $this->assertSame(PaymentFollowUp::CLOSED, PaymentFollowUp::sole()->state);
    }

    public function test_a_payment_that_kept_no_basket_is_settled_and_never_ordered_from_the_basket_of_today(): void
    {
        $this->theCustomerPaysAndClosesThePage();
        $this->thePaymentKeptNoBasket();
        $this->theCustomerFillsTheBasketWithSomethingElse();
        $this->theShopWritesLetters();
        $this->travel(5)->days();

        $this->followUp();

        $this->assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::BASKET_NOT_KEPT], $this->theCase());
        $this->assertSame([1, 'TST1'], [(int) PaymentRequest::sole()->is_paid, PaymentRequest::sole()->transaction_id], 'the money is recorded');
        $this->assertSame([0, 1], [DB::table('orders')->count(), DB::table('carts')->count()]);
        $this->assertCount(1, $this->letters(), 'the customer is told');
    }

    public function test_a_customer_who_opens_the_return_of_long_ago_gets_no_order_of_the_basket_of_today(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->thePaymentKeptNoBasket();
        $this->travel(2)->hours();
        $this->theCustomerFillsTheBasketWithSomethingElse();

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $this->assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::BASKET_NOT_KEPT], $this->theCase());
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_a_case_a_person_closed_stays_closed_while_its_order_still_costs_more(): void
    {
        $payment = $this->aPaymentOfLessThanItsOrderCosts();
        app(PaymentFollowUps::class)->close(case: PaymentFollowUp::sole(), by: 1, note: 'The rest came by transfer.');

        app(HookOfASettledPayment::class)->run(payment: $payment);
        $this->followUp();

        $this->assertSame([PaymentFollowUp::CLOSED, 'The rest came by transfer.'], [PaymentFollowUp::sole()->state, PaymentFollowUp::sole()->note]);
    }

    public function test_the_customer_of_an_order_that_costs_more_than_was_paid_is_told_once(): void
    {
        $this->aPaymentOfLessThanItsOrderCosts();
        $this->assertNull(PaymentFollowUp::sole()->customer_told_at, 'a shop that writes no letters has told nobody');
        $this->theShopWritesLetters();

        $this->followUp();
        $this->followUp();

        $this->assertCount(1, $this->letters());
    }

    public function test_money_beyond_what_the_order_costs_stands_in_the_list_until_a_person_closed_it(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->thePaymentKeptNoBasket();
        $this->theCustomerFillsTheBasketWithSomethingElse();

        $this->theCustomerPaysAt(self::PAYTABS, $start);
        $this->followUp();
        $this->followUp();

        $case = PaymentFollowUp::query()->openCases()->sole();
        $this->assertSame([PaymentFollowUp::OVER, 125.0, 85.0], [$case->state, $case->paid_amount, $case->ordered_amount]);
        $this->assertSame('paid', DB::table('orders')->sole()->payment_status);

        app(PaymentFollowUps::class)->close(case: $case, by: 1, note: 'Given back at the bank.');
        $this->followUp();
        $this->assertSame('Given back at the bank.', PaymentFollowUp::sole()->note);
    }

    public function test_an_order_that_was_made_smaller_later_is_not_called_overpaid(): void
    {
        $this->theCustomerPaysAt(self::PAYTABS, $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS));
        DB::table('orders')->update(['order_amount' => 60]);

        app(HookOfASettledPayment::class)->run(payment: PaymentRequest::sole());

        $this->assertSame(0, PaymentFollowUp::query()->openCases()->count());
    }

    public function test_a_case_beyond_the_first_hundred_finishes_itself_as_well(): void
    {
        $payment = $this->aPaymentOfLessThanItsOrderCosts();
        for ($number = 0; $number < 100; $number++) {
            PaymentFollowUp::query()->create(['payment_id' => 'gone-' . $number, 'state' => PaymentFollowUp::UNBUILT, 'updated_at' => now()->subDay()]);
        }
        DB::table('orders')->update(['payment_status' => 'paid']);

        $this->followUp();
        $this->travel(10)->minutes();
        $this->followUp();

        $this->assertSame(PaymentFollowUp::CLOSED, PaymentFollowUp::query()->where('payment_id', $payment->id)->sole()->state);
    }

    public function test_a_long_row_of_due_questions_does_not_hold_back_a_payment_nobody_asked_about(): void
    {
        $this->theCustomerPaysAndClosesThePage();
        $new = PaymentRequest::sole();
        foreach (['a', 'b', 'c', 'd'] as $old) {
            $waiting = $new->replicate();
            // Quietly, because the model gives a new payment a number of its own.
            $waiting->forceFill(['id' => 'old-' . $old, 'payment_method' => 'liqpay'])->saveQuietly();
            PaymentFollowUp::query()->create(['payment_id' => 'old-' . $old, 'state' => PaymentFollowUp::ASKING, 'next_ask_at' => now()]);
        }
        $this->travel(16)->minutes();

        $this->artisan(FollowsUpPayments::COMMAND, ['--limit' => 4])->assertSuccessful();

        $this->assertSame(1, (int) $new->refresh()->is_paid);
    }

    public function test_a_closed_case_is_not_opened_again(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        DB::table('products')->where('id', 1)->delete();
        $this->theCustomerPaysAt(self::PAYTABS, $start);

        app(PaymentFollowUps::class)->close(case: PaymentFollowUp::sole(), by: 1, note: 'The money went back at the bank.');
        $this->followUpFor(hours: 2);

        $this->assertSame([PaymentFollowUp::CLOSED, 'The money went back at the bank.'], [PaymentFollowUp::sole()->state, PaymentFollowUp::sole()->note]);
    }

    private function thePaymentKeptNoBasket(): void
    {
        foreach (PaymentRequest::query()->get() as $payment) {
            $kept = json_decode($payment->additional_data, true);
            unset($kept[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS]);
            DB::table('payment_requests')->where('id', $payment->id)->update(['additional_data' => json_encode($kept)]);
        }
    }

    private function theCustomerFillsTheBasketWithSomethingElse(): void
    {
        DB::table('products')->insert(['id' => 7, 'name' => 'Something else', 'slug' => 'something-else', 'unit_price' => 60] + (array) DB::table('products')->find(1));
        DB::table('carts')->update(['id' => 77, 'product_id' => 7, 'price' => 60]);
    }

    private function aPaymentOfLessThanItsOrderCosts(): PaymentRequest
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->thePaymentKeptNoBasket();
        DB::table('carts')->update(['quantity' => 2]);
        $this->theCustomerPaysAt(self::PAYTABS, $start);

        return PaymentRequest::sole();
    }

    private function theCustomerPaysAndClosesThePage(): void
    {
        $page = (string) $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk()->json('redirect_link');
        $this->flushHeaders();
        auth()->forgetGuards();
        $this->get($page)->assertRedirect();
    }

    /** From here on, so that the letters about an order itself, which these tests do not look at, are not written. */
    private function theShopWritesLetters(): void
    {
        $this->buildTheFootOfALetter();
        config(['mail.default' => 'array']);
        $this->setSetting('mail_config', json_encode(['status' => 1]));
        Cache::flush();
    }

    private function followUp(): void
    {
        $this->artisan(FollowsUpPayments::COMMAND)->assertSuccessful();
    }

    private function followUpFor(int $hours): void
    {
        for ($tenMinutes = 0; $tenMinutes < $hours * 6; $tenMinutes += 3) {
            $this->travel(30)->minutes();
            $this->followUp();
        }
    }

    /** @return array{string, string|null} the state and the reason of the one open case */
    private function theCase(): array
    {
        $case = PaymentFollowUp::query()->openCases()->sole();

        return [$case->state, $case->reason];
    }

    private function assertTheOneOrderIsPaid(): void
    {
        $order = DB::table('orders')->sole();
        $this->assertEquals([125.0, 'paid', 'confirmed'], [(float) $order->order_amount, $order->payment_status, $order->order_status]);
    }

    /** @return list<string> the letters that say a payment is being looked at, as they were written */
    private function letters(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()
            ->map(static fn ($sent): string => (string) $sent->getOriginalMessage()->getHtmlBody())
            ->filter(static fn (string $html): bool => str_contains($html, 'do not need to pay again'))
            ->values()->all();
    }
}
