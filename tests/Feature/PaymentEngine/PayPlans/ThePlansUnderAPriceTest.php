<?php

namespace Tests\Feature\PaymentEngine\PayPlans;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\LegalEntity;
use App\Models\PaymentAccountAssignment;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\WidgetDemand;
use App\Services\Payments\PayPlans\Data\GoodsPriced;
use App\Services\Payments\PayPlans\Data\PlansShown;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\PlansInWords;
use App\Services\Payments\PayPlans\PlansUnderAPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakePlans;
use Tests\Support\Payments\ShowsPayPlans;
use Tests\TestCase;

/** Who is shown under a price, and what. Every provider and every plan here is invented. */
class ThePlansUnderAPriceTest extends TestCase
{
    use BuildsPaymentEngineWorld;
    use ShowsPayPlans;

    private const QUARTERS = 'quarters_trial';

    private const OTHER = 'other_trial';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->buildThePaymentEngineWorld();
        $this->installTheTablesOfThePlans();
        $this->travelTo('2027-02-10 09:00:00');
        $this->connectors(...array_map(static fn (string $key): FakeConnector => new FakeConnector(['key' => $key, 'words' => $key, 'methods' => [PaymentMethodKind::PAY_LATER]]), [self::QUARTERS, self::OTHER]));
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();

        parent::tearDown();
    }

    #[Test]
    public function a_price_in_dinars_is_four_payments_that_come_to_it_again(): void
    {
        $this->collects(self::QUARTERS, 'KW', 'KWD', ['max_amount' => '40.000']);
        $this->marketShows('KW', [self::QUARTERS => ['product' => true]]);
        $this->aPaper(self::QUARTERS, 'KW', 'KWD');

        $plan = $this->said($this->under('KW', 'KWD', '24.000'))['providers'][0]['plans'][0];

        $this->assertSame(['24.000', '6.000', ['6.000', '6.000', '6.000'], 4], [$plan['total']['value'], $plan['first']['value'], array_column($plan['later'], 'value'), $plan['payments']]);
        $this->assertSame(['2027-03-10', '2027-04-10', '2027-05-10'], array_column($plan['later'], 'on'));
        $this->assertSame('month', $plan['every']['unit']);
    }

    #[Test]
    public function two_pieces_are_shown_only_while_the_provider_still_takes_the_amount(): void
    {
        $assignment = $this->collects(self::QUARTERS, 'KW', 'KWD', ['max_amount' => '50.000']);
        $this->marketShows('KW', [self::QUARTERS => ['product' => true]]);
        $this->aPaper(self::QUARTERS, 'KW', 'KWD');

        $this->assertSame('12.000', $this->said($this->under('KW', 'KWD', '48.000'))['providers'][0]['plans'][0]['first']['value']);

        $assignment->update(['max_amount' => '40.000']);
        $this->assertTrue($this->under('KW', 'KWD', '48.000')->isEmpty(), 'beyond the limit there is no figure');
        $this->assertFalse($this->under('KW', 'KWD', '24.000')->isEmpty());
    }

    #[Test]
    public function an_unequal_first_payment_is_shown_as_it_is_and_counted_once(): void
    {
        $this->collects(self::QUARTERS, 'KW', 'KWD');
        $this->marketShows('KW', [self::QUARTERS => ['product' => true]]);
        $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aPlan(self::QUARTERS, 'KWD', '9.000', ['5.000', '5.000', '5.000'], dates: ['2027-03-10', '2027-04-10', '2027-05-10'])));

        $plan = $this->said($this->under('KW', 'KWD', '24.000'))['providers'][0]['plans'][0];

        $this->assertSame(['9.000', 4, '24.000', false, true], [$plan['first']['value'], $plan['payments'], $plan['total']['value'], $plan['are_alike'], $plan['later_are_alike']]);
        $this->assertStringContainsString('9.000', $plan['line']);
        $this->assertStringContainsString('5.000', $plan['line']);
        $this->assertStringNotContainsString('6.000', json_encode($plan));
    }

    /** @return array<string, array{string, string, string, list<string>, ?string, ?string, bool}> price, currency, first, later, total, fees, whether it may be shown */
    public static function plansOfAProvider(): array
    {
        return [
            'whole fils' => ['10.005', 'KWD', '2.505', ['2.500', '2.500', '2.500'], null, '0', true],
            'finer than a fils' => ['10.005', 'KWD', '2.50125', ['2.50125', '2.50125', '2.50125'], null, '0', false],
            'finer than a halala' => ['100.00', 'SAR', '33.334', ['33.333', '33.333'], null, '0', false],
            'whole halalas' => ['100.00', 'SAR', '33.34', ['33.33', '33.33'], null, '0', true],
            'less than the price' => ['100.00', 'SAR', '25.00', ['25.00', '25.00'], null, '0', false],
            'more than the price and no word of it' => ['100.00', 'SAR', '27.00', ['26.00', '26.00', '26.00'], null, null, true],
            'more than the price and called free' => ['100.00', 'SAR', '27.00', ['26.00', '26.00', '26.00'], null, '0', false],
            'with its fees' => ['100.00', 'SAR', '30.00', ['25.00', '25.00', '25.00'], null, '5.00', true],
            'a payment of nothing' => ['100.00', 'SAR', '0', ['50.00', '50.00'], null, '0', false],
        ];
    }

    /** @param list<string> $later */
    #[Test]
    #[DataProvider('plansOfAProvider')]
    public function a_plan_that_does_not_add_up_or_is_finer_than_its_coins_is_left_out_and_never_rounded(string $price, string $currency, string $first, array $later, ?string $total, ?string $fees, bool $isShown): void
    {
        $market = $currency === 'KWD' ? 'KW' : 'SA';
        $this->collects(self::QUARTERS, $market, $currency);
        $this->marketShows($market, [self::QUARTERS => ['product' => true]]);
        $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aPlan(self::QUARTERS, $currency, $first, $later, $total, $fees)));

        $shown = $this->under($market, $currency, $price);

        $this->assertSame($isShown, !$shown->isEmpty());
        if ($isShown) {
            $plan = $this->said($shown)['providers'][0]['plans'][0];
            $rows = array_map(static fn (string $amount): int => (int) str_replace('.', '', $amount), [$plan['first']['value'], ...array_column($plan['later'], 'value')]);
            $this->assertSame((int) str_replace('.', '', $plan['total']['value']), array_sum($rows));
        }
    }

    #[Test]
    public function a_period_and_the_absence_of_fees_are_said_only_where_they_are_known(): void
    {
        $this->collects(self::QUARTERS, 'SA', 'SAR');
        $this->marketShows('SA', [self::QUARTERS => ['product' => true]]);
        $dates = ['none' => [], 'weeks' => ['2027-02-24', '2027-03-10'], 'uneven' => ['2027-02-20', '2027-03-10'], 'months' => ['2027-03-10', '2027-04-10']];
        $said = [];
        foreach ($dates as $name => $days) {
            $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aPlan(self::QUARTERS, 'SAR', '40.00', ['30.00', '30.00'], fees: $name === 'none' ? null : '0', dates: $days)));
            $said[$name] = $this->said($this->under('SA', 'SAR', '100.00'))['providers'][0]['plans'][0];
        }

        $this->assertSame([null, ['week', 2], null, ['month', 1]], array_map(static fn (array $plan): ?array => $plan['every'] === null ? null : [$plan['every']['unit'], $plan['every']['count']], array_values($said)));
        $this->assertNull($said['none']['fees']);
        $this->assertNotSame($said['none']['fees_words'], $said['months']['fees_words']);
    }

    #[Test]
    public function a_shop_that_switched_nothing_on_asks_no_engine_and_no_provider(): void
    {
        $this->collects(self::QUARTERS, 'SA', 'SAR');
        $source = new FakePlans(self::QUARTERS, fn () => $this->aPlan(self::QUARTERS, 'SAR', '50.00', ['50.00']));
        $this->plansComeFrom($source);
        $plans = app(PlansUnderAPrice::class);
        DB::enableQueryLog();

        $this->assertFalse($plans->mayStandAt(PriceShown::PRODUCT));
        $this->assertTrue($this->under('SA', 'SAR', '100.00')->isEmpty());
        $this->assertSame([], $source->asked);
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => str_contains($query, 'payment_')), 'the engine was not asked');
    }

    #[Test]
    public function stopping_the_gateway_takes_its_plan_away_and_hiding_the_plan_leaves_the_gateway(): void
    {
        $assignment = $this->collects(self::QUARTERS, 'SA', 'SAR');
        $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aPlan(self::QUARTERS, 'SAR', '50.00', ['50.00'])));
        $this->marketShows('SA', [self::QUARTERS => ['product' => true]]);
        $this->assertFalse($this->under('SA', 'SAR', '100.00')->isEmpty());

        $this->marketShows('SA', [self::QUARTERS => ['product' => false]]);
        $this->assertTrue($this->under('SA', 'SAR', '100.00')->isEmpty());
        $this->assertContains(self::QUARTERS, $this->offered($this->decide($this->aContext('SA', (int) $assignment->company_id, 'SAR'))));

        $this->marketShows('SA', [self::QUARTERS => ['product' => true]]);
        $assignment->update(['is_on' => false]);
        $this->assertTrue($this->under('SA', 'SAR', '100.00')->isEmpty());
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function conditionsOfTheShop(): array
    {
        return [
            'none' => [[], true],
            'its category' => [['only' => ['categories' => [7]]], true],
            'another category' => [['only' => ['categories' => [8]]], false],
            'not this category' => [['never' => ['categories' => [7]]], false],
            'not this product' => [['never' => ['products' => [5]]], false],
            'another seller' => [['only' => ['sellers' => [3]]], false],
            'only on offer' => [['offers' => 'only'], false],
            'never on offer' => [['offers' => 'never'], true],
            'from more' => [['min' => '100.01'], false],
            'up to this' => [['max' => '100.00'], true],
            'not yet' => [['from' => '2027-02-11'], false],
            'the last day' => [['until' => '2027-02-10'], true],
        ];
    }

    /** @param array<string, mixed> $conditions */
    #[Test]
    #[DataProvider('conditionsOfTheShop')]
    public function the_conditions_of_the_shop_take_away(array $conditions, bool $isShown): void
    {
        $this->collects(self::QUARTERS, 'SA', 'SAR');
        $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aPlan(self::QUARTERS, 'SAR', '50.00', ['50.00'])));
        $this->marketShows('SA', [self::QUARTERS => ['product' => true, ...$conditions]]);

        $this->assertSame($isShown, !$this->under('SA', 'SAR', '100.00')->isEmpty());
    }

    #[Test]
    public function no_condition_of_the_shop_widens_what_the_contract_allows(): void
    {
        $this->collects(self::QUARTERS, 'SA', 'SAR', ['max_amount' => '90.00']);
        $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aPlan(self::QUARTERS, 'SAR', '50.00', ['50.00'])));
        $this->marketShows('SA', [self::QUARTERS => ['product' => true, 'max' => '100000.00', 'only' => ['products' => [5]]]]);

        $this->assertTrue($this->under('SA', 'SAR', '100.00')->isEmpty());
    }

    #[Test]
    public function a_widget_the_contract_demands_stays_beyond_the_limit_and_shows_no_figure_of_ours(): void
    {
        $assignment = $this->collects(self::QUARTERS, 'SA', 'SAR', ['max_amount' => '90.00']);
        $this->marketShows('SA', [self::QUARTERS => ['product' => true, 'cart' => true]]);
        $demand = new WidgetDemand(words: 'trial', source: 'https://provider.example/contract', readOn: '2027-01-01');
        $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aWidget(self::QUARTERS), demand: $demand));

        $this->assertNotNull($this->said($this->under('SA', 'SAR', '100.00'))['providers'][0]['widget']);
        $this->assertTrue($this->under('SA', 'SAR', '100.00', place: PriceShown::CART)->isEmpty(), 'it is demanded beside a product only');

        $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aPlan(self::QUARTERS, 'SAR', '50.00', ['50.00']), demand: $demand));
        $this->assertTrue($this->under('SA', 'SAR', '100.00')->isEmpty(), 'a figure beyond the limit would be a promise');

        $this->plansComeFrom(new FakePlans(self::QUARTERS, fn () => $this->aWidget(self::QUARTERS), demand: $demand));
        $assignment->update(['is_on' => false]);
        $this->assertTrue($this->under('SA', 'SAR', '100.00')->isEmpty(), 'a gateway that is off promises nothing');
    }

    #[Test]
    public function one_provider_that_breaks_leaves_the_others_and_says_nothing_of_what_was_sent(): void
    {
        $this->collects(self::QUARTERS, 'SA', 'SAR');
        $this->collects(self::OTHER, 'SA', 'SAR');
        $this->marketShows('SA', [self::QUARTERS => ['product' => true], self::OTHER => ['product' => true]], order: [self::QUARTERS, self::OTHER]);
        $this->plansComeFrom(
            new FakePlans(self::QUARTERS, static fn () => throw new RuntimeException('a-made-up-key')),
            new FakePlans(self::OTHER, fn () => $this->aPlan(self::OTHER, 'SAR', '50.00', ['50.00'])),
        );

        $this->assertSame([self::OTHER], $this->said($this->under('SA', 'SAR', '100.00'))['order']);
    }

    #[Test]
    public function a_provider_that_has_to_be_asked_is_asked_by_itself_and_once_a_minute_for_the_same_price(): void
    {
        $this->collects(self::QUARTERS, 'SA', 'SAR');
        $this->collects(self::OTHER, 'SA', 'SAR');
        $this->marketShows('SA', [self::QUARTERS => ['product' => true], self::OTHER => ['product' => true]], order: [self::OTHER, self::QUARTERS]);
        $slow = new FakePlans(self::QUARTERS, fn (PriceShown $price) => $this->aPlan(self::QUARTERS, 'SAR', $price->amount, []), asksTheProvider: true);
        $this->plansComeFrom($slow, new FakePlans(self::OTHER, fn () => $this->aPlan(self::OTHER, 'SAR', '50.00', ['50.00'])));

        $shown = $this->under('SA', 'SAR', '100.00');
        $this->assertSame([[self::QUARTERS], [self::OTHER, self::QUARTERS], []], [$shown->waiting, $shown->order, $slow->asked]);

        $this->under('SA', 'SAR', '100.00', only: self::QUARTERS);
        $again = $this->under('SA', 'SAR', '100.00', only: self::QUARTERS);
        $this->assertSame('100.00', $again->plans[0]->plans[0]->total);
        $this->assertCount(1, $slow->asked);

        $this->under('SA', 'SAR', '101.00', only: self::QUARTERS);
        $this->marketShows('SA', [self::QUARTERS => ['product' => true]]);
        $this->under('SA', 'SAR', '100.00', only: self::QUARTERS);
        $this->assertCount(3, $slow->asked, 'another price and another version of the settings are asked about anew');

        $this->travel(61)->seconds();
        $this->under('SA', 'SAR', '100.00', only: self::QUARTERS);
        $this->assertCount(4, $slow->asked);
    }

    #[Test]
    public function a_table_counts_only_while_it_is_approved_valid_and_divides_as_it_says(): void
    {
        $this->collects(self::QUARTERS, 'SA', 'SAR');
        $this->marketShows('SA', [self::QUARTERS => ['product' => true]]);
        $paper = $this->aPaper(self::QUARTERS, 'SA', 'SAR', ['payments' => 3], isApproved: false);
        $this->assertTrue($this->under('SA', 'SAR', '99.00')->isEmpty(), 'nobody approved it');

        $paper->forceFill(['approved_by' => 2, 'approved_at' => now()])->save();
        $this->assertSame('33.00', $this->said($this->under('SA', 'SAR', '99.00'))['providers'][0]['plans'][0]['first']['value']);
        $this->assertTrue($this->under('SA', 'SAR', '100.00')->isEmpty(), 'it does not say who pays the last halala');

        $paper->update(['remainder' => 'last']);
        $plan = $this->said($this->under('SA', 'SAR', '100.00'))['providers'][0]['plans'][0];
        $this->assertSame(['33.33', '33.33', '33.34'], [$plan['first']['value'], ...array_column($plan['later'], 'value')]);

        $paper->update(['payments' => 4, 'first_share' => '37.5']);
        $plan = $this->said($this->under('SA', 'SAR', '24.00'))['providers'][0]['plans'][0];
        $this->assertSame(['9.00', '5.00', '5.00', '5.00'], [$plan['first']['value'], ...array_column($plan['later'], 'value')]);

        $paper->update(['valid_until' => '2027-02-09']);
        $this->assertTrue($this->under('SA', 'SAR', '24.00')->isEmpty(), 'it ran out yesterday');
    }

    private function collects(string $gateway, string $market, string $currency, array $instead = []): PaymentAccountAssignment
    {
        $company = LegalEntity::query()->where('country', $market)->first() ?? $this->aCompanyIn($market);
        $account = $this->aMerchant(company: $company, country: $market, gateway: $gateway);
        $this->isOffered(market: $market, gateway: $gateway);

        return $this->anAssignment(account: $account, market: $market, company: $company, currency: $currency, instead: ['methods' => [PaymentMethodKind::PAY_LATER->value], ...$instead]);
    }

    private function under(string $market, string $currency, string $amount, string $place = PriceShown::PRODUCT, ?string $only = null): PlansShown
    {
        $company = (int) LegalEntity::query()->where('country', $market)->value('id');

        return app(PlansUnderAPrice::class)->under(asked: new PriceAsked(
            context: $this->aContext($market, $company, $currency, $amount),
            orderCountry: $market,
            language: 'en',
            place: $place,
            goods: [new GoodsPriced(product: 5, categories: [7], seller: 0, isOnOffer: false)],
        ), only: $only);
    }

    /** @return array<string, mixed> */
    private function said(PlansShown $shown): array
    {
        return app(PlansInWords::class)->of(shown: $shown, withTheSign: false);
    }
}
