<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Doors\WaysToPayHere;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentRequest;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\Doors\OfferedWays;
use App\Services\Payments\Doors\StartAtTheDoor;
use App\Services\Payments\Engine\Data\ChosenWay;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class ThePaymentPageShowsWhatIsDecidedTest extends DoorsTestCase
{
    /** @return array<string, array{string, string}> */
    public static function markets(): array
    {
        return ['Egypt' => ['EG', 'EGP'], 'Syria' => ['SY', 'SYP'], 'the Emirates' => ['AE', 'AED'], 'a country nobody wrote down' => [self::NOWHERE, self::ITS_MONEY]];
    }

    #[DataProvider('markets')]
    public function test_the_ways_stand_in_the_order_of_the_answer_and_each_stands_once(string $market, string $currency): void
    {
        $this->engine->offers($market, self::ITS_GATEWAY)->offers($market, 'stripe', isDefault: true)->offers($market, self::ITS_GATEWAY);
        $this->theEngineIsThere();

        $this->assertSame([self::ITS_GATEWAY, 'stripe'], $this->offeredOnThePageOf($market));

        $asked = $this->engine->asked[0];
        $this->assertSame([$market, $currency, PaymentChannel::WEB], [$asked->market, $asked->currency, $asked->channel]);
        $this->assertMatchesRegularExpression('/^\d+\.\d+$/', (string) $asked->amount);
        $this->assertSame('stripe', $this->waysOnThePage($market)->chosenAtFirst());
    }

    public function test_no_way_to_pay_is_an_answer_and_no_other_list_fills_it(): void
    {
        $this->engine->offers('EG', 'stripe')->stopsOffering('EG');
        $this->theEngineIsThere();

        $this->assertSame([], $this->offeredOnThePageOf('EG'));
        $this->assertSame([], $this->waysOnThePage('EG')->ways);
    }

    public function test_a_market_where_nothing_is_chosen_the_new_way_keeps_its_list_and_is_never_decided(): void
    {
        $before = $this->offeredOnThePageOf('AE');
        $this->engine->offers('EG', self::ITS_GATEWAY);
        $this->theEngineIsThere();

        $this->assertSame($before, $this->offeredOnThePageOf('AE'));
        $this->assertSame([], $this->engine->asked);
    }

    public function test_the_engine_being_there_and_off_costs_no_question_to_the_database(): void
    {
        $this->shopIn('AE');
        $this->theGatewaysOfferedOnThePage(storefront: 'AE');
        $without = $this->questionsOfThePage();
        $this->theEngineIsThere();

        $this->assertSame($without, $this->questionsOfThePage());
    }

    public function test_cash_that_the_answer_leaves_out_is_not_on_the_page_and_a_way_it_does_not_know_is_left_alone(): void
    {
        $this->setSetting('cash_on_delivery', ['status' => 1]);
        $this->engine->offers('EG', 'stripe')->decidesOf('EG', 'cash');
        $this->theEngineIsThere();
        $this->shopIn('EG');
        $this->theGatewaysOfferedOnThePage(storefront: 'EG');
        $ways = $this->waysOnThePage('EG');

        $this->assertFalse($ways->allowsOwnWay('cash_on_delivery'));
        $this->assertTrue($ways->allowsOwnWay('wallet'));
        $this->assertSame(['stripe', 'wallet', 'offline_payment'], $ways->inOrder());
    }

    public function test_nothing_private_is_on_a_row_of_the_page(): void
    {
        $this->engine->offers('EG', self::ITS_GATEWAY);
        $this->theEngineIsThere();
        $this->offeredOnThePageOf('EG');

        $rows = json_encode($this->get(self::PAYMENT_PAGE . '?storefront=EG')->viewData('payment_gateways_list'));

        foreach ([MadeUpEngine::THE_OWNERS_ACCOUNT, 4321, 'a rule nobody', 'XTS', 'live_values', 'test_values'] as $private) {
            $this->assertStringNotContainsString((string) $private, $rows);
        }
    }

    public function test_a_start_with_a_way_that_is_gone_is_refused_and_nothing_is_written(): void
    {
        $this->buildPayments();
        $this->engine->offers('EG', 'stripe');
        $this->theEngineIsThere();
        $this->offeredOnThePageOf('EG');

        $this->start('EG', 'paytabs')->assertRedirect(route('checkout-payment'));

        $this->assertSame(0, PaymentRequest::query()->count());
    }

    public function test_a_start_for_a_sum_the_customer_did_not_see_is_refused(): void
    {
        $this->buildPayments();
        $this->engine->offers('EG', 'stripe');
        $this->theEngineIsThere();
        $this->offeredOnThePageOf('EG');

        $this->start('EG', 'stripe', [StartAtTheDoor::SEEN => 'AE:AED:1.00'])->assertRedirect(route('checkout-payment'));
        $this->assertSame(0, PaymentRequest::query()->count());
    }

    public function test_a_way_stands_by_its_own_name_and_says_nothing_of_the_gateway_behind_it(): void
    {
        $lender = new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu', integration: '5002');
        $this->engine->offers('EG', self::ITS_GATEWAY, way: new ChosenWay(kind: PaymentMethodKind::INSTAPAY, integration: '5001'))->offers('EG', 'stripe', way: $lender);
        $this->theEngineIsThere();

        $this->assertSame(['instapay', 'pay_later:valu'], $this->offeredOnThePageOf('EG'));
        $ways = $this->waysOnThePage('EG');
        $this->assertSame(['InstaPay', 'Valu'], array_column($ways->ways, 'title'));
        foreach (['5001', '5002', self::ITS_GATEWAY, 'stripe', 'The gateway behind it'] as $behind) {
            $this->assertStringNotContainsString($behind, json_encode([array_map(static fn ($way): array => $way->toTheApp(), $ways->ways), $ways->rows()]));
        }
    }

    public function test_a_number_nobody_can_cancel_says_so_before_it_is_chosen(): void
    {
        $this->engine->offers('EG', self::ITS_GATEWAY, way: new ChosenWay(kind: PaymentMethodKind::PAY_CODE), staysOpen: true)
            ->offers('EG', 'stripe', way: new ChosenWay(kind: PaymentMethodKind::INSTAPAY));
        $this->theEngineIsThere();

        $this->offeredOnThePageOf('EG');
        $ways = $this->waysOnThePage('EG');
        $says = translate('this_number_cannot_be_cancelled_so_you_cannot_pay_another_way_until_it_ends');

        $this->assertStringContainsString($says, $ways->meaningOf('pay_code'));
        $this->assertSame($ways->meaningOf('pay_code'), $ways->named('pay_code')->toTheApp()['text']);
        $this->assertStringNotContainsString($says, $ways->meaningOf('instapay'));
    }

    public function test_a_way_that_is_not_offered_starts_nothing(): void
    {
        $this->buildPayments();
        $this->engine->offers('EG', 'stripe', way: new ChosenWay(kind: PaymentMethodKind::INSTAPAY));
        $this->theEngineIsThere();
        $this->offeredOnThePageOf('EG');

        foreach (['stripe', 'pay_code', 'pay_later:valu', 'pay_later'] as $none) {
            $this->start('EG', $none)->assertRedirect(route('checkout-payment'));
        }
        $this->assertSame(0, PaymentRequest::query()->count());
    }

    public function test_the_start_is_judged_by_the_very_context_the_page_was_drawn_for(): void
    {
        $this->buildPayments();
        $this->engine->offers('EG', 'stripe');
        $this->theEngineIsThere();
        $this->offeredOnThePageOf('EG');
        $this->engine->asked = [];
        $this->get(self::PAYMENT_PAGE . '?storefront=EG')->assertOk();
        $this->start('EG', 'stripe');

        $this->assertEquals($this->engine->asked[0], $this->engine->asked[1]);
        $this->assertSame(DB::table('carts')->where('is_checked', 1)->distinct()->pluck('product_id')->map(intval(...))->all(), $this->engine->asked[0]->goods, 'a contract that closes some goods has to be told which ones are paid for');
        $this->assertNotEmpty($this->engine->asked[0]->goods);
        $this->assertSame('localhost', $this->engine->asked[0]->site);
    }

    public function test_a_basket_whose_payment_is_undecided_is_waited_for_and_not_paid_again(): void
    {
        $first = $this->aPaymentOfTheBasketOf('EG');
        $this->engine->offers('EG', 'stripe');
        $this->theEngineIsThere();
        $this->app->forgetScopedInstances();
        $this->engine->holds($first->id, PaymentState::UNKNOWN);

        $page = $this->get(self::PAYMENT_PAGE . '?storefront=EG')->assertOk();
        $this->assertTrue($page->viewData('isBasketBeingPaid'));
        $this->assertSame($first->id, $page->viewData('openPayment')->id);

        $this->start('EG', 'stripe');
        $this->assertSame(1, PaymentRequest::query()->count());

        $this->get(route('payment-fail', ['storefront' => 'EG']))->assertRedirect(route('payment-waiting', ['payment' => $first->id]));
        $this->getJson(route('payment-waiting.state', ['payment' => $first->id, 'storefront' => 'EG']))->assertExactJson(['state' => 'waiting']);

        $this->engine->holds($first->id, PaymentState::FAILED);
        $this->get(route('payment-waiting', ['payment' => $first->id, 'storefront' => 'EG']))->assertRedirect(route('payment-fail'));
        $this->assertFalse($this->get(self::PAYMENT_PAGE . '?storefront=EG')->viewData('isBasketBeingPaid'));
    }

    public function test_after_a_change_of_market_the_first_payment_goes_on_and_is_what_is_shown(): void
    {
        $first = $this->aPaymentOfTheBasketOf('EG');
        $this->engine->offers('EG', 'stripe')->offers('SY', 'stripe');
        $this->theEngineIsThere();
        $this->app->forgetScopedInstances();
        $this->engine->holds($first->id, PaymentState::SENT);

        // The basket of the other shop holds other lines.
        $kept = json_decode($first->additional_data, true);
        $kept[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS]['groups'][0]['cart_list'][0]['row']['id'] = 999;
        $first->update(['additional_data' => json_encode($kept)]);
        $this->shopIn('SY');
        $this->get(self::PAYMENT_PAGE . '?storefront=SY')->assertRedirect(route('checkout-details'));
        $address = $this->makeLegacyAddress((int) auth('customer')->id());
        $page = $this->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])->get(self::PAYMENT_PAGE . '?storefront=SY')->assertOk();

        $this->assertSame(['EG', 'EGP'], [$page->viewData('openPayment')->market, $page->viewData('openPayment')->currency]);
        $this->assertFalse($page->viewData('isBasketBeingPaid'));
    }

    public function test_the_payment_of_somebody_else_is_told_to_nobody(): void
    {
        $first = $this->aPaymentOfTheBasketOf('EG');
        $this->engine->offers('EG', 'stripe');
        $this->theEngineIsThere();
        $this->app->forgetScopedInstances();
        $this->engine->holds($first->id, PaymentState::COLLECTED);
        $first->update(['payer_id' => '4040']);

        $this->getJson(route('payment-waiting.state', ['payment' => $first->id]))->assertExactJson(['state' => null]);
    }

    public function test_a_customer_who_left_the_providers_page_sees_the_payment_and_may_choose_again(): void
    {
        $first = $this->aPaymentOfTheBasketOf('EG');
        $this->engine->offers('EG', 'stripe');
        $this->theEngineIsThere();
        $this->app->forgetScopedInstances();
        $this->engine->holds($first->id, PaymentState::WAITING);

        $page = $this->get(self::PAYMENT_PAGE . '?storefront=EG')->assertOk();

        $this->assertSame($first->id, $page->viewData('openPayment')->id);
        $this->assertFalse($page->viewData('isBasketBeingPaid'));
    }

    private function waysOnThePage(string $market): OfferedWays
    {
        return $this->get(self::PAYMENT_PAGE . '?storefront=' . $market)->assertOk()->viewData('waysHere');
    }

    private function questionsOfThePage(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(self::PAYMENT_PAGE . '?storefront=AE')->assertOk();

        return count(DB::getQueryLog());
    }

    /** @param array<string, string> $with */
    private function start(string $market, string $gateway, array $with = []): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->post(route('customer.web-payment-request', ['storefront' => $market]), ['payment_method' => $gateway, 'payment_platform' => 'web'] + $with);
    }

    /** Started as the website starts one, its lines kept with it. */
    private function aPaymentOfTheBasketOf(string $market): PaymentRequest
    {
        $this->buildPayments();
        $this->offeredOnThePageOf($market);
        $this->start($market, 'stripe');

        return PaymentRequest::query()->sole();
    }

    private function buildPayments(): void
    {
        $this->createPaymentRequestsTable();
    }

    public function test_nothing_is_worked_out_for_a_market_that_is_not_asked(): void
    {
        $nobodyAsks = fn (): PaymentContext => $this->fail('a market on its old settings is not asked, so nothing is read for it');
        $this->assertNull(app(WaysToPayHere::class)->of(market: 'EG', context: $nobodyAsks));

        $this->theEngineIsThere();
        $this->app->forgetScopedInstances();
        $this->assertNull(app(WaysToPayHere::class)->of(market: 'EG', context: $nobodyAsks));
        $this->assertNull(app(WaysToPayHere::class)->ofAnApp(request: request(), market: 'EG', contextOn: $nobodyAsks));
    }
}
