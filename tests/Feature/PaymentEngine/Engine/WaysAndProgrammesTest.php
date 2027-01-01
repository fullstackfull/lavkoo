<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\WhyThisAccount;
use App\Exceptions\PaymentSettingsRefusedException;
use App\Models\LegalEntity;
use App\Models\PaymentAccountWay;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettingsVersion;
use App\Models\PaymentWayPlace;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\TriesSettings;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingExclusion;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Routing\PlanMark;
use App\Services\Payments\Engine\Settings\SettingsDifference;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsProblem;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakeConnectorOfManyWays;

/** Three invented gateways of one shop whose accounts are divided into ways and programmes. */
final class WaysAndProgrammesTest extends PaymentEngineTestCase
{
    private const GATEWAYS = ['first_pay', 'second_pay', 'third_pay'];

    private const WAYS = ['card', 'instapay', 'pay_later', 'bank_instalments', 'hosted_page', 'pay_code'];

    private LegalEntity $company;

    /** @var array<string, PaymentGatewayAccount> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->aCurrency(code: 'EGP', rate: 0.08);
        $this->connect();
        $this->company = $this->aCompanyIn('EG');
        foreach (self::GATEWAYS as $gateway) {
            $this->accounts[$gateway] = $this->aMerchant(company: $this->company, country: 'EG', gateway: $gateway);
            $this->anAssignment($this->accounts[$gateway], 'EG', $this->company, 'EGP', ['methods' => self::WAYS]);
            $this->isOffered('EG', $gateway);
        }
    }

    public function test_an_account_nobody_divided_opens_its_ways_as_before_and_no_programme(): void
    {
        $decision = $this->decide($this->context());

        self::assertSame(self::GATEWAYS, $this->offered($decision));
        self::assertSame([null, false, true], [$decision->offers[0]->way, $decision->offers[0]->asksForAWay, $decision->offers[0]->isShown]);
        self::assertEquals($decision, $this->lists()->list($this->context()), 'Nothing is divided, so the list is the choice.');
        self::assertSame(self::GATEWAYS, $this->offered($this->decide($this->context('instapay'))));
        self::assertSame(['programme_off'], array_unique(array_values($this->reasons($this->decide($this->context('pay_later:valu'))))));
        self::assertSame(['method'], array_unique(array_values($this->reasons($this->decide($this->context('apple_pay'))))));
    }

    public function test_a_programme_three_accounts_carry_is_one_entry_with_one_account(): void
    {
        foreach ([30, 10, 20] as $at => $priority) {
            $this->carries(self::GATEWAYS[$at], 'pay_later', 'valu', ['priority' => $priority, 'integration' => "number-$priority"]);
        }

        $list = $this->lists()->list($this->context());

        self::assertSame(['pay_later:valu'], $this->names($list));
        self::assertSame(['second_pay', $this->accounts['second_pay']->id, 'number-10', WhyThisAccount::SMALLER_PRIORITY->value], [
            $list->offers[0]->gateway, $list->offers[0]->accountId, $list->offers[0]->way->integration, $list->offers[0]->because,
        ]);
        $outranked = array_filter($list->excluded, static fn (RoutingExclusion $one): bool => $one->reason === ExclusionReason::OUTRANKED);
        self::assertSame([['third_pay', 'pay_later:valu'], ['first_pay', 'pay_later:valu']], array_map(static fn (RoutingExclusion $one): array => [$one->gateway, $one->way], array_values($outranked)));
        self::assertSame(['second_pay', 'third_pay', 'first_pay'], $this->offered($this->decide($this->context('pay_later:valu'))), 'All that carry it, for plans that differ.');

        $this->accounts['second_pay']->forceFill(['status' => false])->save();
        self::assertSame('third_pay', $this->lists()->list($this->context())->offers[0]->gateway);
        self::assertSame('third_pay', $this->lists()->find($this->context(), 'pay_later:valu')->gateway);
        self::assertNull($this->lists()->find($this->context(), 'pay_later:forsa'));
    }

    public function test_where_the_customer_finds_a_way_changes_no_account_and_the_other_way_round(): void
    {
        $this->carries('first_pay', 'pay_later', 'valu', ['priority' => 2]);
        $this->carries('second_pay', 'pay_later', 'valu', ['priority' => 1]);
        $this->carries('first_pay', 'instapay');
        PaymentWayPlace::query()->create(['market' => '', 'kind' => 'pay_later', 'programme' => 'valu', 'position' => 9]);
        PaymentWayPlace::query()->create(['market' => '', 'kind' => 'instapay', 'position' => 1]);
        $takes = fn (): array => array_map(static fn (RoutingOffer $one): array => [$one->name(), $one->gateway], array_slice($this->lists()->list($this->context())->offers, 0, 2));

        self::assertSame([['instapay', 'first_pay'], ['pay_later:valu', 'second_pay']], $takes());

        PaymentWayPlace::query()->create(['market' => 'EG', 'kind' => 'pay_later', 'programme' => 'valu', 'position' => 0]);
        self::assertSame([['pay_later:valu', 'second_pay'], ['instapay', 'first_pay']], $takes(), 'The word of the market comes before the one for all.');

        PaymentAccountWay::query()->where(['account_id' => $this->accounts['first_pay']->id, 'programme' => 'valu'])->update(['priority' => 0]);
        self::assertSame([['pay_later:valu', 'first_pay'], ['instapay', 'first_pay']], $takes());
    }

    public function test_each_step_switches_off_what_is_below_it_and_nothing_else(): void
    {
        $this->carries('first_pay', 'pay_later', 'valu');
        $this->carries('first_pay', 'pay_later', 'forsa');
        $this->carries('first_pay', 'bank_instalments');
        $this->carries('first_pay', 'bank_instalments', 'bank_x', ['pays' => false]);
        $asked = fn (string $way): ?string => $this->reasons($this->decide($this->context($way, gateway: 'first_pay')))[$this->accounts['first_pay']->id] ?? null;

        self::assertSame([null, null, null, 'programme_off', 'way_off', 'way_off', 'programme_off'], array_map($asked, [
            'pay_later:valu', 'pay_later:forsa', 'bank_instalments:bank_y', 'bank_instalments:bank_x', 'card', 'pay_later', 'pay_later:halan',
        ]));
        self::assertSame(['pay_later:valu', 'pay_later:forsa', 'bank_instalments'], array_slice($this->namesOf('first_pay'), 0, 3));

        $this->carries('first_pay', 'pay_later', '', ['pays' => false]);
        self::assertSame(['way_off', 'way_off', null], array_map($asked, ['pay_later:valu', 'pay_later:forsa', 'bank_instalments']));
        self::assertSame(['bank_instalments'], $this->namesOf('first_pay'));
    }

    public function test_an_amount_outside_the_programme_hides_it_alone_and_says_why(): void
    {
        $this->carries('first_pay', 'pay_later', 'valu', ['min_amount' => 500, 'max_amount' => 1000]);
        $this->carries('first_pay', 'instapay');
        $seen = fn (string $amount): array => [$this->namesOf('first_pay', $amount), $this->whyHidden('pay_later:valu', $amount)];

        self::assertSame([['instapay'], 'amount_below'], $seen('499.99'));
        self::assertSame([['pay_later:valu', 'instapay'], null], $seen('500'));
        self::assertSame([['pay_later:valu', 'instapay'], null], $seen('1000.00'));
        self::assertSame([['instapay'], 'amount_above'], $seen('1000.01'));
    }

    public function test_what_is_not_shown_on_the_product_may_still_be_paid_with(): void
    {
        $this->carries('first_pay', 'pay_later', 'valu', ['shows' => false]);

        $offer = $this->lists()->find($this->context(), 'pay_later:valu');

        self::assertSame(['first_pay', false], [$offer->gateway, $offer->isShown]);
    }

    public function test_a_plan_is_good_at_the_account_that_gave_it_for_the_amount_it_was_given(): void
    {
        foreach (['first_pay', 'second_pay'] as $gateway) {
            $this->carries($gateway, 'pay_later', 'valu');
        }
        $context = $this->context('pay_later:valu');
        $plan = app(PlanMark::class)->onto(plan: '12', accountId: $this->accounts['second_pay']->id, context: $context, way: $context->way);
        $with = fn (string $plan, string $amount = '100.00'): RoutingDecision => $this->decide($this->context('pay_later:valu', $amount, plan: $plan));

        self::assertSame(['second_pay'], $this->offered($with($plan)));
        self::assertSame('12', $with($plan)->offers[0]->way->plan, 'The connector is handed the provider\'s own number.');
        self::assertSame(['second_pay'], $this->offered($with($plan, '100')), 'The same amount written otherwise.');
        foreach ([[$plan, '101.00'], ['12', '100.00'], ["13~" . substr($plan, 3), '100.00'], ['~', '100.00']] as [$sent, $amount]) {
            self::assertSame([], $this->offered($with($sent, $amount)), "$sent $amount");
        }
        $this->carries('second_pay', 'pay_later', 'valu', ['plan' => '12', 'pays' => false]);
        self::assertSame('plan_not_offered', $this->reasons($with($plan))[$this->accounts['second_pay']->id]);
    }

    public function test_egyptian_pounds_open_nothing_by_themselves(): void
    {
        $this->carries('first_pay', 'instapay');
        $this->isOffered('AE', 'first_pay');
        $this->anAssignment($this->accounts['first_pay'], 'AE', $this->company, 'AED', ['methods' => self::WAYS]);

        $elsewhere = fn (string $market, ?string $deliverTo = null): array => $this->offered($this->lists()->list(
            new PaymentContext(market: $market, company: $this->company->id, currency: 'EGP', amount: '100.00', channel: PaymentChannel::WEB, deliverTo: $deliverTo),
        ));
        self::assertSame([], array_intersect(self::GATEWAYS, $elsewhere('AE')), 'The pounds of an order in another market.');
        self::assertSame([], array_intersect(self::GATEWAYS, $elsewhere('AE', 'EG')), 'Nor does a parcel that goes to Egypt open them.');
        self::assertContains('first_pay', $elsewhere('EG', 'AE'), 'Nor does one that goes elsewhere close them, unless the contract says so.');
        self::assertSame([], $this->offered($this->decide(new PaymentContext(market: 'EG', company: $this->company->id, currency: 'AED', amount: '100.00', channel: PaymentChannel::WEB))));
    }

    public function test_ways_are_drafted_tried_published_and_taken_back_with_the_rest(): void
    {
        $versions = app(SettingsVersions::class);
        $before = $this->publish($versions, app(SettingsDocument::class)->inForce());
        $document = [...app(SettingsDocument::class)->inForce(), 'ways' => [$this->row('first_pay', 'pay_later', 'valu'), $this->row('first_pay', 'instapay')], 'places' => [
            ['market' => 'EG', 'kind' => 'instapay', 'programme' => '', 'position' => 1],
        ]];

        self::assertSame(['instapay', 'pay_later:valu'], $this->ofTheFirst(app(ListsWaysToPay::class)->listWith($document, $this->context())));
        self::assertSame(['first_pay'], array_slice($this->offered(app(TriesSettings::class)->decideWith($document, $this->context('pay_later:valu'))), 0, 1));
        self::assertSame([0, []], [PaymentAccountWay::query()->count(), $this->namesOf('first_pay', whole: false)], 'Nothing was written.');

        $with = $this->publish($versions, $document);
        self::assertSame(['instapay', 'pay_later:valu'], $this->ofTheFirst($this->lists()->list($this->context())));
        $changed = array_column(app(SettingsDifference::class)->between(before: $before->document, after: $with->document), 'part');
        self::assertSame(['ways' => 2, 'places' => 1], array_intersect_key(array_count_values($changed), ['ways' => 0, 'places' => 0]));

        $unaware = array_diff_key(app(SettingsDocument::class)->inForce(), ['ways' => 0, 'places' => 0]);
        $this->publish($versions, $unaware);
        self::assertSame(2, PaymentAccountWay::query()->count(), 'A page that knows nothing of ways takes none away.');

        $versions->backTo(version: $before, by: 1);
        self::assertSame([0, 0], [PaymentAccountWay::query()->count(), PaymentWayPlace::query()->count()]);
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('waysThatAreNone')]
    public function test_a_way_that_cannot_be_is_refused_with_its_row(array $row, string $words): void
    {
        $document = [...app(SettingsDocument::class)->inForce(), 'ways' => [[...$this->row('first_pay', 'pay_later', 'valu'), ...$row]]];

        self::assertContains([$words, ['ways.0']], $this->problems($document));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function waysThatAreNone(): array
    {
        return [
            'of no account of the shop' => [['market' => 'AE'], 'this_way_belongs_to_no_account_of_this_shop'],
            'of no kind' => [['kind' => 'barter'], 'choose_a_way_to_pay_and_write_its_programme_rightly'],
            'of a name with a space' => [['programme' => 'val u'], 'choose_a_way_to_pay_and_write_its_programme_rightly'],
            'that the account does not open' => [['kind' => 'apple_pay', 'programme' => ''], 'open_this_way_for_the_account_first'],
            'from more to less' => [['min_amount' => 9, 'max_amount' => 3], 'the_amounts_from_and_to_are_not_right'],
        ];
    }

    public function test_a_way_written_twice_is_refused(): void
    {
        $way = $this->row('first_pay', 'pay_later', 'valu');

        self::assertNotSame([], $this->problems([...app(SettingsDocument::class)->inForce(), 'ways' => [$way, $way]]));
    }

    public function test_a_number_nobody_can_end_is_said_before_it_is_chosen(): void
    {
        $this->connect(['nobodyEnds' => ['pay_code:corner_shop']]);
        foreach ([['pay_code', 'corner_shop'], ['pay_code', 'kiosk'], ['instapay', '']] as [$kind, $programme]) {
            $this->carries('first_pay', $kind, $programme);
        }
        $stays = fn (): array => array_reduce(
            $this->lists()->list($this->context(gateway: 'first_pay'))->offers,
            static fn (array $all, RoutingOffer $one): array => [...$all, $one->name() => $one->staysOpen],
            [],
        );
        $said = $stays();
        ksort($said);
        self::assertSame(['instapay' => false, 'pay_code:corner_shop' => true, 'pay_code:kiosk' => false], $said);
        self::assertFalse($this->decide($this->context(gateway: 'second_pay'))->offers[0]->staysOpen, 'An account with several ways says it of each of them.');

        $this->connectors(...array_map(static fn (string $gateway): FakeConnector => new FakeConnector(['key' => $gateway, 'methods' => array_map(PaymentMethodKind::from(...), self::WAYS)]), self::GATEWAYS));
        $said = $stays();
        ksort($said);
        self::assertSame(['instapay' => false, 'pay_code:corner_shop' => true, 'pay_code:kiosk' => true], $said, 'This one ends nothing, so every number of it stays.');
    }

    public function test_a_page_that_opens_a_closed_way_is_refused_until_the_provider_set_one_up(): void
    {
        $this->connect(['pageOpens' => ['card', 'pay_later:valu']]);
        $with = fn (array ...$ways): array => array_values(array_filter(
            $this->problems([...app(SettingsDocument::class)->inForce(), 'ways' => $ways]),
            static fn (array $one): bool => $one[0] === 'the_page_of_this_gateway_opens_a_way_this_shop_closed',
        ));
        $page = fn (array $more = []): array => $this->row('first_pay', 'hosted_page', '', $more);
        $card = $this->row('first_pay', 'card');
        $valu = $this->row('first_pay', 'pay_later', 'valu');
        $closed = [...$valu, 'pays' => false];
        $ofTheFirst = ['the_page_of_this_gateway_opens_a_way_this_shop_closed', ['assignments.0']];

        self::assertContains($ofTheFirst, $with($page(), $card, $closed));
        self::assertContains($ofTheFirst, $with($card), 'A card alone is a promise its page breaks too.');
        self::assertNotContains($ofTheFirst, $with($page(), $card, $valu));
        self::assertNotContains($ofTheFirst, $with($page(['integration' => '77']), [...$card, 'integration' => '77'], $closed));
        self::assertNotContains($ofTheFirst, $with($this->row('first_pay', 'instapay')), 'What does not use the page promises nothing about it.');
    }

    public function test_two_accounts_of_one_gateway_meet_only_in_a_way_both_carry_at_one_place(): void
    {
        $other = $this->aMerchant(company: $this->company, country: 'EG', gateway: 'first_pay');
        $this->anAssignment($other, 'EG', $this->company, 'EGP', ['methods' => self::WAYS, 'is_on' => false]);
        $document = app(SettingsDocument::class)->inForce();
        $document['assignments'] = array_map(static fn (array $row): array => [...$row, 'is_on' => true], $document['assignments']);
        $ways = fn (string $kind, string $programme, int $priority): array => [$this->row('first_pay', 'pay_later', 'valu'), [...$this->row('first_pay', $kind, $programme), 'account_id' => $other->id, 'priority' => $priority]];
        $clash = fn (array $rows): bool => array_filter($this->problems([...$document, 'ways' => $rows]), static fn (array $one): bool => count($one[1]) === 2) !== [];

        self::assertSame([true, true, false, false], [$clash([]), $clash($ways('pay_later', 'valu', 100)), $clash($ways('pay_later', 'valu', 50)), $clash($ways('pay_later', 'forsa', 100))]);
    }

    public function test_a_long_list_of_ways_asks_the_database_no_more_than_a_short_one(): void
    {
        $this->carries('first_pay', 'pay_later', 'valu');
        $this->lists()->list($this->context());
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->lists()->list($this->context());

            return count(DB::getQueryLog());
        };
        $withOne = $queries();
        foreach (self::GATEWAYS as $gateway) {
            foreach (range(1, 12) as $number) {
                $this->carries($gateway, 'bank_instalments', "bank_$number");
            }
        }

        self::assertSame($withOne, $queries());
        self::assertSame([], $this->fake->provider->calls);
    }

    private function connect(array $described = []): void
    {
        $this->connectors(...array_map(fn (string $gateway): FakeConnector => $this->fake = new FakeConnectorOfManyWays([
            'key' => $gateway, 'methods' => [...array_map(PaymentMethodKind::from(...), self::WAYS), PaymentMethodKind::APPLE_PAY], ...$described,
        ]), self::GATEWAYS));
    }

    private function context(?string $way = null, string $amount = '100.00', ?string $plan = null, ?string $gateway = null): PaymentContext
    {
        [$kind, $programme] = [...explode(':', (string) $way), null];

        return $this->aContext('EG', $this->company, 'EGP', $amount, gateway: $gateway)
            ->by(way: $way === null ? null : ChosenWay::named(['kind' => $kind, 'programme' => $programme, 'plan' => $plan]));
    }

    private function lists(): ListsWaysToPay
    {
        return app(ListsWaysToPay::class);
    }

    /** @param array<string, mixed> $instead */
    private function row(string $gateway, string $kind, string $programme = '', array $instead = []): array
    {
        return [
            'account_id' => $this->accounts[$gateway]->id, 'market' => 'EG', 'company_id' => $this->company->id, 'currency' => 'EGP',
            'kind' => $kind, 'programme' => $programme, 'plan' => '', 'pays' => true, 'shows' => true, ...$instead,
        ];
    }

    /** @param array<string, mixed> $instead */
    private function carries(string $gateway, string $kind, string $programme = '', array $instead = []): void
    {
        PaymentAccountWay::query()->create($this->row($gateway, $kind, $programme, $instead));
    }

    /** @return list<string> */
    private function names(RoutingDecision $decision): array
    {
        return array_map(static fn (RoutingOffer $one): string => $one->name(), $decision->offers);
    }

    /** @return list<string> without the two gateways that are not divided, which stand as themselves */
    private function ofTheFirst(RoutingDecision $decision): array
    {
        return array_values(array_diff($this->names($decision), ['second_pay', 'third_pay']));
    }

    /** @return list<string> */
    private function namesOf(string $gateway, string $amount = '100.00', bool $whole = true): array
    {
        $names = $this->names($this->lists()->list($this->context(amount: $amount, gateway: $gateway)));

        return $whole ? $names : array_values(array_diff($names, [$gateway]));
    }

    private function whyHidden(string $way, string $amount): ?string
    {
        foreach ($this->lists()->list($this->context(amount: $amount, gateway: 'first_pay'))->excluded as $one) {
            if ($one->way === $way) {
                return $one->reason->value;
            }
        }

        return null;
    }

    private function publish(SettingsVersions $versions, array $document): PaymentSettingsVersion
    {
        return $versions->publish(draft: $versions->draft(by: 1, document: $document), by: 1);
    }

    /** @return list<array{string, list<string>}> */
    private function problems(array $document): array
    {
        try {
            app(SettingsVersions::class)->draft(by: 1, document: $document);
        } catch (PaymentSettingsRefusedException $refused) {
            return array_map(static fn (SettingsProblem $one): array => [$one->words, $one->rows], $refused->problems);
        }

        return [];
    }
}
