<?php

namespace Tests\Feature\PlatformAdmin;

use App\Console\Commands\PlatformAdminGrantCommand;
use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformMarketFigures;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Support\BuildsPlatformStaffWorld;
use Tests\Support\SeedsPlatformMarketData;

/**
 * `GET /orders`: ONE market's orders as a list rather than as a count, the first drill-down under a market card (L-13).
 *
 * The three things this file exists to hold:
 *
 *  - the list is the COUNTS' OWN list. Both read `PlatformMarketFigures::ordersWithTheirMarket()`, so a market's list and the overview's count of the
 *    same window and the same market can never disagree, and the answer names the rule that put an order in the market;
 *  - NO CUSTOMER is in it. An order gives its id, its status, when it was placed and how many lines it has, and nothing else: the owner has not yet
 *    decided what personal data a list of this API may show (L-13, open decision), so none is shown and none is even read;
 *  - reading the rows one by one is a capability of its own. A grant that names no capability does NOT include it, so nobody acquired the right to
 *    read a market's orders because a release shipped;
 *  - WHOSE each order is, and one company at a time. The company is the order's own `legal_entity_id`, the column the sales and tax figures group by
 *    and the export already writes, so a Saudi report showing two companies' rows and the list beneath it cannot disagree about who sold an order
 *    (L-13's entity partition). A market records exactly ONE company, so the ids a list may be narrowed to are the ones its own orders name.
 */
class MarketOrdersTest extends PlatformAdminTestCase
{
    use BuildsPlatformStaffWorld;
    use SeedsPlatformMarketData;

    private const URL = self::PREFIX . '/orders';

    /** The company Saudi Arabia sells through, as `legal_entities` records it: one row for the country, which is the rule the table enforces. */
    private const SAUDI_COMPANY = 1;

    /** The Emirates' company, which sold one of Saudi Arabia's orders -- a cross-border sale, and the only way a market's figures name two companies. */
    private const EMIRATES_COMPANY = 2;

    private ?string $owner = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    public function test_a_market_lists_its_own_orders_newest_first_with_the_status_the_moment_and_how_many_lines(): void
    {
        $response = $this->orders('?market=SA');

        $response->assertOk();
        $this->assertSame([
            ['id' => 16, 'status' => 'processing', 'placed_at' => $this->zulu('2026-11-17 18:00:00'), 'lines' => 1, 'legal_entity_id' => null],
            ['id' => 1, 'status' => 'pending', 'placed_at' => $this->zulu('2026-11-17 09:00:00'), 'lines' => 1, 'legal_entity_id' => null],
            ['id' => 2, 'status' => 'confirmed', 'placed_at' => $this->zulu('2026-11-15 10:00:00'), 'lines' => 2, 'legal_entity_id' => null],
            ['id' => 3, 'status' => 'delivered', 'placed_at' => $this->zulu('2026-11-10 10:00:00'), 'lines' => 1, 'legal_entity_id' => null],
            ['id' => 14, 'status' => 'delivered', 'placed_at' => $this->zulu('2026-10-19 00:00:00'), 'lines' => 1, 'legal_entity_id' => null],
        ], $response->json('data.orders'), 'this world runs no legal entity migration, so every order records no company and says so');
        $this->assertSame('SA', $response->json('data.market'));
        $this->assertSame(PlatformMarketFigures::ORDER_ATTRIBUTION, $response->json('data.attribution'));
        $this->assertSame(['page' => 1, 'per_page' => 25, 'has_more' => false, 'condition' => null, 'id' => null], $response->json('meta'));
    }

    public function test_the_list_of_a_market_is_exactly_as_long_as_the_overview_counts_it_for_the_same_window(): void
    {
        foreach (['SA' => 5, 'AE' => 1, 'KW' => 3, 'QA' => 0, 'BH' => 0, 'OM' => 0] as $market => $counted) {
            $overview = $this->getJson(self::PREFIX . '/overview?market=' . $market, $this->bearer($this->ownerToken()));
            $listed = $this->orders('?market=' . $market)->json('data.orders');

            $overview->assertOk();
            $this->assertSame($counted, $overview->json('data.markets.0.orders.total'), "{$market}: the world's own figure");
            $this->assertCount($counted, $listed, "{$market}: the list and the count are the same rule read twice");
        }
    }

    public function test_an_order_that_belongs_to_no_single_market_is_in_no_market_list_and_never_in_saudis(): void
    {
        $listed = [];
        foreach (['SA', 'AE', 'KW', 'QA', 'BH', 'OM'] as $market) {
            $listed = array_merge($listed, $this->idsOf(market: $market));
        }

        // 8 spans SA and KW, 9 has no line at all, 10 names a product that is gone, 11 is of a country nobody configured.
        foreach ([8, 9, 10, 11] as $unattributed) {
            $this->assertNotContains($unattributed, $listed, "order {$unattributed} belongs to no market, so it is in no market's list");
        }
        $this->assertNotContains(8, $this->idsOf(market: 'SA'), 'an order half of whose lines are Saudi is not a Saudi order');
    }

    public function test_only_the_orders_of_the_window_are_listed_and_the_window_is_reported(): void
    {
        $response = $this->orders('?market=SA&from=2026-11-15&to=2026-11-17');

        $this->assertSame([16, 1, 2], array_column((array) $response->json('data.orders'), 'id'), 'the first and the last moment of the window are in it');
        $this->assertSame(
            ['from' => '2026-11-15', 'to' => '2026-11-17', 'days' => 3, 'clamped' => false, 'timezone' => date_default_timezone_get()],
            $response->json('data.window'),
        );
        $this->assertSame([], $this->orders('?market=SA&from=2026-10-01&to=2026-10-02')->json('data.orders'), 'a window with nothing in it is an empty list and not an error');
    }

    public function test_a_window_reaching_further_back_than_the_api_may_read_is_cut_and_says_so(): void
    {
        $response = $this->orders('?market=SA&from=2020-01-01&to=2026-11-17');

        $response->assertOk();
        $this->assertTrue($response->json('data.window.clamped'));
        $this->assertSame((int) config('gcc.platform_admin.window_days_max'), $response->json('data.window.days'));
    }

    public function test_a_window_that_cannot_be_read_is_refused_and_nothing_is_listed(): void
    {
        foreach (['?market=SA&from=yesterday', '?market=SA&to=2026-13-01', '?market=SA&from=2026-11-17&to=2026-11-01'] as $query) {
            $response = $this->orders($query);

            $response->assertStatus(422)->assertJsonPath('errors.0.code', 'invalid_window');
            $this->assertNull($response->json('data'), $query);
        }
    }

    public function test_no_customer_is_in_the_answer_and_no_customer_column_is_read(): void
    {
        $named = $this->nameTheCustomerOfEveryOrder();

        $statements = $this->statementsRunBy(function (): void {
            $body = strtolower($this->orders('?market=SA')->getContent());

            foreach (['fatimah', 'fatimah@example.test', '0500000000', 'king fahd road', 'customer'] as $person) {
                $this->assertStringNotContainsString($person, $body, 'a list of orders names no customer');
            }
        });

        $reads = $this->withoutAuditTrail($this->withoutSchemaChecks($statements));
        $this->assertNotEmpty($reads);
        foreach ($reads as $sql) {
            foreach (['customer_id', 'shipping_address', 'billing_address', 'customers'] as $column) {
                $this->assertStringNotContainsString($column, $sql, 'nothing about a person is even read: ' . $sql);
            }
        }
        $this->assertNotEmpty($named, 'the columns the test hid had to exist here, or it proved nothing: ' . implode(', ', $named));
    }

    public function test_every_market_at_once_is_refused_the_way_a_report_refuses_it(): void
    {
        foreach (['', '?market=all', '?market=ALL'] as $query) {
            $response = $this->orders($query);

            $response->assertStatus(422)->assertJsonPath('errors.0.code', 'one_market_only');
            $this->assertSame(
                $this->getJson(self::PREFIX . '/reports' . $query, $this->bearer($this->ownerToken()))->json('errors'),
                $response->json('errors'),
                'one answer for "every market at once", wherever it is asked for, and it names no one feature',
            );
        }
    }

    #[DataProvider('marketsThatAreNotOne')]
    public function test_a_market_that_is_not_one_is_a_422_that_names_the_ones_that_are(string $query): void
    {
        $response = $this->orders($query);

        $response->assertStatus(422)->assertJsonPath('errors.0.code', 'invalid_market');
        $this->assertSame(['all', 'SA', 'AE', 'KW', 'QA', 'BH', 'OM'], $response->json('errors.0.valid'));
    }

    /** @return array<string, array{0: string}> */
    public static function marketsThatAreNotOne(): array
    {
        return [
            'a country that is not configured' => ['?market=ZZ'],
            'a name rather than a code' => ['?market=Saudi'],
            'a list' => ['?market[]=SA'],
            'three letters' => ['?market=KWT'],
        ];
    }

    public function test_the_market_may_be_written_in_any_case(): void
    {
        foreach (['sa', 'Sa', 'sA'] as $written) {
            $this->assertSame('SA', $this->orders('?market=' . $written)->json('data.market'), $written);
        }
    }

    public function test_a_restricted_viewer_reads_their_own_market_and_is_refused_another(): void
    {
        $token = $this->restrictedTo('KW');

        $this->assertSame([4, 5, 6], $this->idsOf(market: 'KW', token: $token));
        $this->orders('?market=SA', $token)->assertStatus(403)->assertJsonPath('errors.0.code', 'market_not_allowed');
        // The case of a code does not widen a scope: the selector normalises before it asks whether the viewer may see it.
        $this->orders('?market=sa', $token)->assertStatus(403);
    }

    public function test_an_unknown_market_is_a_422_and_not_a_403_even_for_a_restricted_viewer(): void
    {
        $this->orders('?market=ZZ', $this->restrictedTo('KW'))->assertStatus(422)->assertJsonPath('errors.0.code', 'invalid_market');
    }

    /**
     * The staff country scope of the admin panel narrows this read as it narrows every other (GCC-14c): an employee's markets are the markets of their
     * grant that the staff scope ALSO leaves them.
     *
     * It is tested on this route and not taken on trust from the overview's test, because what makes the narrowing real is that the route goes through
     * `MarketSelector` -- a route that read the market any other way would look narrowed and answer every market, which is a trap this programme has
     * already paid for once.
     */
    public function test_the_staff_country_scope_narrows_this_read_as_it_narrows_the_others(): void
    {
        $this->buildStaffCountryTable();
        $this->switchStaffScopes(on: true);
        $employee = $this->employeeWithGrant(
            grantCountries: ['SA', 'KW'],
            staffCountries: ['KW'],
            grantOverrides: ['capabilities' => json_encode([PlatformAdminGrant::CAPABILITY_ORDERS])],
        );
        $token = $this->mintToken($employee);

        $this->assertSame([4, 5, 6], $this->idsOf(market: 'KW', token: $token), 'the one market both lists leave them');
        $this->orders('?market=SA', $token)->assertStatus(403)->assertJsonPath('errors.0.code', 'market_not_allowed');
    }

    public function test_reading_a_market_order_by_order_is_a_capability_a_grant_has_to_name(): void
    {
        $this->assertContains(PlatformAdminGrant::CAPABILITY_ORDERS, PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT);

        foreach ([$this->mintToken($this->platformAdmin()), $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode(['overview'])]))] as $token) {
            $refused = $this->orders('?market=SA', $token);

            $refused->assertStatus(403)->assertJsonPath('errors.0.code', 'capability_not_allowed');
            $this->assertSame('orders', $refused->json('errors.0.capability'), 'the refusal names the part of the API that is wanted');
        }

        $this->orders('?market=SA', $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode(['orders'])])))->assertOk();
    }

    public function test_the_console_option_that_gives_a_capability_names_every_capability_there_is(): void
    {
        $signature = (string) (new ReflectionProperty(PlatformAdminGrantCommand::class, 'signature'))->getValue(new PlatformAdminGrantCommand());

        foreach (PlatformAdminGrant::CAPABILITIES as $capability) {
            $this->assertStringContainsString($capability, $signature, 'an operator typing --capabilities has to be able to read which names there are');
        }
    }

    public function test_a_page_holds_at_most_fifty_and_a_longer_one_is_cut_to_it(): void
    {
        $this->addSaudiOrders(count: 60);

        $response = $this->orders('?market=SA&per_page=500');

        $this->assertSame(50, $response->json('meta.per_page'), 'the ceiling is the ceiling, whatever was asked for');
        $this->assertCount(50, $response->json('data.orders'));
        $this->assertTrue($response->json('meta.has_more'));
    }

    public function test_the_pages_walk_the_whole_market_once_newest_first_with_no_order_twice_and_none_missed(): void
    {
        $this->addSaudiOrders(count: 60);
        $walked = [];

        for ($page = 1; $page <= 4; $page++) {
            $response = $this->orders('?market=SA&per_page=25&page=' . $page);
            $walked = array_merge($walked, (array) $response->json('data.orders'));

            $this->assertSame($page < 3, $response->json('meta.has_more'), "page {$page} says whether there is another");
        }

        $ids = array_column($walked, 'id');
        $this->assertCount(65, $ids, 'the five of the world plus sixty, each once');
        $this->assertSame($ids, array_values(array_unique($ids)), 'no order is on two pages');
        // The pages are one newest-first list cut up, which is what makes walking them complete: each order is placed no later than the one before
        // it, and two placed at the same moment are in a fixed order of their own, so no row can slip between two pages.
        for ($at = 1; $at < count($walked); $at++) {
            $this->assertTrue(
                [$walked[$at]['placed_at'], $walked[$at]['id']] < [$walked[$at - 1]['placed_at'], $walked[$at - 1]['id']],
                "order {$walked[$at]['id']} is after order {$walked[$at - 1]['id']} in the walk, so it must be older or lower-numbered",
            );
        }
    }

    public function test_a_page_that_is_not_a_page_is_the_default_and_never_an_error(): void
    {
        foreach (['0', '-1', 'two', '1.5'] as $asked) {
            $response = $this->orders('?market=SA&page=' . $asked . '&per_page=' . $asked);

            $response->assertOk();
            $this->assertSame(['page' => 1, 'per_page' => 25, 'has_more' => false, 'condition' => null, 'id' => null], $response->json('meta'), "[{$asked}]");
        }
    }

    public function test_one_page_is_one_read_however_many_orders_the_market_has(): void
    {
        $before = $this->readsOfOneFreshPage();
        $this->addSaudiOrders(count: 60);
        $after = $this->readsOfOneFreshPage();

        $this->assertCount(1, $before, 'a page of orders is one statement: ' . implode(' | ', $before));
        $this->assertCount(count($before), $after, 'sixty more orders, and not one statement more');
        $this->assertStringContainsString('created_at', $before[0], 'and it is bounded by a date');
        $this->assertStringContainsString('limit', strtolower($before[0]), 'and by a page');
    }

    public function test_the_read_is_audited_with_the_market_that_was_asked_for(): void
    {
        $this->orders('?market=KW')->assertOk();

        $line = DB::table('platform_admin_audit_logs')->orderByDesc('id')->first();

        $this->assertSame('orders.view', $line->action);
        $this->assertSame('KW', $line->market);
    }

    public function test_a_refused_read_is_audited_with_the_market_that_was_asked_for_and_lists_nothing(): void
    {
        $response = $this->orders('?market=SA', $this->restrictedTo('KW'));

        $response->assertStatus(403);
        $this->assertNull($response->json('data'));

        $line = DB::table('platform_admin_audit_logs')->orderByDesc('id')->first();
        $this->assertSame('orders.view', $line->action);
        $this->assertSame('SA', $line->market, 'the trail says which market was asked for, which is the point of auditing a refusal');
    }


    public function test_an_installation_whose_orders_record_no_company_answers_null_for_every_one_and_never_reads_the_column(): void
    {
        $this->assertFalse(Schema::hasColumn('orders', 'legal_entity_id'), 'this world is the installation whose legal entity migration has not run');

        $statements = $this->statementsRunBy(function (): void {
            $response = $this->orders('?market=SA');

            $response->assertOk();
            $this->assertSame(
                [null, null, null, null, null],
                array_column((array) $response->json('data.orders'), 'legal_entity_id'),
                'null is "no company is recorded here" and never a claim that nobody sold the order',
            );
            $this->assertSame([
                'id' => null,
                'name' => null,
                'recorded' => false,
                'attribution' => PlatformMarketFigures::ORDER_COMPANY_ATTRIBUTION,
            ], $response->json('data.legal_entity'), 'the answer says the column is not recorded rather than leaving a reader to guess');
        });

        $reads = $this->withoutAuditTrail($this->withoutSchemaChecks($statements));
        $this->assertNotEmpty($reads);

        foreach ($reads as $sql) {
            $this->assertStringNotContainsString('orders.legal_entity_id', $sql, 'a column this installation has not got is never quoted at it: ' . $sql);
        }
        $this->assertStringContainsString(
            'NULL AS legal_entity_id',
            implode(' | ', $reads),
            'the answer carries the key all the same, as the constant NULL: an alias is not an identifier, and a page that simply left the key out would read as a page of an older server',
        );
    }

    public function test_an_empty_legal_entity_is_no_company_asked_for_and_not_a_company_that_is_not_one(): void
    {
        $this->recordTheCompanies();

        $response = $this->orders('?market=SA&legal_entity=');

        $response->assertOk();
        $this->assertNull($response->json('data.legal_entity.id'), 'an empty value is absent here, because this application converts every empty string of every request to null (ConvertEmptyStringsToNull), exactly as an empty market is absent');
        $this->assertCount(5, (array) $response->json('data.orders'), 'so nothing is narrowed');
    }

    public function test_a_company_id_written_with_a_space_around_it_is_still_that_company(): void
    {
        $this->recordTheCompanies();

        $response = $this->orders('?market=SA&legal_entity=%20' . self::SAUDI_COMPANY . '%20');

        $response->assertOk();
        $this->assertSame(self::SAUDI_COMPANY, $response->json('data.legal_entity.id'), 'the value is trimmed before it is read, as this API trims the severity and the market');
        $this->assertSame([1, 2], array_map('intval', array_column((array) $response->json('data.orders'), 'id')));
    }

    public function test_every_order_names_the_company_that_sold_it_and_the_answer_names_the_rule(): void
    {
        $this->recordTheCompanies();

        $response = $this->orders('?market=SA');

        $response->assertOk();
        $this->assertSame([
            16 => self::EMIRATES_COMPANY,
            1 => self::SAUDI_COMPANY,
            2 => self::SAUDI_COMPANY,
            3 => null,
            14 => null,
        ], $this->companiesOfTheListedOrders(response: $response), 'every row carries whose order it is, and an order that records no company carries null');

        $this->assertSame([
            'id' => null,
            'name' => null,
            'recorded' => true,
            'attribution' => PlatformMarketFigures::ORDER_COMPANY_ATTRIBUTION,
        ], $response->json('data.legal_entity'), 'nothing was asked for, so nothing is narrowed, and the rule is named all the same');
        $this->assertSame(
            ['rule' => 'order_legal_entity', 'via' => 'orders.legal_entity_id'],
            PlatformMarketFigures::ORDER_COMPANY_ATTRIBUTION,
            'the rule is the ORDER\'s own company and never the registry\'s one row for the country',
        );
    }

    public function test_a_market_is_narrowed_to_one_selling_company_and_the_other_companys_orders_are_not_on_the_page(): void
    {
        $this->recordTheCompanies();

        $saudi = $this->orders('?market=SA&legal_entity=' . self::SAUDI_COMPANY);
        $emirates = $this->orders('?market=SA&legal_entity=' . self::EMIRATES_COMPANY);

        $saudi->assertOk();
        $this->assertSame([1, 2], array_map('intval', array_column((array) $saudi->json('data.orders'), 'id')));
        $this->assertSame([
            'id' => self::SAUDI_COMPANY,
            'name' => 'Lavkoo Trading Company',
            'recorded' => true,
            'attribution' => PlatformMarketFigures::ORDER_COMPANY_ATTRIBUTION,
        ], $saudi->json('data.legal_entity'), 'the answer names the company it was narrowed to, by the id and by the name the registry holds');

        $emirates->assertOk();
        $this->assertSame([16], array_map('intval', array_column((array) $emirates->json('data.orders'), 'id')), 'the cross-border sale, and only it');
        $this->assertSame('Lavkoo Emirates', $emirates->json('data.legal_entity.name'));

        $this->assertSame(
            [16, 1, 2, 3, 14],
            array_map('intval', array_column((array) $this->orders('?market=SA')->json('data.orders'), 'id')),
            'narrowing narrows the page and changes no order\'s market: the unfiltered list is what it was',
        );
    }

    public function test_the_narrowed_list_is_as_long_as_the_markets_own_sales_figure_for_that_company(): void
    {
        $this->recordTheCompanies();
        DB::table('orders')->whereIn('id', [1, 2, 16])->update(['storefront_country' => 'SA', 'currency_code' => 'SAR', 'currency_rate' => '1']);

        $sales = collect($this->getJson(self::PREFIX . '/reports?market=SA', $this->bearer($this->ownerToken()))->json('data.sales.by_currency'))
            ->keyBy('legal_entity_id');

        foreach ([self::SAUDI_COMPANY => 2, self::EMIRATES_COMPANY => 1] as $company => $expected) {
            $listed = (array) $this->orders('?market=SA&legal_entity=' . $company)->json('data.orders');

            $this->assertCount($expected, $listed, "the list of company {$company}");
            $this->assertSame($expected, $sales[$company]['orders'] ?? null, "and the money figure above it counts the same orders for company {$company}");
        }
    }

    public function test_a_company_no_order_of_this_market_names_is_a_422_that_names_the_ones_they_do(): void
    {
        $this->recordTheCompanies();

        $response = $this->orders('?market=SA&legal_entity=4040');

        $response->assertStatus(422);
        $this->assertSame('invalid_legal_entity', $response->json('errors.0.code'));
        $this->assertSame([self::SAUDI_COMPANY, self::EMIRATES_COMPANY], $response->json('errors.0.valid'), 'the valid ids are the ones this market\'s own orders name');
        $this->assertNull($response->json('data'), 'a refused read lists nothing');
    }

    public function test_a_company_only_another_markets_orders_name_is_refused_for_this_one(): void
    {
        $this->recordTheCompanies();

        $response = $this->orders('?market=KW&legal_entity=' . self::SAUDI_COMPANY);

        $response->assertStatus(422);
        $this->assertSame('invalid_legal_entity', $response->json('errors.0.code'));
        $this->assertSame([], $response->json('errors.0.valid'), 'no order of Kuwait names a company, so there is nothing to narrow it to');
    }

    #[DataProvider('companiesThatAreNotOne')]
    public function test_a_legal_entity_that_is_not_an_id_is_the_same_422(string $asked): void
    {
        $this->recordTheCompanies();

        $response = $this->orders('?market=SA&legal_entity=' . $asked);

        $response->assertStatus(422);
        $this->assertSame('invalid_legal_entity', $response->json('errors.0.code'), "[{$asked}]");
    }

    /** @return array<string, list<string>> */
    public static function companiesThatAreNotOne(): array
    {
        return [
            'a word' => ['lavkoo'],
            'a negative id' => ['-1'],
            'a fraction' => ['1.5'],
            'zero' => ['0'],
            'a company of no market at all' => ['9999'],
            'an id with something after it' => ['1x'],
        ];
    }

    public function test_dividing_by_company_is_refused_where_an_order_records_none(): void
    {
        $this->assertFalse(Schema::hasColumn('orders', 'legal_entity_id'));

        $response = $this->orders('?market=SA&legal_entity=1');

        $response->assertStatus(409);
        $this->assertSame('order_legal_entity_not_recorded', $response->json('errors.0.code'));
        $this->assertNull($response->json('data.orders'), 'the narrowing is refused rather than ignored: the whole market under one company\'s name would be a claim this installation cannot make');
        $this->orders('?market=SA')->assertOk();
    }

    public function test_a_market_records_one_company_so_the_ids_a_list_takes_are_its_orders_own(): void
    {
        $this->recordTheCompanies();

        $second = null;

        try {
            DB::table('legal_entities')->insert(['country' => 'SA', 'legal_name' => 'A second Saudi company', 'status' => true, 'created_at' => now(), 'updated_at' => now()]);
        } catch (QueryException $refused) {
            $second = $refused;
        }

        $this->assertNotNull($second, 'legal_entities.country is unique: a market holding two companies is never two rows of the registry');
        $this->assertSame(
            [self::SAUDI_COMPANY, self::EMIRATES_COMPANY],
            $this->figures()->orderCompaniesOfMarket(market: 'SA', from: Carbon::parse('2026-10-19 00:00:00'), before: Carbon::parse('2026-11-18 00:00:00')),
            'so the set a Saudi list may be narrowed to is read from the orders and holds the Emirates company that sold one of them',
        );
    }

    public function test_narrowing_by_company_is_one_statement_too(): void
    {
        $this->recordTheCompanies();
        $this->addSaudiOrders(count: 60);
        DB::table('orders')->where('id', '>', 2000)->update(['legal_entity_id' => self::SAUDI_COMPANY]);

        $this->orders('?market=SA&legal_entity=' . self::SAUDI_COMPANY)->assertOk();
        $this->app->forgetScopedInstances();
        $statements = $this->statementsRunBy(fn () => $this->orders('?market=SA&legal_entity=' . self::SAUDI_COMPANY)->assertOk());

        $reads = array_values(array_filter(
            $this->withoutAuditTrail($this->withoutSchemaChecks($statements)),
            static fn (string $sql): bool => str_contains($sql, 'order_details'),
        ));

        $this->assertCount(2, $reads, 'the page and the set of ids it is validated against, and nothing else: ' . implode(' | ', $reads));
        foreach ($reads as $sql) {
            $this->assertStringContainsString('legal_entity_id', $sql);
        }
    }

    /**
     * The world the entity partition needs: the two columns production gets from their own migrations, one company recorded for each of two
     * countries, and a Saudi list whose orders name both of them.
     *
     * Orders 1 and 2 were sold by the Saudi company, order 16 by the Emirates company -- which is what a cross-border sale looks like in the one
     * place it can: the order's own column. Orders 3 and 14 record no company, as every order of an installation does before the migration runs.
     */
    private function recordTheCompanies(): void
    {
        foreach (['2026_11_26_100000_add_storefront_snapshot_to_orders_table', '2026_11_27_100100_add_legal_entity_to_orders_table', '2026_11_27_100000_create_legal_entities_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $this->assertTrue(Schema::hasColumn('orders', 'legal_entity_id'), 'the column under test has to be here, or the test proves nothing');

        DB::table('legal_entities')->insert([
            ['id' => self::SAUDI_COMPANY, 'country' => 'SA', 'legal_name' => 'Lavkoo Trading Company', 'trade_name' => 'Lavkoo Trading Co.', 'status' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => self::EMIRATES_COMPANY, 'country' => 'AE', 'legal_name' => 'Lavkoo Emirates', 'trade_name' => null, 'status' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('orders')->whereIn('id', [1, 2])->update(['legal_entity_id' => self::SAUDI_COMPANY]);
        DB::table('orders')->where('id', 16)->update(['legal_entity_id' => self::EMIRATES_COMPANY]);

        $this->app->forgetScopedInstances();
    }

    /**
     * The listed orders as id => company, in the order they were answered, so that a test asserts both who sold each and the order they came in.
     *
     * @return array<int, ?int>
     */
    private function companiesOfTheListedOrders(TestResponse $response): array
    {
        $listed = [];

        foreach ((array) $response->json('data.orders') as $order) {
            $listed[(int) $order['id']] = $order['legal_entity_id'] === null ? null : (int) $order['legal_entity_id'];
        }

        return $listed;
    }

    private function figures(): PlatformMarketFigures
    {
        return $this->app->make(PlatformMarketFigures::class);
    }

    /** @return list<int> */
    private function idsOf(string $market, ?string $token = null): array
    {
        return array_map('intval', array_column((array) $this->orders('?market=' . $market, $token)->json('data.orders'), 'id'));
    }

    private function restrictedTo(string $market): string
    {
        return $this->mintToken($this->platformAdmin(countries: [$market], grantOverrides: ['capabilities' => json_encode([PlatformAdminGrant::CAPABILITY_ORDERS])]));
    }

    /** More Saudi orders inside the default window, each of one line, so that paging and the statement bound have something to walk. */
    private function addSaudiOrders(int $count): void
    {
        for ($more = 1; $more <= $count; $more++) {
            $this->order(id: 2000 + $more, status: 'pending', at: '2026-11-0' . ($more % 7 + 1) . ' 10:00:00', products: [1]);
        }
    }

    /**
     * What a page costs, as a new request would run it: what the container shares for the length of a request is forgotten first, and the settings are
     * warm in both counts because the caller asks once before it measures.
     *
     * @return list<string>
     */
    private function readsOfOneFreshPage(): array
    {
        $this->orders('?market=SA')->assertOk();
        $this->app->forgetScopedInstances();
        $statements = $this->statementsRunBy(fn () => $this->orders('?market=SA')->assertOk());

        return array_values(array_filter(
            $this->withoutAuditTrail($this->withoutSchemaChecks($statements)),
            static fn (string $sql): bool => str_contains($sql, 'order_details'),
        ));
    }

    /**
     * A customer on every order, in every column of the orders table that names one, so that the test which says no person is in the answer has a
     * person to find. Returns the columns it wrote, so the test can say whether it proved anything.
     *
     * @return list<string>
     */
    private function nameTheCustomerOfEveryOrder(): array
    {
        $values = [];
        foreach (['customer_id' => 77, 'shipping_address' => 'King Fahd Road', 'billing_address' => 'King Fahd Road'] as $column => $value) {
            if (Schema::hasColumn('orders', $column)) {
                $values[$column] = $value;
            }
        }

        if ($values !== []) {
            DB::table('orders')->update($values);
        }

        return array_keys($values);
    }

    private function orders(string $query = '', ?string $token = null): TestResponse
    {
        return $this->getJson(self::URL . $query, $this->bearer($token ?? $this->ownerToken()));
    }

    /** The platform owner, with the capability this route wants: it is not one a grant holds by default. */
    private function ownerToken(): string
    {
        return $this->owner ??= $this->mintToken($this->platformAdminWithEveryCapability());
    }

    private function zulu(string $time): string
    {
        return Carbon::parse($time)->utc()->toIso8601ZuluString();
    }
}
