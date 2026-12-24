<?php

namespace Tests\Feature\Loyalty;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\PanelAddressTestCase;
use Tests\Support\AssertsNarrowedOrderReads;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\RendersAPageWithoutItsAddedLines;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;

/**
 * The operator's loyalty report names the customers whose points are below zero (E-14, the "report" half of decision 5): the real page,
 * through its real route. What a restricted employee is shown instead is proved with the staff scopes, in `StaffLedgerScopeTest` and
 * `StaffRealViewsTest`.
 */
final class TheLoyaltyReportNamesTheCustomersBelowZeroTest extends PanelAddressTestCase
{
    use AssertsNarrowedOrderReads;
    // For runMarketAccountMigration() and withMarketAccountsOn() only: the customers are the panel's own.
    use BuildsMarketAccountSchema;
    use RendersAPageWithoutItsAddedLines;
    use TeachesSqliteTheStringFunctionsOfMysql;

    private const VIEW = 'admin-views.customer.loyalty.report';

    /** The line the report's view gained, the whole of it taken. */
    private const PANEL_LINE = '/^[ \t]*@includeWhen\(\$customersBelowZero, [^\n]*\)\n/m';

    private const TITLES = ['en' => 'Customers with points below zero', 'sa' => 'عملاء رصيد نقاطهم أقل من الصفر'];

    private const REASONS = [
        'en' => ' A refund took back more points than the customer still had. New points pay it off first.',
        'sa' => ' سُحبت من العميل عند استرداد أحد طلباته نقاط أكثر مما بقي لديه، والنقاط الجديدة تسدّد هذا الفرق أولًا.',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->teachSqliteTheStringFunctionsOfMysql();
        LoyaltyTables::create();
        $this->actingAsAdmin();
    }

    /** @return array<string, array{string, string}> */
    public static function sentencesAboutSeveral(): array
    {
        return [
            'English' => ['en', '4 customers have a points balance below zero, by 45.5 in all.'],
            'Arabic' => ['sa', 'لدى 4 من العملاء رصيد نقاط أقل من الصفر، بمجموع 45.5 من النقاط.'],
        ];
    }

    #[DataProvider('sentencesAboutSeveral')]
    public function test_it_counts_them_sums_them_and_lists_them_the_furthest_below_first(string $language, string $sentence): void
    {
        $fiveBelow = $this->customerWith(points: -5, name: 'Five');
        $twentyBelow = $this->customerWith(points: -20, name: 'Twenty');
        $this->customerWith(points: 0, name: 'Zero');
        $this->customerWith(points: 50, name: 'Fifty');
        $this->customerWith(points: null, name: 'Nothing recorded');
        $halfBelow = $this->customerWith(points: -0.5, name: 'Half');
        $alsoTwentyBelow = $this->customerWith(points: -20, name: 'Also twenty');

        $this->assertSame([
            'sentence' => $sentence . self::REASONS[$language],
            'listed' => [
                ['Twenty Alharbi', '-20', $this->pageOf($twentyBelow)],
                ['Also twenty Alharbi', '-20', $this->pageOf($alsoTwentyBelow)],
                ['Five Alharbi', '-5', $this->pageOf($fiveBelow)],
                ['Half Alharbi', '-0.5', $this->pageOf($halfBelow)],
            ],
            'under the list' => null,
        ], $this->panelIn(language: $language));
    }

    /** @return array<string, array{string, string}> */
    public static function sentencesAboutOne(): array
    {
        return [
            'English' => ['en', '1 customer has a points balance below zero, by 1.'],
            'Arabic' => ['sa', 'لدى عميل واحد رصيد نقاط أقل من الصفر، بمقدار 1 من النقاط.'],
        ];
    }

    #[DataProvider('sentencesAboutOne')]
    public function test_a_single_customer_is_spoken_of_as_one(string $language, string $sentence): void
    {
        $this->customerWith(points: -1, name: 'One');

        $this->assertSame($sentence . self::REASONS[$language], $this->panelIn(language: $language)['sentence']);
    }

    /** @return array<string, array{string, int, string|null}> */
    public static function listsOfTenAndMore(): array
    {
        return [
            'ten are all named' => ['en', 10, null],
            'the eleventh is counted' => ['en', 11, '1 more customer is below zero.'],
            'the eleventh is counted, in Arabic' => ['sa', 11, 'وهناك عميل واحد آخر رصيده أقل من الصفر.'],
            'every other one is counted' => ['en', 13, '3 more customers are below zero.'],
            'every other one is counted, in Arabic' => ['sa', 13, 'وهناك 3 من العملاء الآخرين رصيدهم أقل من الصفر.'],
        ];
    }

    #[DataProvider('listsOfTenAndMore')]
    public function test_it_names_ten_and_says_how_many_more_there_are(string $language, int $customers, ?string $underTheList): void
    {
        foreach (range(1, $customers) as $points) {
            $this->customerWith(points: -$points, name: 'Customer ' . $points);
        }

        $statements = $this->statementsOf(function () use ($language, &$panel): void {
            $panel = $this->panelIn(language: $language);
        });

        $this->assertStringContainsString((string) $customers, $panel['sentence']);
        $pointsOfAllOfThem = (string) array_sum(range(1, $customers));
        $this->assertStringContainsString($pointsOfAllOfThem, $panel['sentence'], 'the points of the unnamed too');
        $this->assertSame(array_map('strval', range(-$customers, 9 - $customers)), array_column($panel['listed'], 1));
        $this->assertSame($underTheList, $panel['under the list']);
        $askedForTen = preg_grep('/ order by [`"]loyalty_point[`"] asc, .* limit 10$/', $statements);
        $this->assertCount(1, $askedForTen, 'the database is asked for ten, not for all of them');
    }

    public function test_a_customer_who_gave_no_name_is_listed_by_their_number(): void
    {
        $nameless = $this->customerWith(points: -3, name: null, surname: null);
        $this->customerWith(points: -2, name: 'Sara', surname: null);

        $this->assertSame(['Customer # ' . $nameless, 'Sara'], array_column($this->panelIn(language: 'en')['listed'], 0));
    }

    /**
     * A panel is served by no market, so it reads the one balance a refund took below zero, however many markets answer from their own
     * accounts by then. The accounts are empty here: a row that asked one of them would print a 0.
     */
    public function test_markets_that_answer_from_their_own_accounts_take_nobody_off_the_list(): void
    {
        $this->customerWith(points: -20, name: 'Twenty');
        $before = $this->panelIn(language: 'en');

        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        config(['gcc.storefronts.market_accounts.answers_for' => ['SA', 'KW']]);

        $this->assertSame('-20', $before['listed'][0][1]);
        $this->assertSame($before, $this->panelIn(language: 'en'));
    }

    /** A debt in one country is not paid by points of another: a customer the one column calls even, or well above zero, is named with the country. */
    public function test_a_debt_in_one_country_is_reported_beside_points_held_in_another(): void
    {
        $even = $this->customerWith(points: 0, name: 'Even');
        $rich = $this->customerWith(points: 100, name: 'Rich');
        $owesOutside = $this->customerWith(points: 10, name: 'Outside');
        $this->customerWith(points: 60, name: 'Nothing owed');
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        config(['gcc.storefronts.market_accounts.answers_for' => ['KW', 'QA']]);
        foreach ([[$even, 'KW', -30], [$rich, 'KW', -5], [$rich, 'QA', -7], [$owesOutside, 'KW', 12], [$owesOutside + 1, 'QA', 60], [$rich, 'AE', -1]] as [$customer, $market, $points]) {
            DB::table('customer_market_loyalty_accounts')->insert(['customer_id' => $customer, 'market' => $market, 'currency_code' => 'KWD', 'points' => $points]);
        }

        $panel = $this->panelIn(language: 'en');

        $this->assertStringStartsWith('3 customers have a points balance below zero, by 44 in all.', $panel['sentence']);
        $this->assertSame(
            [['Even Alharbi', '-30'], ['Rich Alharbi', '-7'], ['Rich Alharbi', '-5'], ['Outside Alharbi', '-2']],
            array_map(static fn (array $row): array => array_slice($row, 0, 2), $panel['listed']),
        );
        $this->assertNull($panel['under the list']);
        $this->assertSame(2, substr_count($this->reportIn(language: 'en'), '<div class="fs-12 text-muted">Kuwait</div>'));
    }

    /** What the report of every other shop was before the panel was written is what it still is. */
    public function test_a_shop_with_nobody_below_zero_sees_the_report_byte_for_byte_as_it_was(): void
    {
        $this->customerWith(points: 0.5, name: 'Half');
        $this->customerWith(points: 0, name: 'Zero');
        $this->customerWith(points: null, name: 'Nothing recorded');
        DB::table('loyalty_point_transactions')->insert([
            'user_id' => $this->customerWith(points: 50, name: 'Fifty'), 'transaction_id' => 'c5a5c4b6-0000-4000-8000-000000000001',
            'transaction_type' => 'order_place', 'credit' => 50, 'balance' => 50,
            'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00',
        ]);

        $before = $this->pageWithoutTheAddedLines(
            view: self::VIEW,
            addedLines: self::PANEL_LINE,
            page: fn (): string => $this->reportIn(language: 'en'),
        );

        $this->assertStringContainsString('Loyalty Point Report', $before);
        $this->assertStringContainsString('c5a5c4b6-0000-4000-8000-000000000001', $before);
        $this->assertSame($before, $this->reportIn(language: 'en'));
    }

    private function customerWith(float|int|null $points, ?string $name, ?string $surname = 'Alharbi'): int
    {
        return (int) DB::table('users')->insertGetId([
            'f_name' => $name, 'l_name' => $surname, 'phone' => '0551234567', 'loyalty_point' => $points,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pageOf(int $customerId): string
    {
        return route('admin.customer.view', ['user_id' => $customerId]);
    }

    private function reportIn(string $language): string
    {
        return (string) $this->withSession(['local' => $language])->get(route('admin.customer.loyalty.report'))->assertOk()->getContent();
    }

    /**
     * What the panel says: the sentence at its top, the customers it names with their figure and the address behind the name, and the line
     * under the list, or null when it has none.
     *
     * @return array{sentence: string, listed: list<array{string, string, string}>, 'under the list': string|null}
     */
    private function panelIn(string $language): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $this->reportIn(language: $language), LIBXML_NOERROR | LIBXML_NOWARNING);
        $page = new DOMXPath($document);
        $panels = $page->query('//div[contains(@class, "k-card")][div/h3[normalize-space() = "' . self::TITLES[$language] . '"]]');
        $this->assertCount(1, $panels, 'the panel is on the page once');
        $panel = $panels->item(0);
        $underTheList = $page->query('.//div[@class = "k-card__foot"]', $panel)->item(0);

        return [
            'sentence' => $this->textOf($page->query('.//div[contains(@class, "bg-warning")]//span', $panel)->item(0)),
            'listed' => array_map(function (DOMElement $row) use ($page): array {
                $link = $page->query('.//a', $row)->item(0);

                return [$this->textOf($link), $this->textOf($page->query('.//span[@class = "k-num"]', $row)->item(0)), $link->getAttribute('href')];
            }, iterator_to_array($page->query('.//tbody/tr', $panel), false)),
            'under the list' => $underTheList === null ? null : $this->textOf($underTheList),
        ];
    }

    private function textOf(DOMNode $node): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
    }
}
