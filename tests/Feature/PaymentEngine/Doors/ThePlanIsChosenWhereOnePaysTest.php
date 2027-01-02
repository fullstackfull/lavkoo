<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Bnpl\PlanUnit;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\PlanRhythm;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Doors\StartAtTheDoor;
use App\Services\Payments\Engine\Data\ChosenWay;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakeConnectorOfManyWays;
use Tests\Support\Payments\FakePlansOfWays;

/** Two gateways carry one lender. Its plans stand where one pays, and the one that is chosen is the one its own gateway is asked for. No provider gave any figure here. */
class ThePlanIsChosenWhereOnePaysTest extends DrawnPaymentPageTestCase
{
    use BuildsPaymentEngineWorld;

    private const WAY = 'pay_later:valu';

    private const FIRST = 'trial_first';

    private const SECOND = 'trial_second';

    /** @var array<string, FakeConnector> */
    private array $gateways;

    /** @var array<string, PaymentGatewayAccount> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        PaymentAttempt::query()->delete();
        PaymentRequest::query()->delete();
        PaymentAccountWay::query()->delete();
        $this->gateways = array_map(
            static fn (string $key): FakeConnector => new FakeConnectorOfManyWays(['key' => $key, 'words' => $key, 'methods' => [PaymentMethodKind::PAY_LATER, PaymentMethodKind::INSTAPAY]]),
            [self::FIRST => self::FIRST, self::SECOND => self::SECOND],
        );
        $this->connectors(...array_values($this->gateways));
        foreach ([self::FIRST, self::SECOND] as $place => $gateway) {
            $this->accounts[$gateway] = $this->aMerchant(company: null, country: 'EG', gateway: $gateway, facts: []);
            $assignment = $this->anAssignment(account: $this->accounts[$gateway], market: 'EG', company: null, currency: 'EGP', instead: ['methods' => ['pay_later', 'instapay']]);
            $this->isOffered(market: 'EG', gateway: $gateway);
            foreach (['pay_later' => 'valu', 'instapay' => ''] as $kind => $programme) {
                PaymentAccountWay::query()->create([
                    ...$assignment->only(['account_id', 'market', 'company_id', 'currency']), 'kind' => $kind, 'programme' => $programme, 'plan' => '', 'pays' => true, 'shows' => true, 'priority' => 10 * (1 + $place),
                ]);
            }
        }
        $this->payingIn('EG', 'en');
    }

    public function test_a_way_whose_plans_nobody_can_say_stands_on_the_page_as_before(): void
    {
        $this->assertStringNotContainsString('data-lk-plans', $this->page()->getContent());
        $this->assertSame([false], $this->has([self::WAY]));
        $this->plansOnTheWebsite()->assertNoContent();

        $this->start()->assertRedirectContains('/pay/attempt/');
        $this->assertSame([self::FIRST, null], [PaymentAttempt::query()->sole()->gateway, PaymentAttempt::query()->sole()->plan]);
    }

    public function test_the_plans_stand_under_their_way_and_under_no_other_and_none_is_chosen(): void
    {
        $this->says(self::FIRST, [4, 6]);

        $page = $this->page()->getContent();
        $this->assertSame(1, substr_count($page, 'data-lk-plans'));
        $this->assertSame([true, false], $this->has([self::WAY, 'instapay']));

        $plans = $this->plansOnTheWebsite()->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
        $this->assertSame(2, substr_count($plans, 'name="' . StartAtTheDoor::PLAN . '"'));
        $this->assertSame(2, substr_count($plans, 'required'));
        $this->assertStringNotContainsString('checked', $plans);
        $this->assertStringNotContainsString(self::FIRST, $plans);
        $this->plansOnTheWebsite(way: 'instapay')->assertNoContent();
        $this->plansOnTheWebsite(way: 'pay_later:nobody')->assertNoContent();
    }

    public function test_the_plan_goes_to_the_gateway_that_gave_it_out_by_the_number_it_has_there(): void
    {
        $this->says(self::FIRST, [4]);
        $this->says(self::SECOND, [4, 6]);
        $plans = $this->plansToChoose();
        $this->assertSame([4, 6], array_column($plans, 'payments'), 'what both promise alike stands once');

        $this->gateways[self::SECOND]->plans = ['P6'];
        $this->start(plan: $plans[1]['chosen_by'])->assertRedirectContains('/pay/attempt/');
        $attempt = PaymentAttempt::query()->sole();
        $this->assertSame([self::SECOND, 'valu', 'P6'], [$attempt->gateway, $attempt->programme, $attempt->plan]);

        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]))->assertRedirect();
        $this->assertSame(PaymentState::WAITING, $attempt->refresh()->state);
        $this->assertSame('P6', $this->gateways[self::SECOND]->started[0]->route->way->plan);
        $this->assertSame(0, $this->gateways[self::FIRST]->provider->timesCalled('start'));
    }

    public function test_a_plan_of_another_sum_or_one_that_was_made_up_starts_nothing_and_says_so(): void
    {
        $this->says(self::FIRST, [4]);
        $plan = $this->plansToChoose()[0]['chosen_by'];

        $this->start(plan: $plan . 'x')->assertRedirect(route('checkout-payment'));
        $this->start(way: 'instapay', plan: $plan)->assertRedirect(route('checkout-payment'));
        $this->assertSame(0, PaymentAttempt::query()->count());

        DB::table('carts')->update(['quantity' => 3]);
        $this->assertNotSame($plan, $this->plansToChoose()[0]['chosen_by']);
        $this->start(plan: $plan)->assertRedirect(route('checkout-payment'));
        $this->assertSame(0, PaymentAttempt::query()->count());
    }

    public function test_plans_are_not_shown_for_a_sum_the_customer_does_not_see(): void
    {
        $this->says(self::FIRST, [4]);

        $this->plansOnTheWebsite(seen: 'EG:EGP:1.00')->assertNoContent();
        $this->plansOnTheWebsite(seen: $this->page()->viewData('waysHere')->seen())->assertOk();
    }

    public function test_a_plan_the_shop_switched_off_or_a_gateway_that_cannot_be_asked_again_shows_none(): void
    {
        $this->says(self::FIRST, [4, 6]);
        $row = PaymentAccountWay::query()->where(['account_id' => $this->accounts[self::FIRST]->id, 'kind' => 'pay_later'])->sole();
        PaymentAccountWay::query()->create([...$row->only(['account_id', 'market', 'company_id', 'currency', 'kind', 'programme', 'priority']), 'plan' => 'P6', 'pays' => false, 'shows' => false]);
        $this->assertSame([4], array_column($this->plansToChoose(), 'payments'));

        $this->connectors(new FakeConnector(['key' => self::FIRST, 'words' => self::FIRST, 'methods' => [PaymentMethodKind::PAY_LATER, PaymentMethodKind::INSTAPAY]]));
        $this->assertSame([], $this->plansToChoose());
    }

    public function test_the_app_is_given_the_same_plans_and_starts_with_one_of_them(): void
    {
        $this->says(self::FIRST, [4, 6]);
        $ask = fn (string $path, array $with = []): TestResponse => $this->app->forgetScopedInstances() ?? $this->withHeaders(['X-Platform' => 'android', 'Authorization' => 'Bearer of-this-customer'])
            ->json($path === '' ? 'GET' : 'POST', "/api/v1/payment-options{$path}?storefront=EG", $with);

        $options = $ask('')->assertOk()->json();
        $this->assertSame([true], array_column(array_filter($options['methods'], static fn (array $way): bool => $way['key_name'] === self::WAY), 'has_plans'));
        $plans = $ask('/plans', ['payment_method' => self::WAY, StartAtTheDoor::SEEN => $options['seen']])->assertOk()->json('plans');
        $this->assertSame([4, 6], array_column($plans, 'payments'));
        $this->assertSame([], $ask('/plans', ['payment_method' => 'instapay'])->assertOk()->json('plans'));
        $ask('/plans')->assertForbidden();

        $this->start(plan: $plans[0]['chosen_by']);
        $this->assertSame('P4', PaymentAttempt::query()->sole()->plan);
    }

    /** @param list<int> $payments */
    private function says(string $gateway, array $payments): void
    {
        $account = $this->accounts[$gateway];
        $plan = static function (PriceShown $price, ChosenWay $way, int $payments) use ($gateway, $account): ProviderPlan {
            $each = BigDecimal::of($price->amount)->dividedBy($payments, 2, RoundingMode::Up);

            return new ProviderPlan(
                gateway: $gateway,
                product: 'trial',
                currency: $price->currency,
                first: new PlanPayment(amount: (string) $each),
                later: array_fill(0, $payments - 1, new PlanPayment(amount: (string) $each)),
                total: (string) $each->multipliedBy($payments),
                fees: (string) $each->multipliedBy($payments)->minus($price->amount),
                way: new ChosenWay(kind: $way->kind, programme: $way->programme, plan: "P{$payments}"),
                every: new PlanRhythm(unit: PlanUnit::MONTH),
                accountId: $account->id,
            );
        };
        $this->app->instance("plans.$gateway", new FakePlansOfWays($gateway, static fn (PriceShown $price, ChosenWay $way): array => array_map(static fn (int $one): ProviderPlan => $plan($price, $way, $one), $payments)));
        $this->app->tag(["plans.$gateway"], 'payments.way_plans');
    }

    private function page(): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->get('/checkout-payment?storefront=EG')->assertOk();
    }

    /** @param list<string> $ways @return list<bool> */
    private function has(array $ways): array
    {
        $offered = $this->page()->viewData('waysHere');

        return array_map(static fn (string $way): bool => $offered->named($way)->toTheApp()['has_plans'] ?? false, $ways);
    }

    private function plansOnTheWebsite(string $way = self::WAY, ?string $seen = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->post('/checkout-payment/plans?storefront=EG', ['payment_method' => $way, StartAtTheDoor::SEEN => $seen]);
    }

    /** @return list<array<string, mixed>> as the page holds them */
    private function plansToChoose(): array
    {
        $plans = $this->plansOnTheWebsite();
        preg_match_all('/data-lk-promise="(\d+)-.*?value="([^"]+)"/s', (string) $plans->getContent(), $found, PREG_SET_ORDER);

        return array_map(static fn (array $one): array => ['payments' => (int) $one[1], 'chosen_by' => $one[2]], $found);
    }

    private function start(string $way = self::WAY, ?string $plan = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->post(route('customer.web-payment-request', ['storefront' => 'EG']), ['payment_method' => $way, 'payment_platform' => 'web', StartAtTheDoor::PLAN => $plan]);
    }
}
