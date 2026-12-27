<?php

namespace Tests\Feature\Accounting;

use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\Admin;
use App\Models\OdooAccountMapping;
use App\Models\OdooPosting;
use App\Models\OdooReconciliation;
use App\Models\OperationalCostEntry;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooAccountMap;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Accounting\Odoo\OdooDraftBuilder;
use App\Services\Accounting\Odoo\OdooOutbox;
use App\Services\Accounting\Odoo\OdooPostingRun;
use App\Services\Accounting\Odoo\OdooThreeWayReconciliation;
use App\Services\Accounting\Odoo\OdooUndoLinks;
use App\Services\Staff\StaffCountryScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\CreatesOperationalCostData;

/**
 * Whose books an Odoo mapping is of, and whose figures an Odoo reconciliation holds (G1-12).
 *
 * Both used to name only the number ODOO gave the company, and every Odoo server numbers its first company 1. Here two companies keep their books on
 * two servers, each under the number 1, beside the platform-wide connection that has it too: which is the world in which one company's accounts used to
 * answer for the other's costs and one company's report used to replace the other's.
 *
 * Which employee is shown which of these rows is `ARestrictedEmployeeReachesOnlyTheirCountrysIntegrationSettingsTest`'s.
 */
class AnOdooRowBelongsToTheCompanyOfItsBooksTest extends AdminPagesTestCase
{
    use BuildsCompanyGatewayAccounts;
    use BuildsOdooWorld;
    use BuildsStaffScopeWorld;
    use CreatesOperationalCostData;

    private const MIGRATION = '2027_02_21_151900_add_legal_entity_to_odoo_mappings_and_reconciliations.php';

    private const TABLES = ['odoo_account_mappings', 'odoo_reconciliations'];

    private const FROM = '2026-11-01';

    private const TO = '2026-11-30';

    private int $kuwait;

    private int $saudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installTheCompanyAndAccountTables();
        $this->buildOdooSchema();
        $this->turnCompanyAccountsOn();
        Http::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00 UTC'));
        config(['odoo.enabled' => true, 'odoo.external_writes_enabled' => true, 'odoo.draft_creation_enabled' => true]);
        $this->kuwait = (int) $this->aCompanyIn('KW')->id;
        $this->saudi = (int) $this->aCompanyIn('SA')->id;
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    /* --------------------------------------------------------------------------------------- the migration */

    public function test_a_mapping_that_exists_is_filed_only_where_it_is_certain_whose_it_is(): void
    {
        $this->migration()->down();
        $this->aConnection(number: 70, company: $this->kuwait, openedOn: '2026-10-01');
        $this->aConnection(number: 1, company: $this->saudi, openedOn: '2026-10-01');
        $this->aConnection(number: 1, company: null, openedOn: '2026-10-01');
        $this->aConnection(number: 72, company: null, openedOn: '2026-10-01');
        $this->aConnection(number: null, company: $this->saudi, openedOn: '2026-10-01');
        $this->aRowAsItWas('odoo_account_mappings', id: 1, number: 70, writtenOn: '2026-10-05');
        $this->aRowAsItWas('odoo_account_mappings', id: 2, number: 70, writtenOn: '2026-09-01', fact: 'commission');
        $this->aRowAsItWas('odoo_account_mappings', id: 3, number: 1, writtenOn: '2026-10-05');
        $this->aRowAsItWas('odoo_account_mappings', id: 4, number: 72, writtenOn: '2026-10-05');
        $this->aRowAsItWas('odoo_account_mappings', id: 5, number: 99, writtenOn: '2026-10-05');

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame([
            1 => $this->kuwait, // one connection has the number, it names a company, and the row is not older than it
            2 => 0,             // written before there was such a connection, so through some other one
            3 => 0,             // two connections have the number
            4 => 0,             // the one that has it names no company
            5 => 0,             // nothing has it
        ], DB::table('odoo_account_mappings')->orderBy('id')->pluck('legal_entity_id', 'id')->map(static fn (mixed $company): int => (int) $company)->all());
    }

    /** A report that was stored before reports were built per company adds up everybody's costs, whichever connection it was built over. */
    public function test_a_report_that_exists_is_filed_under_no_company_and_the_companys_own_is_built_beside_it(): void
    {
        $this->migration()->down();
        $connection = $this->aConnection(number: 1, company: $this->kuwait, openedOn: '2026-10-01');
        $this->aRowAsItWas('odoo_reconciliations', id: 1, number: 1, writtenOn: '2026-10-05', fact: CostComponent::Shipping->value);
        DB::table('odoo_reconciliations')->update(['source_amount' => '147', 'ledger_amount' => '147']);
        $this->settledCost('100', account: $this->anAccountOf('KW'));
        $this->settledCost('40', account: $this->anAccountOf('SA'));
        $this->settledCost('7', account: null);

        $this->migration()->up();
        $this->reportOf($connection);

        $this->assertSame(
            [[0, '147.000000'], [$this->kuwait, '100.000000']],
            OdooReconciliation::query()->orderBy('legal_entity_id')->get()->map(static fn (OdooReconciliation $row): array => [$row->legal_entity_id, $row->ledger_amount])->all(),
        );
        $this->asAnEmployeeOf('KW');
        $this->assertSame(['100.000000'], OdooReconciliation::query()->pluck('ledger_amount')->all(), 'an employee of Kuwait reads the figures of Kuwait\'s company and no total of the others');
    }

    public function test_two_companies_hold_one_fact_of_one_number_and_one_company_holds_it_once(): void
    {
        foreach (self::TABLES as $table) {
            foreach ([0, $this->kuwait, $this->saudi] as $company) {
                $this->aRowAsItWas($table, id: 10 + $company, number: 1, writtenOn: '2026-10-05', company: $company);
            }
            $this->assertRefusedAsADuplicate(fn () => $this->aRowAsItWas($table, id: 90, number: 1, writtenOn: '2026-10-06', company: $this->kuwait), $table);
        }
    }

    /** Rolling back would leave nothing that says whose a row is, and the keys it puts back cannot hold two companies' rows of one number. */
    public function test_rolling_back_is_refused_while_a_row_of_either_table_names_a_company(): void
    {
        foreach (self::TABLES as $table) {
            $this->aRowAsItWas($table, id: 1, number: 1, writtenOn: '2026-10-05', company: $this->kuwait);

            try {
                $this->migration()->down();
                $this->fail("the rollback should have been refused for a row of {$table}");
            } catch (RuntimeException $refusal) {
                $this->assertStringContainsString("Rows of {$table} name the company", $refusal->getMessage());
            }
            foreach (self::TABLES as $untouched) {
                $this->assertTrue(Schema::hasColumn($untouched, 'legal_entity_id'), "{$untouched} was touched before {$table} was asked");
            }
            DB::table($table)->update(['legal_entity_id' => 0]);
        }

        $this->migration()->down();

        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'legal_entity_id'));
            $this->assertRefusedAsADuplicate(fn () => $this->aRowAsItWas($table, id: 2, number: 1, writtenOn: '2026-10-06'), $table . ' has the key it had');
        }
    }

    /** The code is deployed before the migration runs, and until then it writes and reads these rows as it always did. */
    public function test_before_the_migration_has_run_a_mapping_and_a_report_are_what_they_were(): void
    {
        $this->migration()->down();
        $connection = $this->aConnection(number: self::ODOO_COMPANY, company: null);
        $this->get(route('admin.accounting.odoo.mapping.index'))->assertOk();
        $this->post(route('admin.accounting.odoo.mapping.store'), ['fact_kind' => OdooAccountMapping::KIND_COST_COMPONENT, 'fact_code' => 'shipping', 'odoo_account_id' => 41, 'odoo_journal_id' => 7])->assertRedirect();
        OdooAccountMapping::query()->update(['approved_at' => now(), 'approved_by' => 1]);
        $this->settledCost('100', account: null);

        $report = $this->reportOf($connection);

        $this->assertSame(41, $this->accountOf('shipping', company: null));
        $this->assertSame(41, $this->accountOf('shipping', company: $this->kuwait), 'a table that names no company answers whoever asks');
        $this->assertSame(['100.000000', 1], [$report->ledger_amount, OdooReconciliation::count()]);
        $this->get(route('admin.accounting.odoo.reconciliation.index', ['from' => self::FROM, 'to' => self::TO]))->assertOk();
    }

    /* ---------------------------------------------------------------------------------- the chart it posts to */

    public function test_a_company_posts_through_its_own_accounts_and_never_through_anothers(): void
    {
        $this->aMappingOf('shipping', account: 52, company: null);
        $this->aMappingOf('shipping', account: 77, company: $this->saudi);
        $this->assertSame([52, 77, null], [$this->accountOf('shipping', null), $this->accountOf('shipping', $this->saudi), $this->accountOf('shipping', $this->kuwait)]);

        $this->aMappingOf('shipping', account: 41, company: $this->kuwait);
        $this->assertSame([52, 77, 41], [$this->accountOf('shipping', null), $this->accountOf('shipping', $this->saudi), $this->accountOf('shipping', $this->kuwait)]);
        $this->assertSame([41], app(OdooAccountMap::class)->accountsFor(self::ODOO_COMPANY, OdooAccountMapping::KIND_COST_COMPONENT, 'shipping', legalEntityId: $this->kuwait));
    }

    /** The run that posts asks for the accounts of the company whose books it writes: with none mapped it says which is missing, and nothing is sent. */
    public function test_the_posting_run_refuses_a_cost_its_own_company_has_not_mapped(): void
    {
        foreach ([null, $this->saudi] as $other) {
            $this->aMappingOf('shipping', account: self::ODOO_EXPENSE_ACCOUNT, company: $other);
            $this->aMappingOf(OdooAccountMapping::CODE_DEFAULT, account: self::ODOO_COUNTERPART_ACCOUNT, company: $other, kind: OdooAccountMapping::KIND_COUNTERPART);
        }
        $connection = $this->aWorkingConnectionOf($this->kuwait);
        $row = app(OdooOutbox::class)->enqueue($this->settledCost('100', account: $this->anAccountOf('KW')), self::ODOO_COMPANY);

        app(OdooPostingRun::class)->drain($connection, $this->odooPreflight(), limit: 10);

        $this->assertSame(['odoo_account_not_mapped:cost_component:shipping', null], [$row->fresh()->failure_code, $row->fresh()->odoo_move_id]);
        Http::assertNothingSent();
    }

    /* ------------------------------------------------------------------------- a mapping goes with its connection */

    public function test_a_mapping_is_filed_with_its_connection_when_the_books_are_given_a_company(): void
    {
        $connection = $this->aConnection(number: 1, company: null, openedOn: '2026-10-01');
        $this->aMappingOf('shipping', account: 41, company: null);

        app(OdooConnections::class)->attributeTo($connection, $this->kuwait);
        $this->assertSame([$this->kuwait, true], $this->theMapping(), 'books that had no name keep their approval: they are the same books');

        app(OdooConnections::class)->attributeTo($connection, $this->saudi);
        $this->assertSame([$this->saudi, false], $this->theMapping(), 'an approval was given for one company\'s books, and these are another\'s now');

        OdooAccountMapping::query()->update(['approved_at' => now(), 'approved_by' => 1]);
        app(OdooConnections::class)->attributeTo($connection, null);
        $this->assertSame([0, false], $this->theMapping());
    }

    public function test_a_mapping_stays_where_it_is_while_it_is_not_certain_whose_it_is(): void
    {
        $connection = $this->aConnection(number: 1, company: null, openedOn: '2026-10-01');
        $other = $this->aConnection(number: 1, company: null, openedOn: '2026-10-01');
        $this->aMappingOf('shipping', account: 41, company: null);

        app(OdooConnections::class)->attributeTo($connection, $this->kuwait);
        $this->assertSame([0, true], $this->theMapping(), 'another connection has the same number');

        $other->delete();
        app(OdooConnections::class)->attributeTo($connection, null);
        OdooAccountMapping::query()->update(['created_at' => '2026-09-01 00:00:00']);
        app(OdooConnections::class)->attributeTo($connection, $this->kuwait);
        $this->assertSame([0, true], $this->theMapping(), 'the row is older than the connection');

        app(OdooConnections::class)->attributeTo($connection, null);
        OdooAccountMapping::query()->update(['created_at' => '2026-10-05 00:00:00']);
        $this->aMappingOf('commission', account: 64, company: $this->kuwait);
        app(OdooConnections::class)->attributeTo($connection, $this->kuwait);
        $this->assertSame([0, true], $this->theMapping(), 'the company has a chart of its own already, and two are not made into one');
    }

    /* --------------------------------------------------------------------------------- whose figures a report holds */

    public function test_a_companys_report_holds_the_figures_of_its_own_accounts_and_the_platforms_holds_all(): void
    {
        $owners = ['KW' => ['100', $this->anAccountOf('KW')], 'SA' => ['40', $this->anAccountOf('SA')], 'nobody' => ['7', null]];
        foreach ($owners as [$amount, $account]) {
            $this->anApprovedInvoiceLine($amount, account: $account);
            app(OdooOutbox::class)->enqueue($this->settledCost($amount, account: $account), self::ODOO_COMPANY);
        }

        $reports = [
            'KW' => $this->reportOf($this->aConnection(number: 1, company: $this->kuwait)),
            'SA' => $this->reportOf($this->aConnection(number: 1, company: $this->saudi)),
            'platform' => $this->reportOf($this->aConnection(number: 1, company: null)),
        ];

        $figures = static fn (OdooReconciliation $report): array => [$report->legal_entity_id, $report->source_amount, $report->ledger_amount, $report->entries_not_posted];
        $this->assertSame([$this->kuwait, '100.000000', '100.000000', 1], $figures($reports['KW']->fresh()));
        $this->assertSame([$this->saudi, '40.000000', '40.000000', 1], $figures($reports['SA']->fresh()));
        $this->assertSame([0, '147.000000', '147.000000', 3], $figures($reports['platform']->fresh()), 'the platform-wide books are reconciled over everything, as they always were');
        $this->assertSame(3, OdooReconciliation::count(), 'one period, one number, and no report replaced another');
        Http::assertNothingSent();
    }

    /** An entry posted before its account changed company stands in the other company's Odoo, and its number there is some other entry here. */
    public function test_a_report_counts_only_the_entries_posted_into_its_own_books(): void
    {
        $account = $this->anAccountOf('SA');
        $row = app(OdooOutbox::class)->enqueue($this->settledCost('40', account: $account), self::ODOO_COMPANY);
        $row->forceFill(['state' => OdooPosting::POSTED, 'odoo_move_id' => 71, 'posted_at' => now()])->save();
        $this->assertSame($this->saudi, $row->legal_entity_id);
        SalesChannelAccount::query()->whereKey($account)->update(['legal_entity_id' => $this->kuwait]);

        $report = $this->reportOf($this->aConnection(number: 1, company: $this->kuwait))->fresh();

        $this->assertSame(['40.000000', 0, 0], [$report->ledger_amount, $report->entries_counted, $report->entries_not_posted]);
        $this->assertSame('0.000000', $report->odoo_amount, 'nothing of this company\'s was posted, so the other company\'s entry is not asked for');
        Http::assertNothingSent();
    }

    /** What an entry takes back is the same fact whoever starts the run: a queue row of another company's is not one that was never queued. */
    public function test_what_an_entry_takes_back_is_found_whoever_started_the_run(): void
    {
        $original = $this->settledCost('40', account: $this->anAccountOf('SA'));
        app(OdooOutbox::class)->enqueue($original, self::ODOO_COMPANY)->forceFill(['state' => OdooPosting::POSTED, 'odoo_move_id' => 71, 'posted_at' => now()])->save();
        $reversal = $this->settledCost('-40', account: $this->anAccountOf('KW'));
        $reversal->calc_inputs = ['reverses' => $original->id];
        $this->asAnEmployeeOf('KW');
        $this->assertSame(0, OdooPosting::count(), 'the lists of this employee do not hold the row');

        $this->assertSame(71, app(OdooUndoLinks::class)->for($reversal)->originalPosting?->odoo_move_id);
    }

    /* ----------------------------------------------------------------------------------------------- its money */

    public function test_a_company_is_reconciled_in_the_money_of_its_own_market(): void
    {
        $companies = ['KW' => $this->kuwait, 'SA' => $this->saudi];
        foreach (['KW' => 'KWD', 'SA' => 'SAR', 'AE' => 'AED', 'QA' => 'QAR', 'BH' => 'BHD', 'OM' => 'OMR'] as $country => $currency) {
            $company = $companies[$country] ?? (int) $this->aCompanyIn($country)->id;
            $this->aConnection(number: 1, company: $company);
            $this->assertSame($currency, $this->currencyOffered(['entity' => $company]), $country);
        }
        $this->aConnection(number: 1, company: null);
        $this->assertSame('SAR', $this->currencyOffered(), 'the platform-wide books keep the money of the platform');

        DB::table('legal_entities')->where('id', $this->kuwait)->update(['status' => false]);
        $this->forgetWhatWasRemembered();
        $this->assertSame('KWD', $this->currencyOffered(['entity' => $this->kuwait]), 'a company that stopped selling has its last months to reconcile, in its own money');
        $this->assertSame('USD', $this->currencyOffered(['entity' => $this->kuwait, 'currency' => 'USD']), 'and a currency somebody asks for is still theirs to ask');
    }

    /**
     * The ledger converts a cost into the platform's money beside the one it was charged in. The provider's document says what it was charged in, so
     * that is the money all three legs are read in: a period in which the three agree shows no difference.
     */
    public function test_a_converted_cost_is_compared_in_the_money_it_was_charged_in(): void
    {
        $this->aChartOf($this->kuwait);
        $connection = $this->aWorkingConnectionOf($this->kuwait);
        $account = $this->anAccountOf('KW');
        $this->anApprovedInvoiceLine('12.500', account: $account, currency: 'KWD');
        $this->anApprovedInvoiceLine('-2.250', account: $account, currency: 'KWD');
        $this->anApprovedInvoiceLine('40', account: $account);
        $this->postedInRiyals([
            71 => $this->aCostInDinars('12.500', inRiyals: '152.50', account: $account),
            72 => $this->aCostInDinars('-2.250', inRiyals: '-27.45', account: $account),
            73 => $this->settledCost('40', account: $account),
        ]);

        $offered = $this->currencyOffered(['entity' => $this->kuwait]);
        foreach ([$offered, 'SAR'] as $currency) {
            $this->post(route('admin.accounting.odoo.reconciliation.build', ['entity' => $this->kuwait]), ['from' => self::FROM, 'to' => self::TO, 'currency' => $currency])->assertRedirect();
        }

        $this->assertSame($this->kuwait, $connection->legal_entity_id);
        $this->assertSame('KWD', $offered);
        $this->assertSame(['10.250000', '10.250000', '10.250000', 2, true], $this->legsOf('KWD'));
        $this->assertSame(['40.000000', '40.000000', '40.000000', 1, true], $this->legsOf('SAR'), 'and a cost charged in riyals is no part of the figure in dinars, nor the other way round');
    }

    /** Somebody may change a line in Odoo itself. A figure in some other money is not one to compare, so the leg says that it was not read. */
    public function test_an_odoo_line_in_some_other_money_is_not_added_to_the_figure(): void
    {
        $this->aChartOf($this->kuwait);
        $connection = $this->aWorkingConnectionOf($this->kuwait);
        $this->postedInRiyals([71 => $this->aCostInDinars('12.500', inRiyals: '152.50', account: $this->anAccountOf('KW'))], changed: ['currency_id' => [self::ODOO_FOREIGN_CURRENCY_ID, 'USD']]);

        $report = $this->reportOf($connection, currency: 'KWD')->fresh();

        $this->assertSame(['12.500000', null, null], [$report->ledger_amount, $report->odoo_amount, $report->odoo_read_at]);
    }

    /* ------------------------------------------------------------------------------------------------ the screens */

    public function test_a_list_that_holds_the_rows_of_several_companies_says_whose_each_is(): void
    {
        $pages = ['mapping' => [], 'reconciliation' => ['from' => self::FROM, 'to' => self::TO]];
        $this->aConnection(number: 1, company: null);
        $this->aMappingOf('shipping', account: 52, company: null);
        $this->aReport(company: null);
        foreach ($pages as $page => $query) {
            $this->assertStringNotContainsString('Trading Co.', $this->screen($page, $query), "{$page}: one set of books has no name to print");
        }

        $this->aMappingOf('shipping', account: 41, company: $this->kuwait);
        $this->aReport(company: $this->kuwait);
        foreach ($pages as $page => $query) {
            $this->assertSame(1, substr_count($this->screen($page, $query), 'Lavkoo KW Trading Co.'), $page);
        }
    }

    /** A connection that names nobody IS the platform-wide one, so one made for a company that is refused would have been everybody's. */
    public function test_a_company_that_is_refused_leaves_no_connection_behind(): void
    {
        $this->post(route('admin.accounting.odoo.settings'), ['base_url' => 'https://books.example.test', 'legal_entity_id' => 4242])->assertRedirect();

        $this->assertSame(0, SalesChannelAccount::query()->where('channel', 'odoo')->count());
        $this->assertToastContains('That company is not active in the register');
    }

    /** Which of Odoo's two APIs a server speaks is learned by the connection test, and a changed key forgets it: until then a screen that reads says which step is missing. */
    public function test_a_screen_that_reads_odoo_before_the_connection_was_tested_says_so(): void
    {
        $connection = $this->aConnection(number: self::ODOO_COMPANY, company: $this->kuwait);
        $this->aMappingOf(CostComponent::Shipping->value, account: 41, company: $this->kuwait);
        app(OdooOutbox::class)->enqueue($this->settledCost('100', account: $this->anAccountOf('KW')), self::ODOO_COMPANY)
            ->forceFill(['state' => OdooPosting::POSTED, 'odoo_move_id' => 71, 'posted_at' => now()])->save();

        $books = ['entity' => $connection->legal_entity_id];
        $this->post(route('admin.accounting.odoo.mapping.read', $books))->assertRedirect();
        $this->assertToastContains('run the connection test first');

        $this->forgetToasts();
        $this->post(route('admin.accounting.odoo.reconciliation.build', $books), ['from' => self::FROM, 'to' => self::TO, 'currency' => 'SAR'])->assertRedirect();
        $this->assertToastContains('run the connection test first');
        Http::assertNothingSent();
    }

    /** The accounting connection is kept beside the channel accounts and is no channel: its page is the Odoo screen, and no channel action is taken on it. */
    public function test_the_accounting_connection_has_its_own_screen_and_takes_no_channel_action(): void
    {
        $ofTheCompany = $this->aConnection(number: 1, company: $this->kuwait);
        $platformWide = $this->aConnection(number: 1, company: null);
        $before = DB::table('sales_channel_accounts')->orderBy('id')->get()->toArray();

        $this->get(route('admin.sales-channels.accounts.show', $ofTheCompany))->assertRedirect(route('admin.accounting.odoo.index', ['entity' => $this->kuwait]));
        $this->get(route('admin.sales-channels.accounts.show', $platformWide))->assertRedirect(route('admin.accounting.odoo.index'));
        foreach ([
            'update' => [[], ['name' => 'Renamed']],
            'test' => [[], []],
            'sync' => [['resource' => 'orders'], []],
            'publish' => [['kind' => 'stock'], []],
            'webhook' => [[], []],
            'webhook.list' => [[], []],
            'lookup' => [['kind' => 'carrier-codes'], []],
        ] as $action => [$with, $fields]) {
            $this->post(route('admin.sales-channels.accounts.' . $action, ['account' => $ofTheCompany->id] + $with), $fields)->assertNotFound();
        }

        $this->assertEquals($before, DB::table('sales_channel_accounts')->orderBy('id')->get()->toArray());
        Http::assertNothingSent();
    }

    /* --------------------------------------------------------------------------------------------------- helpers */

    private function migration(): object
    {
        return require database_path('migrations/' . self::MIGRATION);
    }

    private function aConnection(?int $number, ?int $company, string $openedOn = '2026-10-01'): SalesChannelAccount
    {
        $connection = SalesChannelAccount::create([
            'channel' => 'odoo', 'name' => 'Books', 'accounting_destination' => 'odoo', 'capabilities' => ['connection_test', 'financial_reconciliation'],
            'settings' => ['base_url' => 'https://books.example.test', 'company_id' => $number],
        ]);
        $connection->forceFill(['legal_entity_id' => $company, 'created_at' => $openedOn . ' 00:00:00'])->save();

        return $connection->fresh();
    }

    /** One that is signed in, switched on and approved, as a run that posts needs it. */
    private function aWorkingConnectionOf(int $company): SalesChannelAccount
    {
        $connection = $this->odooConnection();
        $connection->forceFill(['legal_entity_id' => $company, 'settings' => array_replace((array) $connection->settings, ['company_id' => self::ODOO_COMPANY])])->save();

        return $connection->fresh();
    }

    /** A selling account of a country's company, through the service that stores one. */
    private function anAccountOf(string $country): int
    {
        $account = SalesChannelAccount::create(['channel' => 'noon', 'name' => "noon {$country}", 'external_account_id' => "partner-{$country}-" . random_int(1, 999999), 'settings' => ['country_code' => strtolower($country)]]);
        $account->forceFill(['legal_entity_id' => $country === 'KW' ? $this->kuwait : $this->saudi])->save();

        return (int) $account->id;
    }

    private function settledCost(string $amount, ?int $account): OperationalCostEntry
    {
        return $this->recordCost(CostState::Actual, $amount, CostComponent::Shipping, '2026-11-10', ['accountId' => $account]);
    }

    /** A cost charged in dinars, with the figure the ledger converted it to for the platform's own books beside it. */
    private function aCostInDinars(string $amount, string $inRiyals, int $account): OperationalCostEntry
    {
        $entry = $this->recordCost(CostState::Actual, $amount, CostComponent::Shipping, '2026-11-10', ['accountId' => $account, 'currency' => 'KWD']);
        $entry->forceFill(['fx_rate' => '12.2', 'base_amount' => $inRiyals, 'base_currency' => 'SAR'])->saveQuietly();

        return $entry->fresh();
    }

    private function aChartOf(int $company): void
    {
        $this->aMappingOf(CostComponent::Shipping->value, account: self::ODOO_EXPENSE_ACCOUNT, company: $company);
        $this->aMappingOf(OdooAccountMapping::CODE_DEFAULT, account: self::ODOO_COUNTERPART_ACCOUNT, company: $company, kind: OdooAccountMapping::KIND_COUNTERPART);
    }

    /**
     * Entries that stand in an Odoo whose books are kept in riyals, each with the lines the platform's own builder drafts for it. The Odoo answers a
     * search with the lines of the entries and with the fields that were asked for, as a real one does.
     *
     * @param array<int, OperationalCostEntry> $entries by the number Odoo gave each
     * @param array<string, mixed> $changed what somebody changed on every line since
     */
    private function postedInRiyals(array $entries, array $changed = []): void
    {
        $preflight = $this->odooPreflight(currencies: ['SAR' => self::ODOO_CURRENCY_ID, 'KWD' => 9], currencyDecimals: ['SAR' => 2, 'KWD' => 3]);
        $lines = [];

        foreach ($entries as $number => $entry) {
            app(OdooOutbox::class)->enqueue($entry, self::ODOO_COMPANY)->forceFill(['state' => OdooPosting::POSTED, 'odoo_move_id' => $number, 'posted_at' => now()])->save();
            $drafted = app(OdooDraftBuilder::class)->forCostEntry($entry, $preflight, legalEntityId: $this->kuwait);
            $this->assertTrue($drafted->isReady(), implode(', ', $drafted->refusals));
            $line = $drafted->draft->lines[0];
            $lines[$number] = $changed + [
                'debit' => $line->debit, 'credit' => $line->credit, 'move_id' => [$number, "MISC/{$number}"], 'account_id' => [$line->accountId, 'Shipping expense'],
                'currency_id' => $line->currencyId === null ? [self::ODOO_CURRENCY_ID, 'SAR'] : [$line->currencyId, 'KWD'],
                // Odoo's older versions leave this empty on a line that names no other currency.
                'amount_currency' => $line->amountCurrency ?? 0.0,
            ];
        }

        // The first stub that matches answers, and the one of setUp() matches everything.
        Http::swap(new HttpFactory());
        Http::preventStrayRequests();
        Http::fake([self::ODOO_OBJECT => function (ClientRequest $request) use ($lines) {
            $asked = array_filter($lines, static fn (int $number): bool => str_contains($request->body(), "<int>{$number}</int>"), ARRAY_FILTER_USE_KEY);
            $given = static fn (array $line): array => array_filter($line, static fn (string $field): bool => str_contains($request->body(), "<string>{$field}</string>"), ARRAY_FILTER_USE_KEY);

            return Http::response($this->odooXml(array_values(array_map($given, $asked))));
        }]);
    }

    /** @return list<mixed> what the three books say of the shipping cost in this money, how many entries of Odoo that is, and whether they agree */
    private function legsOf(string $currency): array
    {
        $report = OdooReconciliation::query()->where(['currency' => $currency, 'fact_kind' => CostComponent::Shipping->value])->sole();

        return [$report->source_amount, $report->ledger_amount, $report->odoo_amount, $report->entries_counted, $report->agrees()];
    }

    private function anApprovedInvoiceLine(string $amount, ?int $account, string $currency = 'SAR'): void
    {
        $invoice = DB::table('operational_cost_invoices')->insertGetId([
            'seller_id' => 0, 'kind' => 'service', 'party_type' => 'sales_channel', 'account_id' => $account, 'provider_code' => 'noon', 'party_name' => 'noon', 'invoice_number' => "INV-{$amount}",
            'invoice_date' => '2026-11-30', 'currency' => $currency, 'total' => $amount, 'status' => 'approved', 'source' => 'manual', 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('operational_cost_invoice_items')->insert([
            'invoice_id' => $invoice, 'line_no' => 1, 'dedupe_key' => "line-{$invoice}", 'cost_component' => CostComponent::Shipping->value, 'amount' => $amount, 'currency' => $currency,
            'service_date' => '2026-11-10', 'match_status' => 'unmatched', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function aMappingOf(string $fact, int $account, ?int $company, string $kind = OdooAccountMapping::KIND_COST_COMPONENT): void
    {
        OdooAccountMapping::create([
            'legal_entity_id' => $company ?? 0, 'odoo_company_id' => self::ODOO_COMPANY, 'fact_kind' => $kind, 'fact_code' => $fact, 'odoo_account_id' => $account, 'odoo_journal_id' => self::ODOO_JOURNAL,
            'approved_by' => 1, 'approved_at' => now(), 'verified_at' => now(),
        ]);
    }

    private function accountOf(string $fact, ?int $company): ?int
    {
        return app(OdooAccountMap::class)->for(self::ODOO_COMPANY, OdooAccountMapping::KIND_COST_COMPONENT, $fact, '', 'SAR', legalEntityId: $company)?->odoo_account_id;
    }

    /** @return array{0: int, 1: bool} whose the shipping mapping is, and whether it is approved */
    private function theMapping(): array
    {
        $mapping = OdooAccountMapping::query()->where('fact_code', 'shipping')->sole();

        return [$mapping->legal_entity_id, $mapping->isApproved()];
    }

    private function reportOf(SalesChannelAccount $connection, string $currency = 'SAR'): OdooReconciliation
    {
        return app(OdooThreeWayReconciliation::class)->build($connection, CarbonImmutable::parse(self::FROM), CarbonImmutable::parse(self::TO), CostComponent::Shipping->value, $currency);
    }

    private function aReport(?int $company): void
    {
        $this->aRowAsItWas('odoo_reconciliations', id: 20 + (int) $company, number: 1, writtenOn: '2026-12-01', company: $company ?? 0);
    }

    /** A row of either table with nothing in it but what its key and its age are read from; a company only where one is given, so it fits the table as it was. */
    private function aRowAsItWas(string $table, int $id, int $number, string $writtenOn, ?int $company = null, string $fact = 'shipping'): void
    {
        DB::table($table)->insert(['id' => $id, 'odoo_company_id' => $number, 'created_at' => $writtenOn . ' 00:00:00', 'updated_at' => $writtenOn . ' 00:00:00'] + ($table === 'odoo_account_mappings'
            ? ['fact_kind' => OdooAccountMapping::KIND_COST_COMPONENT, 'fact_code' => $fact, 'odoo_account_id' => 41, 'odoo_journal_id' => 7]
            : ['period_start' => self::FROM, 'period_end' => self::TO, 'currency' => 'SAR', 'fact_kind' => $fact])
            + ($company === null ? [] : ['legal_entity_id' => $company]));
    }

    private function assertRefusedAsADuplicate(callable $write, string $what): void
    {
        try {
            $write();
            $stored = true;
        } catch (UniqueConstraintViolationException) {
            $stored = false;
        }

        $this->assertFalse($stored, "{$what}: a second row of one fact was stored");
    }

    /** @param array<string, mixed> $query */
    private function screen(string $page, array $query = []): string
    {
        return (string) $this->get(route("admin.accounting.odoo.{$page}.index", $query))->assertOk()->getContent();
    }

    /** @param array<string, mixed> $query */
    private function currencyOffered(array $query = []): string
    {
        return $this->get(route('admin.accounting.odoo.reconciliation.index', $query))->assertOk()->viewData('currency');
    }

    private function asAnEmployeeOf(string $country): void
    {
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        DB::table('admins')->insert(['id' => 41, 'name' => 'Hand', 'email' => 'hand@example.test', 'admin_role_id' => 5]);
        $this->giveCountries(adminId: 41, countries: [$country]);
        app(StaffCountryScope::class)->bind(request: request(), admin: Admin::findOrFail(41));
    }
}
