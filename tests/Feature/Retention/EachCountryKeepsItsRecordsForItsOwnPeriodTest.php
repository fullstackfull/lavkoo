<?php

namespace Tests\Feature\Retention;

use App\Http\Controllers\Admin\Settings\DatabaseSettingController;
use App\Services\Platform\Policy;
use App\Services\Platform\PolicyRegistry;
use App\Services\Retention\HistoricalRecords;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\DrivesASecondApprover;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * How long a record is kept is written down for each country and each kind of record, on the screen of the operating rules (I-861, R-105; the owner's decision 7
 * of 2026-12-24). Every one of them ships without end, a number written for one country moves no other, and writing it removes nothing.
 *
 * That nothing removes such a row by its age is read in the code by `NoJobRemovesAHistoricalRecordByItsAgeTest`, and the one command that may be told to is
 * driven by `AuditPruneCommandTest`.
 */
class EachCountryKeepsItsRecordsForItsOwnPeriodTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use DrivesASecondApprover;
    use RestoresLanguageFiles;

    private const GROUP = 'record_keeping';

    private const MASTER = 1;

    private const KINDS = [HistoricalRecords::AUDIT_TRAIL, HistoricalRecords::LEDGERS, HistoricalRecords::STOCK_MOVEMENTS, HistoricalRecords::ORDERS];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openThePanel();
        $this->buildAuditLogTable();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_as_shipped_every_country_keeps_every_kind_of_record_without_end(): void
    {
        $this->assertCount(6, StorefrontCountry::served());

        foreach (self::KINDS as $kind) {
            $this->assertSame(StorefrontCountry::served(), $this->records()->countriesThatKeepWithoutEnd($kind), $kind);
            $this->assertNull($this->records()->daysEveryCountryKeeps($kind), $kind);
        }
    }

    public function test_a_number_for_one_country_and_one_kind_moves_no_other_country_and_no_other_kind(): void
    {
        $this->theScreenSaves(['records_kept_days_orders' => ['SA' => '3650']]);

        $this->assertSame(['SA' => 3650], $this->daysWritten('records_kept_days_orders'));
        $this->assertSame(array_values(array_diff(StorefrontCountry::served(), ['SA'])), $this->records()->countriesThatKeepWithoutEnd(HistoricalRecords::ORDERS));
        $this->assertNull($this->records()->daysEveryCountryKeeps(HistoricalRecords::ORDERS), 'one country has said how long, and five have not');
        foreach ([HistoricalRecords::AUDIT_TRAIL, HistoricalRecords::LEDGERS, HistoricalRecords::STOCK_MOVEMENTS] as $otherKind) {
            $this->assertSame(StorefrontCountry::served(), $this->records()->countriesThatKeepWithoutEnd($otherKind), $otherKind);
        }
    }

    /** Once every country has said how long, what no country keeps any more is what the longest of them has let go. */
    public function test_a_record_is_kept_by_every_country_for_the_longest_of_their_periods(): void
    {
        $this->theScreenSaves(['records_kept_days_audit_trail' => array_combine(StorefrontCountry::served(), [3650, 1825, 2555, 3651, 1, 3000])]);

        $this->assertSame([], $this->records()->countriesThatKeepWithoutEnd(HistoricalRecords::AUDIT_TRAIL));
        $this->assertSame(3651, $this->records()->daysEveryCountryKeeps(HistoricalRecords::AUDIT_TRAIL));
    }

    public function test_the_change_is_on_record_with_who_made_it_and_what_stood_there_before(): void
    {
        $this->theScreenSaves(['records_kept_days_ledgers' => ['KW' => '3650']]);
        $this->theScreenSaves(['records_kept_days_ledgers' => ['KW' => '1825', 'AE' => '1825']]);

        $lines = DB::table('audit_logs')->where('action', 'platform.policy_updated')->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertSame([self::MASTER, self::MASTER], $lines->pluck('actor_id')->map(static fn (mixed $id): int => (int) $id)->all());
        $this->assertSame(['records_kept_days_ledgers' => []], json_decode($lines[0]->before, true));
        $this->assertEquals(['records_kept_days_ledgers' => ['KW' => 3650]], json_decode($lines[1]->before, true), 'MySQL keeps the keys of a JSON column in its own order');
        $this->assertEquals(['records_kept_days_ledgers' => ['AE' => 1825, 'KW' => 1825]], json_decode($lines[1]->after, true), 'MySQL keeps the keys of a JSON column in its own order');
    }

    public function test_an_empty_field_is_a_country_that_keeps_the_record_without_end(): void
    {
        $this->theScreenSaves(['records_kept_days_orders' => ['SA' => '3650', 'QA' => '1825']]);
        $this->theScreenSaves(['records_kept_days_orders' => ['SA' => '', 'QA' => '1825']]);

        $this->assertSame(['QA' => 1825], $this->daysWritten('records_kept_days_orders'));
        $this->assertContains('SA', $this->records()->countriesThatKeepWithoutEnd(HistoricalRecords::ORDERS));
    }

    /** @return array<string, array{0: mixed}> */
    public static function whatIsNoPeriod(): array
    {
        return [
            'nought days' => [['SA' => '0']],
            'fewer than none' => [['SA' => '-30']],
            'longer than a century' => [['SA' => '36501']],
            'a word' => [['SA' => 'ten years']],
            'part of a day' => [['SA' => '30.5']],
            'a country the platform has no shop in' => [['SA' => '30', 'ZZ' => '30']],
            'one number for all of them' => ['3650'],
        ];
    }

    #[DataProvider('whatIsNoPeriod')]
    public function test_what_is_no_period_is_refused_and_nothing_of_the_form_is_saved(mixed $given): void
    {
        $answer = $this->signedInAs(self::MASTER)->post($this->screen(), ['records_kept_days_orders' => $given, 'records_kept_days_ledgers' => ['SA' => '3650']] + $this->asShown());

        $this->assertNotSame([], array_filter(array_keys($answer->baseResponse->getSession()->get('errors')->getMessages()), static fn (string $field): bool => str_starts_with($field, 'records_kept_days_orders')));
        $this->assertSame(0, DB::table('business_settings')->where('type', 'like', 'records_kept_days_%')->count());
    }

    /** A row written by hand, or by a release that knew another country: what cannot be read as days keeps the record, because that is the answer that loses nothing. */
    public function test_a_stored_figure_that_is_no_number_of_days_is_a_country_that_keeps_the_record_without_end(): void
    {
        $this->theShopSets('records_kept_days_orders', json_encode(['SA' => 0, 'AE' => 'soon', 'ZZ' => 10, 'KW' => '30', 'QA' => -4, 'BH' => 999999]));
        $this->assertSame(['KW' => 30, 'BH' => 36500], array_replace(['KW' => null, 'BH' => null], app(Policy::class)->get('records_kept_days_orders')));

        foreach (['', '5', 'null', '[]', '"SA"', '{'] as $unreadable) {
            $this->theShopSets('records_kept_days_orders', $unreadable);
            app()->forgetInstance(Policy::class);
            $this->assertSame(StorefrontCountry::served(), $this->records()->countriesThatKeepWithoutEnd(HistoricalRecords::ORDERS), $unreadable);
        }
    }

    public function test_the_screen_asks_each_country_for_each_kind_and_a_market_that_joins_is_asked_like_the_others(): void
    {
        config(['gcc.storefronts.countries.JO' => ['path_prefix' => 'jo', 'currency' => 'JOD', 'active' => false]]);

        $page = (string) $this->signedInAs(self::MASTER)->get(route('admin.settings.policies.group', ['group' => self::GROUP]))->assertOk()->getContent();

        $this->assertContains('JO', StorefrontCountry::served());
        foreach (PolicyRegistry::keysIn(self::GROUP) as $key) {
            foreach (StorefrontCountry::served() as $country) {
                $this->assertSame(1, substr_count($page, 'name="' . $key . '[' . $country . ']"'), "{$key} for {$country}");
            }
        }
        $this->assertStringContainsString(e(translate('each_country_keeps_each_kind_of_record_for_its_own_number_of_days_and_nothing_is_removed_by_itself_when_they_have_passed')), $page);
        $this->assertStringContainsString('placeholder="' . e(translate('without_end')) . '"', $page);
    }

    public function test_writing_a_period_down_removes_nothing(): void
    {
        DB::table('audit_logs')->insert(['action' => 'settlement.approved', 'created_at' => '2019-01-01 00:00:00', 'updated_at' => '2019-01-01 00:00:00']);

        $this->theScreenSaves(array_fill_keys(PolicyRegistry::keysIn(self::GROUP), array_fill_keys(StorefrontCountry::served(), '1')));

        $this->assertSame(1, DB::table('audit_logs')->where('created_at', '<', '2020-01-01')->count());
        $this->assertSame(1, $this->records()->daysEveryCountryKeeps(HistoricalRecords::AUDIT_TRAIL));
    }

    /** The screen that empties tables could empty each of these but the two customer ledgers, the audit trail that says who emptied them among them. */
    public function test_the_screen_that_empties_tables_offers_no_historical_table_and_empties_none(): void
    {
        $kept = [...HistoricalRecords::tables(), 'customer_marketing_consents', 'storefront_legal_acceptances', 'storefront_legal_documents'];
        foreach ([...$kept, 'deletable_rows'] as $table) {
            Schema::dropIfExists($table);
            Schema::create($table, static fn (Blueprint $columns) => $columns->id());
            DB::table($table)->insert(['id' => 1]);
        }

        $offered = app(DatabaseSettingController::class)->index(Request::create('/admin/database-settings'))->getData()['tables'];
        app(DatabaseSettingController::class)->delete(Request::create('/admin/database-settings/delete', 'POST', ['tables' => [...$kept, 'deletable_rows']]));

        $this->assertSame([], array_values(array_intersect($offered, $kept)));
        $this->assertContains('deletable_rows', $offered);
        $this->assertSame(0, DB::table('deletable_rows')->count(), 'what may be emptied still is');
        foreach ($kept as $table) {
            $this->assertSame(1, DB::table($table)->count(), $table);
        }
    }

    /** A name that is misspelt protects no table, so each is looked up in the register of every table the platform has. */
    public function test_each_table_is_one_the_platform_has_and_is_of_one_kind(): void
    {
        $theFourKindsBeginWith = ['audit_logs', 'platform_admin_audit_logs', 'wallet_transactions', 'loyalty_point_transactions', 'vendor_ledger_entries', 'order_transactions', 'stock_movements', 'orders', 'order_details'];
        $this->assertSame([], array_values(array_diff($theFourKindsBeginWith, HistoricalRecords::tables())));

        $register = json_decode((string) file_get_contents(base_path('docs/gcc/table-ownership.json')), true);
        $tablesOfThePlatform = array_keys($register['tables'] + $register['tables_of_the_installation']['tables'] + $register['given_an_owner_by_this_programme']);

        $this->assertSame([], array_values(array_diff(HistoricalRecords::tables(), $tablesOfThePlatform)));
        $this->assertSame(array_unique(HistoricalRecords::tables()), HistoricalRecords::tables());
    }

    /** @param array<string, array<string, string|int>> $periods */
    private function theScreenSaves(array $periods): void
    {
        $this->signedInAs(self::MASTER)->post($this->screen(), $periods + $this->asShown())->assertSessionHasNoErrors();
        app()->forgetInstance(Policy::class);
    }

    /** @return array<string, array<string, string|int>> what the screen shows of every field of the page, an empty one for a country that has no number */
    private function asShown(): array
    {
        return array_map(static fn (array $days): array => $days + array_fill_keys(StorefrontCountry::served(), ''), app()->make(Policy::class)->all(self::GROUP));
    }

    private function screen(): string
    {
        return route('admin.settings.policies.update', ['group' => self::GROUP]);
    }

    /** @return array<string, int> */
    private function daysWritten(string $key): array
    {
        return json_decode((string) DB::table('business_settings')->where('type', $key)->value('value'), true);
    }

    private function records(): HistoricalRecords
    {
        return app()->make(HistoricalRecords::class);
    }
}
