<?php

namespace Tests\Feature\StaffScope;

use App\Exports\CustomerTransactionsExport;
use App\Services\Customer\ColumnsOfTime;
use App\Services\Customer\PointsOnStrings;
use App\Services\Customer\WhatFlowedThroughTheWallets;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\BuildsWhatACustomerSaidAndHolds;
use Tests\Support\CountsQueries;
use Tests\Support\RendersNoViews;
use Tests\TestCase;

/** The two books of the customers, their wallets and their points: what came in and what went out by the period, told apart by currency and by country, and never more than an employee may see. */
class TheBooksOfTheCustomersTest extends TestCase
{
    use BuildsStaffReportWorld;
    use BuildsWhatACustomerSaidAndHolds;
    use CountsQueries;
    use RendersNoViews;

    private const NOTHING_ASKED = ['from' => null, 'to' => null, 'transaction_type' => null, 'customer_id' => null];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-20 12:00:00');
        $this->renderNoViews();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->buildStaffReportTables();
        $this->buildWhatACustomerSaidAndHolds();
        DB::table('business_settings')->updateOrInsert(['type' => 'wallet_status'], ['value' => 1]);
        DB::table('currencies')->insert(['id' => 2, 'name' => 'Kuwaiti dinar', 'symbol' => 'KWD', 'code' => 'KWD', 'exchange_rate' => 1]);
        DB::table('users')->delete();
        DB::table('users')->insert([['id' => 3, 'f_name' => 'Sara', 'l_name' => 'One', 'email' => 'sara@example.test'], ['id' => 4, 'f_name' => 'Noor', 'l_name' => 'Two', 'email' => 'noor@example.test']]);
        $this->movements(book: 'wallet_transactions', rows: [
            [3, 'add_fund', 'SA', 'SAR', 300, 0, '2026-12-01 10:00:00', 20],
            [3, 'order_place', 'SA', 'SAR', 0, 120, '2026-12-03 10:00:00'],
            [4, 'add_fund', 'SA', 'SAR', 100, 0, '2026-12-03 11:00:00'],
            [4, 'order_refund', 'KW', 'KWD', 5.5, 0, '2026-12-10 10:00:00'],
        ]);
        $this->movements(book: 'loyalty_point_transactions', rows: [
            [3, 'order_place', 'SA', 'SAR', 40, 0, '2026-12-01 10:00:00'],
            [3, 'point_to_wallet', 'SA', 'SAR', 0, 10, '2026-12-03 10:00:00'],
            [4, 'order_place', 'KW', 'KWD', 7.5, 0, '2026-12-03 10:00:00'],
            [4, 'order_place', null, null, 2, 0, '2026-12-03 10:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @param list<array<int, mixed>> $rows */
    private function movements(string $book, array $rows): void
    {
        foreach ($rows as $row) {
            [$customer, $type, $country, $currency, $credit, $debit, $when] = $row;
            DB::table($book)->insert(['user_id' => $customer, 'transaction_id' => "$book-$customer-$when", 'transaction_type' => $type, 'storefront_country' => $country, 'currency_code' => $currency,
                'credit' => $credit, 'debit' => $debit, 'balance' => 0, 'created_at' => $when, 'updated_at' => $when] + ($book === 'wallet_transactions' ? ['admin_bonus' => $row[7] ?? 0] : []));
        }
    }

    public function test_the_moneys_are_never_added_together_and_the_shops_own_comes_first(): void
    {
        ['moneys' => [$riyals, $dinars], 'time' => $time] = WhatFlowedThroughTheWallets::of(filters: self::NOTHING_ASKED);

        $this->assertSame(['SAR', 'KWD'], [$riyals['currency'], $dinars['currency']]);
        $this->assertStringContainsString('420', $riyals['says']['came'], 'the bonus laid on a top-up came in too');
        $this->assertStringContainsString('120', $riyals['says']['went']);
        $this->assertStringContainsString('300', $riyals['says']['left']);
        $this->assertStringContainsString('5.500', $dinars['says']['came']);
        $this->assertSame(['add_fund', WhatFlowedThroughTheWallets::BONUS], array_keys($riyals['cameFrom']));
        $this->assertSame(['order_place'], array_keys($riyals['wentTo']));
        $this->assertSame('day', $time->unit);
        $this->assertCount(10, $time->columns, 'from the first movement to the last');
        $this->assertNull($riyals['columns'][1], 'a day without a movement holds nothing');
        $this->assertNotNull($riyals['columns'][2]);
        $this->assertNull($dinars['columns'][2]);
    }

    public function test_what_flowed_is_told_with_as_many_questions_for_many_movements_as_for_four(): void
    {
        $told = static fn (): array => WhatFlowedThroughTheWallets::of(filters: self::NOTHING_ASKED);
        $told();
        $ofFour = $this->queriesOf($told);

        foreach (range(1, 9) as $day) {
            foreach (['SA' => 'SAR', 'KW' => 'KWD'] as $country => $currency) {
                $this->movements(book: 'wallet_transactions', rows: [[3, 'add_fund', $country, $currency, 10, 0, "2026-12-0$day 12:00:00"], [4, 'order_place', $country, $currency, 0, 5, "2026-12-0$day 13:00:00"]]);
            }
        }

        $this->assertLessThanOrEqual($ofFour, $this->queriesOf($told));
    }

    public function test_the_highest_stack_is_never_a_tower(): void
    {
        $this->movements(book: 'wallet_transactions', rows: [[3, 'add_fund', 'SA', 'SAR', 987654, 0, '2026-12-05 10:00:00']]);

        [$riyals] = WhatFlowedThroughTheWallets::of(filters: self::NOTHING_ASKED)['moneys'];
        $stacks = array_map(static fn (?array $column): int => array_sum($column['came'] ?? []), $riyals['columns']);

        $this->assertLessThanOrEqual(14, max($stacks));
        $this->assertGreaterThan(4, max($stacks));
        $this->assertSame(0, $stacks[2], 'too little for one coin is told by a thin one, and not by none');
        $this->assertArrayHasKey('add_fund', $riyals['columns'][2]['came']);
    }

    public function test_the_points_hang_on_the_string_of_their_country(): void
    {
        ['strings' => $strings, 'inAll' => $inAll] = app(PointsOnStrings::class)->of(filters: self::NOTHING_ASKED);
        $given = array_column($strings, 'given', 'market');

        $this->assertCount(2, $strings);
        $this->assertContains('42', $given, 'points of no country are the default one\'s');
        $this->assertContains('7.5', $given);
        $this->assertSame(['given' => '49.5', 'used' => '10', 'left' => '39.5'], $inAll);
        foreach ($strings as $string) {
            foreach ($string['beads'] as $bead) {
                $this->assertLessThanOrEqual(100, max((int) $bead['given'], (int) $bead['used']));
            }
        }
    }

    public function test_an_employee_of_one_country_sees_what_flowed_there_alone(): void
    {
        $this->switchStaffScopesOn();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA']);
        $this->giveCountries(adminId: 9, countries: ['KW']);
        $this->signInAsStaff(adminId: 9);

        $flow = $this->get('/admin/customer/wallet/report')->assertOk()->viewData('flow');
        $points = $this->get('/admin/customer/loyalty/report')->assertOk()->viewData('points');

        $this->assertSame(['KWD'], array_column($flow['moneys'], 'currency'));
        $this->assertSame(['7.5'], array_column($points['strings'], 'given'));
        $this->assertSame('7.5', $points['inAll']['given']);
    }

    /** @return array<string, array{string, string}> */
    public static function books(): array
    {
        return ['the wallets' => ['admin.customer.wallet.export', 'Wallet-Transactions-Report.xlsx'], 'the points' => ['admin.customer.loyalty.export', 'Loyalty-Transactions-Report.xlsx']];
    }

    #[DataProvider('books')]
    public function test_the_sheet_holds_the_days_the_page_was_asked_for(string $address, string $file): void
    {
        Excel::fake();
        $this->signInAsStaff(adminId: 1);

        $this->get(route($address, ['date' => '02 Dec 2026 - 03 Dec 2026']))->assertOk();

        Excel::assertDownloaded($file, static fn (CustomerTransactionsExport $sheet): bool => collect($sheet->view()->getData()['data']['transactions'])
            ->every(static fn (mixed $movement): bool => Carbon::parse($movement['created_at'])->toDateString() === '2026-12-03')
            && count($sheet->view()->getData()['data']['transactions']) > 1);
    }

    /** @return array<string, array{string, string, string, int}> */
    public static function periods(): array
    {
        return [
            'one day' => ['2026-12-03', '2026-12-03', 'day', 1],
            'a month' => ['2026-12-01', '2026-12-31', 'day', 31],
            'half a year, cut at both ends' => ['2026-07-15', '2026-12-20', 'week', 23],
            'a year' => ['2026-01-10', '2026-12-20', 'month', 12],
            'many years' => ['2022-05-01', '2026-12-20', 'year', 5],
        ];
    }

    #[DataProvider('periods')]
    public function test_every_day_that_was_asked_for_has_one_column(string $from, string $to, string $unit, int $columns): void
    {
        $time = ColumnsOfTime::between(from: Carbon::parse($from), to: Carbon::parse($to));

        $this->assertSame($unit, $time->unit);
        $this->assertEqualsWithDelta($columns, count($time->columns), 1);
        $this->assertSame([$from, $to], [$time->columns[0]['begins']->toDateString(), $time->columns[count($time->columns) - 1]['ends']->toDateString()]);
        $this->assertSame(0, $time->placeOf(day: $from));
        $this->assertSame(count($time->columns) - 1, $time->placeOf(day: $to));
        $this->assertNull($time->placeOf(day: '2020-01-01'));
        foreach (array_slice($time->columns, 1) as $place => $column) {
            $this->assertSame($time->columns[$place]['ends']->addDay()->toDateString(), $column['begins']->toDateString());
        }
    }

    public function test_the_reference_of_a_movement_is_read_in_words_and_keeps_the_number_of_its_refund(): void
    {
        $this->assertSame(translate('refund_request') . ' 41', WhatFlowedThroughTheWallets::saysOf(reference: 'refund_request_41'));
        $this->assertSame('for the winter 12', WhatFlowedThroughTheWallets::saysOf(reference: 'for_the_winter_12'), 'what somebody wrote is printed as it is and never becomes a word to translate');
        $this->assertSame('100200', WhatFlowedThroughTheWallets::saysOf(reference: '100200'));
    }
}
