<?php

namespace Tests\Feature\Money;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsARidersMoneyWorld;
use Tests\TestCase;

/**
 * What a rider collects and earns is kept, handed over, withdrawn, shown and announced in the currency of the orders it came from (i:140, d:145).
 *
 * A rider delivers a Saudi order for 100 riyals and a Kuwaiti one for 10.500 dinars. They hold 100 riyals AND 10.500 dinars: a balance in each currency, and
 * nowhere a figure that is the two added up. A hand-over and a withdrawal name the money they are of, and take it from that balance alone.
 */
class ARidersMoneyIsKeptInEachCurrencyTest extends TestCase
{
    use BuildsARidersMoneyWorld;
    use DatabaseTransactions;

    /** Riyals and dinars added up, as a screen or an answer could print them: the cash, the earnings, and either after a dinar hand-over of part of it. */
    private const SUMS = ['110.5', '21.25'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildARidersMoneyWorld();
        $this->keepARidersMoneyInEachCurrency();
    }

    protected function tearDown(): void
    {
        $this->tearDownARidersMoneyWorld();

        parent::tearDown();
    }

    public function test_two_deliveries_of_two_markets_leave_two_balances(): void
    {
        $this->deliverBoth();

        $this->assertSame(['100.000', '20.000'], [$this->held('cash_in_hand'), $this->held('current_balance')], 'the riyals');
        $this->assertSame(['10.500', '1.250'], [$this->held('cash_in_hand', 'KWD'), $this->held('current_balance', 'KWD')], 'the dinars');
        $this->assertSame(
            [['SAR', 20.0], ['KWD', 1.25]],
            $this->ledgerOf(type: 'deliveryman_charge', column: 'credit'),
            'and each earning is recorded in the money it is of',
        );
    }

    public function test_the_riders_own_app_delivers_into_the_same_two_balances(): void
    {
        foreach ([self::SAUDI_ORDER, self::KUWAITI_ORDER] as $orderId) {
            $this->riderApi('put', 'update-order-status', ['order_id' => $orderId, 'status' => 'delivered'])->assertOk();
        }

        $this->assertSame(['100.000', '10.500'], [$this->held('cash_in_hand'), $this->held('cash_in_hand', 'KWD')]);
        $this->assertSame(['20.000', '1.250'], [$this->held('current_balance'), $this->held('current_balance', 'KWD')]);
    }

    public function test_every_answer_of_the_two_apps_lists_each_currency_and_none_of_them_adds_two(): void
    {
        $this->deliverBoth();

        $answers = $this->theAnswersOfTheTwoApps();

        foreach ($answers as $uri => $answer) {
            $this->assertStringNotContainsStrings(self::SUMS, (string) $answer->getContent(), $uri);
            $lines = collect($answer->json('balances_by_currency'))->keyBy('currency_code');

            $this->assertSame(['SAR', 'KWD'], $lines->keys()->all(), $uri);
            $this->assertEquals([100, 20, 20, 2, true], $this->lineOf($lines['SAR']), $uri);
            $this->assertEquals([10.5, 1.25, 1.25, 3, false], $this->lineOf($lines['KWD']), $uri);
        }

        // The fields an installed app reads are the platform's own money, which is what they always were.
        $info = $answers['info']->json();
        $this->assertEquals([100, 20, 20], [$info['cash_in_hand'], $info['current_balance'], $info['total_earn']]);
    }

    public function test_a_hand_over_of_dinars_takes_them_off_the_dinars_and_the_rider_is_told_in_dinars(): void
    {
        $this->deliverBoth();

        $this->handOver('10.500', 'KWD')->assertOk();

        $this->assertSame(['0.000', '100.000'], [$this->held('cash_in_hand', 'KWD'), $this->held('cash_in_hand')], 'the riyals are untouched');
        $this->assertSame([['KWD', 10.5]], $this->ledgerOf(type: 'cash_in_hand', column: 'credit'));
        $this->assertSame(['KD10.500  cash deposited'], $this->titlesOfThePushes());
        $this->assertEquals(
            ['SAR' => 0, 'KWD' => 10.5],
            collect($this->riderApi('get', 'info')->json('balances_by_currency'))->pluck('total_deposit', 'currency_code')->all(),
        );
    }

    public function test_a_hand_over_that_names_no_currency_is_the_platforms_own_money(): void
    {
        $this->deliverBoth();

        $this->handOver('40')->assertOk();

        $this->assertSame(['60.000', '10.500'], [$this->held('cash_in_hand'), $this->held('cash_in_hand', 'KWD')]);
        $this->assertSame([['SAR', 40.0]], $this->ledgerOf(type: 'cash_in_hand', column: 'credit'));
        $this->assertSame(['SR40.00  cash deposited'], $this->titlesOfThePushes());
    }

    /** 50 riyals would cover any of these, and none of them is riyals. */
    public function test_more_dinars_than_the_rider_holds_are_refused_though_their_riyals_would_cover_it(): void
    {
        $this->deliverBoth();

        foreach (['10.501', '50', '1.2345'] as $amount) {
            $this->handOver($amount, 'KWD')->assertForbidden();
        }
        $this->handOver('1', 'AED')->assertForbidden();

        $this->assertSame(['100.000', '10.500'], [$this->held('cash_in_hand'), $this->held('cash_in_hand', 'KWD')]);
        $this->assertSame([], $this->ledgerOf(type: 'cash_in_hand', column: 'credit'));
        $this->assertSame([], $this->titlesOfThePushes());
    }

    /** An app that cannot name a currency yet, and a rider who holds none of the platform's own: the answer says what is missing. */
    public function test_a_rider_who_holds_only_dinars_is_not_said_to_hold_nothing(): void
    {
        $this->deliver(self::KUWAITI_ORDER);

        $this->handOver('10.5')->assertForbidden()->assertJson([
            'message' => translate('this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over'),
        ]);
        $this->handOver('10.5', 'KWD')->assertOk();
        $this->askToBePaid('1.25')->assertForbidden()->assertJson([
            'message' => translate('your_earnings_are_in_another_currency_choose_which_one_to_withdraw'),
        ]);
    }

    public function test_the_panels_collect_dinars_by_the_same_rule(): void
    {
        $this->deliverBoth();

        $this->handOverAtTheAdminPanel('4.255', 'KWD');
        $this->handOverAtTheAdminPanel('6.251', 'KWD');
        $this->handOverAtTheVendorPanel('6.245', 'KWD');

        $this->assertSame(['0.000', '100.000'], [$this->held('cash_in_hand', 'KWD'), $this->held('cash_in_hand')]);
        $this->assertSame([['KWD', 4.255], ['KWD', 6.245]], $this->ledgerOf(type: 'cash_in_hand', column: 'credit'));
        $this->assertSame(['KD4.255  cash deposited', 'KD6.245  cash deposited'], $this->titlesOfThePushes());
    }

    public function test_earnings_in_dinars_are_asked_for_and_paid_in_dinars(): void
    {
        $this->deliverBoth();
        $this->handOver('10.500', 'KWD')->assertOk();

        $this->askToBePaid('1.251', 'KWD')->assertForbidden();
        $this->askToBePaid('1.250', 'KWD')->assertOk();
        $this->assertSame(['1.250', '0.000'], [$this->held('pending_withdraw', 'KWD'), $this->held('pending_withdraw')]);
        $this->assertSame([['KWD', 1.25]], $this->requestsFiled());

        $this->decide(requestId: 1, approved: 1);
        $this->assertSame(
            ['0.000', '0.000', '1.250'],
            [$this->held('current_balance', 'KWD'), $this->held('pending_withdraw', 'KWD'), $this->held('total_withdraw', 'KWD')],
        );
        $this->assertSame(['20.000', '0.000', '0.000'], [$this->held('current_balance'), $this->held('pending_withdraw'), $this->held('total_withdraw')]);
    }

    /** A request says which money it is of, so the decision finds it: neither the switch nor the reader's guess is asked. */
    public function test_a_request_of_dinars_is_settled_in_dinars_after_the_setting_is_turned_off(): void
    {
        $this->deliverBoth();
        $this->handOver('10.500', 'KWD')->assertOk();
        $this->askToBePaid('1.250', 'KWD')->assertOk();

        config(['gcc.couriers.cash_is_kept_per_currency' => false]);
        $this->decide(requestId: 1, approved: 2);

        $this->assertSame(['1.250', '0.000'], [$this->held('current_balance', 'KWD'), $this->held('pending_withdraw', 'KWD')], 'a refusal gives it back');
        $this->assertSame(['20.000', '0.000'], [$this->held('current_balance'), $this->held('pending_withdraw')]);
    }

    public function test_each_screen_of_the_panels_prints_a_line_for_each_currency(): void
    {
        $this->deliverBoth();
        $this->handOver('10', 'KWD')->assertOk();
        $this->askToBePaid('0.750', 'KWD')->assertOk();

        $screens = $this->theScreensOfThePanels(withdrawalId: 1);
        foreach ([
            // The platform gives each money lines of its own, and the shop writes the moneys under each other.
            'the overview of the platform' => ['>SR100.00<', '>KD0.500<', '>Earned in all</dt><dd class="k-num">SR20.00<', '>Earned in all</dt><dd class="k-num">KD1.250<', '>Pending withdraw</dt><dd class="k-num">SR0.00<', '>Pending withdraw</dt><dd class="k-num">KD0.750<'],
            'the earnings, to the platform' => ['SR20.00<br>KD1.250', 'SR100.00<br>KD0.500'],
            'the cash, to the platform' => ['>SR100.00<', '>KD0.500<', '>KD10.000<'],
            'the overview of the shop' => ['SR100.00<br>KD0.500', 'SR20.00<br>KD1.250', 'SR0.00<br>KD0.750'],
            'the earnings, to the shop' => ['SR20.00<br>KD1.250'],
            'the cash, to the shop' => ['SR100.00<br>KD0.500', 'KD10.000'],
            'a withdrawal, to the platform' => ['KD0.750'],
        ] as $screen => $figures) {
            $this->assertStringNotContainsStrings([...self::SUMS, '100.5'], $screens[$screen], $screen);
            foreach ($figures as $figure) {
                $this->assertStringContainsString($figure, $screens[$screen], $screen);
            }
        }
        $this->assertCount(7, $screens);
    }

    /** With one currency there is nothing to choose: the form names it itself. With two, a person says which. */
    public function test_the_form_asks_which_money_only_when_there_are_two(): void
    {
        $this->deliver(self::KUWAITI_ORDER);
        foreach ([$this->adminCashScreen(), $this->vendorCashScreen()] as $html) {
            $this->assertStringContainsString('<input type="hidden" name="currency_code" value="KWD">', $html);
            $this->assertStringNotContainsString('<select name="currency_code"', $html);
            $this->assertStringNotContainsString('<input type="radio" name="currency_code"', $html);
        }

        $this->deliver(self::SAUDI_ORDER);
        $platform = $this->adminCashScreen();
        $this->assertStringNotContainsString('<input type="hidden" name="currency_code"', $platform);
        $this->assertStringContainsString('<input type="radio" name="currency_code" value="SAR" required', $platform);
        $this->assertStringContainsString('<input type="radio" name="currency_code" value="KWD" required', $platform);

        $shop = $this->vendorCashScreen();
        $this->assertStringContainsString('<select name="currency_code"', $shop);
        $this->assertStringContainsString('<option value="SAR">', $shop);
        $this->assertStringContainsString('<option value="KWD">', $shop);
    }

    /** The two files: the rider's totals in each currency, and every order and every request in its own. */
    public function test_the_two_files_print_each_amount_in_its_own_currency(): void
    {
        $this->deliverBoth();
        $this->handOver('10.500', 'KWD')->assertOk();
        $this->askToBePaid('1.250', 'KWD')->assertOk();

        $files = $this->theTwoFiles();

        foreach (['SR20.00<br>KD1.250', '<td> SR20.00</td>', '<td> KD1.250</td>'] as $figure) {
            $this->assertStringContainsString($figure, $files['the orders']);
        }
        $this->assertStringContainsString('<td> KD1.250 </td>', $files['the withdrawals']);
        $this->assertStringNotContainsStrings(self::SUMS, implode('', $files), 'a file');
    }

    /** A store that converts keeps its own money in a unit of rates. The dinars are dinars still, and the riyals of the Saudi order read 100 on every screen. */
    public function test_a_store_that_converts_keeps_the_dinars_as_they_are(): void
    {
        DB::table('currencies')->insert(['id' => 3, 'name' => 'US Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('currencies')->where('id', 1)->update(['exchange_rate' => 3.75]);
        DB::table('currencies')->where('id', 2)->update(['exchange_rate' => 0.3]);
        DB::table('business_settings')->updateOrInsert(['type' => 'currency_model'], ['value' => 'multi_currency']);
        clearWebConfigCacheKeys();

        $this->deliverBoth();
        $this->assertSame(['26.667', '10.500'], [$this->held('cash_in_hand'), $this->held('cash_in_hand', 'KWD')]);

        $screen = $this->adminCashScreen();
        $this->assertStringContainsString('data-held="SR100.00"', $screen);
        $this->assertStringContainsString('data-held="KD10.500"', $screen);
        $this->assertSame(
            ['SAR' => 100, 'KWD' => 10.5],
            collect($this->riderApi('get', 'info')->json('balances_by_currency'))->pluck('cash_in_hand', 'currency_code')->all(),
            'an app is told each amount in the currency beside it',
        );

        $this->handOver('10.500', 'KWD')->assertOk();
        $this->handOver('100')->assertOk();
        $this->assertSame(['0.000', '0.000'], [$this->held('cash_in_hand'), $this->held('cash_in_hand', 'KWD')]);
        $this->assertSame(['KD10.500  cash deposited', 'SR100.00  cash deposited'], $this->titlesOfThePushes());
        $this->askToBePaid('20')->assertOk();
        $this->assertSame(['5.333', '0.000'], [$this->held('pending_withdraw'), $this->held('pending_withdraw', 'KWD')]);
        $this->assertSame([['KWD', 10.5], [null, 26.667]], $this->ledgerOf(type: 'cash_in_hand', column: 'credit'), 'a unit of rates has no code to name');
    }

    /** An order that says nothing of its currency, or whose rate is not one, is the platform's own money, as on every document of it. */
    public function test_an_order_whose_record_cannot_be_read_as_its_own_currency_is_the_platforms_own_money(): void
    {
        DB::table('orders')->where('id', self::KUWAITI_ORDER)->update(['currency_rate' => 12.2]);

        $this->deliver(self::KUWAITI_ORDER);

        $this->assertSame(['10.500', 'no row'], [$this->held('cash_in_hand'), $this->held('cash_in_hand', 'KWD')]);
    }

    /** @return list<array{0: string|null, 1: float}> */
    private function requestsFiled(): array
    {
        return DB::table('withdraw_requests')->orderBy('id')->get()->map(static fn (object $row): array => [$row->currency_code, (float) $row->amount])->all();
    }

    /** @param list<string> $needles */
    private function assertStringNotContainsStrings(array $needles, string $haystack, string $message): void
    {
        foreach ($needles as $needle) {
            $this->assertStringNotContainsString($needle, $haystack, $message . ' prints two currencies added up');
        }
    }

    /**
     * @param array<string, mixed> $line
     * @return list<mixed>
     */
    private function lineOf(array $line): array
    {
        return [$line['cash_in_hand'], $line['current_balance'], $line['total_earn'], $line['decimals'], $line['is_platform_money']];
    }
}
