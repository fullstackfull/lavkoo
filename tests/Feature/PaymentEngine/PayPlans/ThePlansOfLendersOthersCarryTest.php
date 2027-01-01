<?php

namespace Tests\Feature\PaymentEngine\PayPlans;

use App\Enums\Bnpl\LenderDecides;
use App\Enums\Bnpl\PlanUnit;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\LegalEntity;
use App\Models\PaymentAccountWay;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\PlanRhythm;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Routing\PlanMark;
use App\Services\Payments\PayPlans\Data\GoodsPriced;
use App\Services\Payments\PayPlans\Data\PlansShown;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\PlansDrawn;
use App\Services\Payments\PayPlans\PlansInWords;
use App\Services\Payments\PayPlans\PlansUnderAPrice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\FakeConnectorOfManyWays;
use Tests\Support\Payments\FakePlans;
use Tests\Support\Payments\FakePlansOfWays;
use Tests\Support\Payments\ShowsPayPlans;
use Tests\TestCase;

/** Three gateways of one Egyptian company that carry lenders and banks. No provider gave any figure here. */
class ThePlansOfLendersOthersCarryTest extends TestCase
{
    use BuildsPaymentEngineWorld;
    use ShowsPayPlans;

    private const CARRIERS = ['paymob_accept', 'kashier', 'fawrypay'];

    private const VALU = 'pay_later:valu';

    private const FORSA = 'pay_later:forsa';

    private const BANKS = 'bank_instalments';

    private const OF_ITS_OWN = 'quarters_trial';

    /** @var array<string, PaymentGatewayAccount> */
    private array $accounts = [];

    private LegalEntity $company;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->buildThePaymentEngineWorld();
        $this->installTheTablesOfThePlans();
        $this->travelTo('2027-02-10 09:00:00');
        View::addLocation(resource_path('themes/default'));
        $this->aCurrency(code: 'EGP', rate: 0.02);
        $ways = [PaymentMethodKind::PAY_LATER, PaymentMethodKind::BANK_INSTALMENTS];
        $this->connectors(...array_map(static fn (string $key): FakeConnectorOfManyWays => new FakeConnectorOfManyWays(['key' => $key, 'words' => $key, 'methods' => $ways]), [...self::CARRIERS, self::OF_ITS_OWN]));
        $this->company = $this->aCompanyIn('EG');
        foreach ([...self::CARRIERS, self::OF_ITS_OWN] as $gateway) {
            $this->accounts[$gateway] = $this->aMerchant(company: $this->company, country: 'EG', gateway: $gateway);
            $this->anAssignment(account: $this->accounts[$gateway], market: 'EG', company: $this->company, currency: 'EGP', instead: ['methods' => array_column($ways, 'value')]);
            $this->isOffered(market: 'EG', gateway: $gateway);
        }
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();

        parent::tearDown();
    }

    #[Test]
    public function one_lender_three_gateways_carry_stands_once_with_the_plans_that_differ(): void
    {
        array_map(fn (string $gateway) => $this->carries($gateway, self::VALU), self::CARRIERS);
        $this->marketShows('EG', [self::VALU => ['product' => true]]);
        $this->waysAreSaidBy(
            new FakePlansOfWays('paymob_accept', fn (PriceShown $price, ChosenWay $way): array => [$this->quarters('paymob_accept', $way)]),
            new FakePlansOfWays('kashier', fn (PriceShown $price, ChosenWay $way): array => [$this->quarters('kashier', $way), $this->sixMonths('kashier', $way)]),
        );

        $said = $this->said($this->under('2400'));

        $this->assertSame([self::VALU], $said['order']);
        $this->assertSame(['lender', false], [$said['providers'][0]['kind'], $said['providers'][0]['is_seen_when_paying']]);
        [$quarters, $sixMonths] = $said['providers'][0]['plans'];
        $this->assertSame(['600.00', 4, '2400.00', true, null], [$quarters['first']['value'], $quarters['payments'], $quarters['total']['value'], $quarters['are_alike'], $quarters['more_than_the_price']]);
        $this->assertSame(['480.00', 7, '2520.00', ['month', 1], '120.00', '120.00'], [
            $sixMonths['first']['value'], $sixMonths['payments'], $sixMonths['total']['value'], [$sixMonths['every']['unit'], $sixMonths['every']['count']],
            $sixMonths['more_than_the_price']['value'], $sixMonths['fees']['value'],
        ]);
        $this->assertSame(array_fill(0, 6, '340.00'), array_column($sixMonths['later'], 'value'));
        $this->assertStringStartsWith('7-', $sixMonths['promise'], 'the basket finds the length a customer chose by it');
    }

    #[Test]
    public function what_it_costs_more_is_said_once_on_the_page(): void
    {
        $this->carries('kashier', self::VALU);
        $this->marketShows('EG', [self::VALU => ['product' => true]]);
        $this->waysAreSaidBy(new FakePlansOfWays('kashier', fn (PriceShown $price, ChosenWay $way): array => [$this->sixMonths('kashier', $way)]));

        $plan = app(PlansDrawn::class)->of(shown: $this->under('2400'))['providers'][0]['plan'];
        $text = strip_tags($plan);

        $this->assertSame([1, 1, 1, 1], [substr_count($text, '2,520'), substr_count($text, '120'), substr_count($text, '480'), substr_count($text, '340')]);
        $this->assertStringNotContainsString('2,640', $text);
        $this->assertDoesNotMatchRegularExpression('/interest|0%|from /i', $text);
    }

    #[Test]
    public function a_last_payment_of_another_amount_is_named(): void
    {
        $this->carries('kashier', self::VALU);
        $this->marketShows('EG', [self::VALU => ['product' => true]]);
        $this->waysAreSaidBy(new FakePlansOfWays('kashier', fn (PriceShown $price, ChosenWay $way): array => [
            $this->planOf('kashier', $way, first: '250.00', later: ['250.00', '250.00', '250.01'], total: '1000.01', fees: '0'),
        ]));

        $plan = $this->said($this->under('1000.01'))['providers'][0]['plans'][0];

        $this->assertSame([false, false], [$plan['are_alike'], $plan['later_are_alike']]);
        $this->assertMatchesRegularExpression('/250\.00.*2\s?payments.*250\.00.*250\.01/u', $plan['line']);
    }

    #[Test]
    public function a_plan_is_handed_out_for_the_account_that_gave_it_and_for_this_amount_alone(): void
    {
        $this->carries('kashier', self::VALU);
        $this->marketShows('EG', [self::VALU => ['product' => true]]);
        $this->waysAreSaidBy(new FakePlansOfWays('kashier', fn (PriceShown $price, ChosenWay $way): array => [$this->quarters('kashier', $way)]));
        $asked = $this->asked('2400');
        $mark = $this->said($this->under('2400'))['providers'][0]['plans'][0]['chosen_by'];
        $read = fn (string $gateway, string $amount): ?string => app(PlanMark::class)->read(
            accountId: $this->accounts[$gateway]->id,
            context: $this->asked($amount)->context,
            way: new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu', plan: $mark),
        );

        $this->assertSame(['4', null, null], [$read('kashier', (string) $asked->context->amount), $read('paymob_accept', '2400'), $read('kashier', '2410')]);
    }

    #[Test]
    public function banks_stand_apart_and_after_the_companies_that_lend(): void
    {
        $this->carries('kashier', self::BANKS);
        $this->carries('kashier', self::FORSA);
        $this->carries('fawrypay', self::VALU);
        $this->marketShows('EG', [self::BANKS => ['product' => true], self::VALU => ['product' => true], self::FORSA => ['product' => true]], order: [self::BANKS, self::VALU, self::FORSA]);
        $this->waysAreSaidBy(new FakePlansOfWays('kashier', fn (PriceShown $price, ChosenWay $way): ?array => $way->kind === PaymentMethodKind::BANK_INSTALMENTS ? [$this->quarters('kashier', $way)] : null));

        $said = $this->said($this->under('2400'));

        $this->assertSame([self::VALU, self::FORSA, self::BANKS], $said['order']);
        $this->assertSame([self::VALU => 'lender', self::FORSA => 'lender', self::BANKS => 'bank'], array_replace(array_flip($said['order']), array_column($said['providers'], 'kind', 'key')));
    }

    #[Test]
    public function without_a_figure_the_name_stands_only_where_the_gateway_shows_the_plans_when_paying(): void
    {
        $this->carries('fawrypay', self::VALU);
        $this->carries('fawrypay', 'pay_later:halan');
        $this->marketShows('EG', [self::VALU => ['product' => true], 'pay_later:halan' => ['product' => true]]);

        $said = $this->said($this->under('2400'));

        $this->assertSame([self::VALU], $said['order'], 'No paper says that Fawry carries Halan.');
        $this->assertSame([[], null, true], [$said['providers'][0]['plans'], $said['providers'][0]['widget'], $said['providers'][0]['is_seen_when_paying']]);
        $this->assertDoesNotMatchRegularExpression('/\d/', strip_tags(app(PlansDrawn::class)->of(shown: $this->under('2400'))['providers'][0]['plan']));
    }

    #[Test]
    public function each_switch_of_the_engine_hides_it_and_one_that_only_hides_it_here_leaves_the_others(): void
    {
        array_map(fn (string $gateway) => $this->carries($gateway, self::VALU), ['kashier', 'fawrypay']);
        $this->marketShows('EG', [self::VALU => ['product' => true]]);
        $this->waysAreSaidBy(
            new FakePlansOfWays('kashier', fn (PriceShown $price, ChosenWay $way): array => [$this->quarters('kashier', $way)]),
            new FakePlansOfWays('fawrypay', fn (PriceShown $price, ChosenWay $way): array => [$this->sixMonths('fawrypay', $way)]),
        );
        $totals = fn (): array => collect($this->said($this->under('2400'))['providers'])->flatMap(static fn (array $one): array => $one['plans'])->pluck('total.value')->all();

        $this->assertSame(['2400.00', '2520.00'], $totals());
        $this->rowOfTheWay('kashier')->update(['shows' => false]);
        $this->assertSame(['2520.00'], $totals());
        $this->rowOfTheWay('fawrypay')->update(['min_amount' => '3000']);
        $this->assertSame([], $totals());
        $this->assertSame([], $this->said($this->under('2400', place: PriceShown::CART))['order'], 'Nobody opened the basket.');
    }

    #[Test]
    public function a_company_with_a_gateway_of_its_own_is_not_shown_again_through_another(): void
    {
        $this->carries('kashier', 'pay_later:quarters_trial');
        $this->marketShows('EG', [self::OF_ITS_OWN => ['product' => true], 'pay_later:quarters_trial' => ['product' => true]], order: [self::OF_ITS_OWN, 'pay_later:quarters_trial']);
        $this->plansComeFrom(new FakePlans(self::OF_ITS_OWN, fn () => $this->aPlan(self::OF_ITS_OWN, 'EGP', '1200', ['1200'])));
        $this->waysAreSaidBy(new FakePlansOfWays('kashier', fn (PriceShown $price, ChosenWay $way): array => [$this->quarters('kashier', $way)]));

        $this->assertSame([self::OF_ITS_OWN], $this->said($this->under('2400'))['order']);
    }

    #[Test]
    public function what_came_over_the_network_is_kept_whole_and_apart_by_lender_account_and_amount(): void
    {
        $this->carries('kashier', self::VALU);
        $this->carries('kashier', self::FORSA);
        $this->marketShows('EG', [self::VALU => ['product' => true], self::FORSA => ['product' => true]]);
        $source = new FakePlansOfWays('kashier', fn (PriceShown $price, ChosenWay $way): ?array => $price->amount === '2400' ? [$this->sixMonths('kashier', $way)] : null, asksTheProvider: true);
        $this->waysAreSaidBy($source);

        $this->assertSame([[self::FORSA, self::VALU], []], [collect($this->under('2400')->waiting)->sort()->values()->all(), $source->asked], 'A page asks nobody.');
        $first = $this->said($this->under('2400', only: self::VALU));
        $again = $this->said($this->under('2400', only: self::VALU));
        $this->assertSame([self::VALU], array_column($source->asked, 0));
        $this->assertSame($first['providers'], $again['providers']);
        $this->assertSame(['month', 1], [$again['providers'][0]['plans'][0]['every']['unit'], $again['providers'][0]['plans'][0]['every']['count']]);

        $this->under('2400', only: self::FORSA);
        $this->under('2500', only: self::VALU);
        $this->accounts['kashier']->forceFill(['updated_at' => now()->addMinute()])->save();
        $this->under('2400', only: self::VALU);
        $this->assertSame([self::VALU, self::FORSA, self::VALU, self::VALU], array_column($source->asked, 0));
    }

    #[Test]
    public function a_gateway_that_breaks_leaves_what_the_others_say(): void
    {
        $this->carries('kashier', self::VALU, ['priority' => 1]);
        $this->carries('fawrypay', self::VALU, ['priority' => 2]);
        $this->marketShows('EG', [self::VALU => ['product' => true]]);
        $this->waysAreSaidBy(
            new FakePlansOfWays('kashier', static fn () => throw new RuntimeException('a-made-up-key')),
            new FakePlansOfWays('fawrypay', fn (PriceShown $price, ChosenWay $way): array => [$this->quarters('fawrypay', $way)]),
        );

        $this->assertSame('2400.00', $this->said($this->under('2400'))['providers'][0]['plans'][0]['total']['value']);
    }

    #[Test]
    public function a_shop_that_published_nothing_shows_none_of_them(): void
    {
        $this->carries('kashier', self::VALU);

        $this->assertTrue($this->under('2400')->isEmpty());
        $this->assertFalse(app(PlansUnderAPrice::class)->mayStandAt(place: PriceShown::PRODUCT));
    }

    private function quarters(string $gateway, ChosenWay $way): ProviderPlan
    {
        return $this->planOf($gateway, $way, first: '600', later: ['600', '600', '600'], total: '2400', fees: '0');
    }

    private function sixMonths(string $gateway, ChosenWay $way): ProviderPlan
    {
        return $this->planOf($gateway, $way, first: '480', later: array_fill(0, 6, '340'), total: '2520', fees: '120');
    }

    /** @param list<string> $later */
    private function planOf(string $gateway, ChosenWay $way, string $first, array $later, string $total, ?string $fees): ProviderPlan
    {
        return new ProviderPlan(
            gateway: $gateway,
            product: 'trial',
            currency: 'EGP',
            first: new PlanPayment(amount: $first),
            later: array_map(static fn (string $amount): PlanPayment => new PlanPayment(amount: $amount), $later),
            total: $total,
            fees: $fees,
            validUntil: now()->addDay()->toDateTimeImmutable(),
            termsUrl: 'https://provider.example/terms',
            way: new ChosenWay(kind: $way->kind, programme: $way->programme, plan: (string) (1 + count($later))),
            every: new PlanRhythm(unit: PlanUnit::MONTH),
            decides: LenderDecides::WHILE_PAYING,
            accountId: $this->accounts[$gateway]->id,
            rules: 'v1',
        );
    }

    private function waysAreSaidBy(FakePlansOfWays ...$sources): void
    {
        foreach ($sources as $source) {
            $this->app->instance("ways.{$source->gateway()}", $source);
            $this->app->tag(["ways.{$source->gateway()}"], 'payments.way_plans');
        }
    }

    /** @param array<string, mixed> $instead */
    private function carries(string $gateway, string $way, array $instead = []): void
    {
        [$kind, $programme] = [...explode(':', $way), ''];
        PaymentAccountWay::query()->create([
            'account_id' => $this->accounts[$gateway]->id, 'market' => 'EG', 'company_id' => $this->company->id, 'currency' => 'EGP', 'kind' => $kind, 'programme' => $programme, 'plan' => '',
            'pays' => true, 'shows' => true, 'priority' => 10 * (1 + array_search($gateway, self::CARRIERS, true)), ...$instead,
        ]);
    }

    private function rowOfTheWay(string $gateway): PaymentAccountWay
    {
        return PaymentAccountWay::query()->where(['account_id' => $this->accounts[$gateway]->id, 'programme' => 'valu'])->sole();
    }

    private function asked(string $amount, string $place = PriceShown::PRODUCT): PriceAsked
    {
        return new PriceAsked(
            context: $this->aContext('EG', $this->company, 'EGP', $amount),
            orderCountry: 'EG',
            language: 'en',
            place: $place,
            goods: [new GoodsPriced(product: 5, categories: [7], seller: 0, isOnOffer: false)],
        );
    }

    private function under(string $amount, string $place = PriceShown::PRODUCT, ?string $only = null): PlansShown
    {
        return app(PlansUnderAPrice::class)->under(asked: $this->asked($amount, $place), only: $only);
    }

    /** @return array<string, mixed> */
    private function said(PlansShown $shown): array
    {
        return app(PlansInWords::class)->of(shown: $shown, withTheSign: false);
    }
}
