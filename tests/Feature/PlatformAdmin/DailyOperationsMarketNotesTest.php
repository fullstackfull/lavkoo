<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformMarketNotes;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsPlatformMarketData;

/**
 * L2-4 of GCC-20's daily operations: a note on one market's operational log, for the next operator.
 *
 * **It changes nothing anybody acts on, and that is the first thing asked here**: the settings, the markets, the catalogue and the orders are held
 * byte for byte across a note being written, so the mildest act of this class cannot quietly become a setting. The rest is what the owner asked of
 * every act of the class -- one market, the capability apart from the reads, the class above the capability, the second factor on the write and not on
 * the read, the employee's own country scope, and the refusals read one by one.
 *
 * **The trail records the note's id and its LENGTH, never its text.** The trail's context has always held identifiers and the few parameters the API
 * takes and never a value the request carried, and a handover note is a value the request carried. That rule is why this slice has a table of its own
 * rather than writing into the trail, and the last case below is what holds it.
 */
class DailyOperationsMarketNotesTest extends PlatformAdminTestCase
{
    use SeedsPlatformMarketData;

    private const NOTES = self::PREFIX . '/market-notes';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    public function test_an_operator_of_the_market_writes_a_note_and_the_row_and_the_list_both_hold_it(): void
    {
        $operator = $this->operator(countries: ['KW']);

        $response = $this->postJson(self::NOTES . '?market=KW', ['note' => 'Courier late, chased them at 11'], $this->bearer($operator['token']))->assertOk();

        $this->assertSame('KW', $response->json('data.market'));
        $this->assertSame($operator['admin']['id'], $response->json('data.written_by'));
        $this->assertSame('Courier late, chased them at 11', $response->json('data.note'));

        $row = DB::table(PlatformMarketNotes::TABLE)->latest('id')->first();
        $this->assertNotNull($row);
        $this->assertSame('KW', $row->storefront_country);
        $this->assertSame($operator['admin']['id'], (int) $row->written_by);
        $this->assertSame('Courier late, chased them at 11', $row->note);

        $page = $this->getJson(self::NOTES . '?market=KW', $this->bearer($operator['token']))->assertOk();
        $this->assertSame(['Courier late, chased them at 11'], array_column($page->json('data'), 'note'));
        $this->assertSame(1, $page->json('meta.total'));
    }

    /** THE SENTENCE THE ROW OF THE CANDIDATE LIST IS BUILT ON: it appends a line nothing acts on. */
    public function test_writing_a_note_changes_no_setting_no_market_and_no_row_of_the_shop(): void
    {
        $operator = $this->operator(countries: null);
        $settings = DB::table('business_settings')->orderBy('id')->get()->toJson();
        $products = DB::table('products')->orderBy('id')->get()->toJson();
        $orders = DB::table('orders')->orderBy('id')->get()->toJson();

        $this->postJson(self::NOTES . '?market=SA', ['note' => 'Nothing here changes a setting'], $this->bearer($operator['token']))->assertOk();

        $this->assertSame($settings, DB::table('business_settings')->orderBy('id')->get()->toJson(), 'the note wrote a setting');
        $this->assertSame($products, DB::table('products')->orderBy('id')->get()->toJson(), 'the note wrote to the catalogue');
        $this->assertSame($orders, DB::table('orders')->orderBy('id')->get()->toJson(), 'the note wrote to an order');
    }

    public function test_one_market_only_and_another_market_s_log_is_refused(): void
    {
        $kuwait = $this->operator(countries: ['KW']);

        foreach ([['GET', self::NOTES . '?market=AE'], ['POST', self::NOTES . '?market=AE']] as [$method, $uri]) {
            $this->json($method, $uri, ['note' => 'not mine to write'], $this->bearer($kuwait['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'market_not_allowed');
        }

        foreach ([['GET', self::NOTES . '?market=all'], ['POST', self::NOTES . '?market=all'], ['POST', self::NOTES]] as [$method, $uri]) {
            $this->json($method, $uri, ['note' => 'which market?'], $this->bearer($kuwait['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'one_market_only');
        }

        $this->assertSame(0, DB::table(PlatformMarketNotes::TABLE)->count(), 'the refusals wrote nothing');
    }

    /** A market's log is only one market's: a note of one is in no other's list. */
    public function test_a_note_of_one_market_is_in_no_other_market_s_log(): void
    {
        $operator = $this->operator(countries: null);

        $this->postJson(self::NOTES . '?market=KW', ['note' => 'Kuwait only'], $this->bearer($operator['token']))->assertOk();

        $this->assertSame(['Kuwait only'], array_column($this->getJson(self::NOTES . '?market=KW', $this->bearer($operator['token']))->assertOk()->json('data'), 'note'));
        $this->assertSame([], $this->getJson(self::NOTES . '?market=SA', $this->bearer($operator['token']))->assertOk()->json('data'));
        $this->assertSame(0, $this->getJson(self::NOTES . '?market=SA', $this->bearer($operator['token']))->assertOk()->json('meta.total'));
    }

    public function test_a_level_one_grant_holding_every_capability_reaches_neither_the_log_nor_the_note(): void
    {
        $monitor = $this->operator(countries: null, level: PlatformAdminGrant::LEVEL_MONITOR);

        foreach ([['GET', self::NOTES . '?market=SA'], ['POST', self::NOTES . '?market=SA']] as [$method, $uri]) {
            $this->json($method, $uri, ['note' => 'a monitor wrote this'], $this->bearer($monitor['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'level_not_allowed');
        }

        $this->assertSame(0, DB::table(PlatformMarketNotes::TABLE)->count());
    }

    /** The key is apart from `configuration` and `markets`: reading a market's setup is not writing on its log. */
    public function test_the_capability_is_asked_for_as_well_as_the_level_and_the_market_reads_do_not_buy_it(): void
    {
        foreach ([
            array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [PlatformAdminGrant::CAPABILITY_MARKET_NOTES])),
            ['markets', PlatformAdminGrant::CAPABILITY_CONFIGURATION],
        ] as $capabilities) {
            $withoutTheKey = $this->operator(countries: null, capabilities: $capabilities);

            $this->postJson(self::NOTES . '?market=SA', ['note' => 'no key for this'], $this->bearer($withoutTheKey['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'capability_not_allowed')
                ->assertJsonPath('errors.0.capability', PlatformAdminGrant::CAPABILITY_MARKET_NOTES);
        }
    }

    public function test_without_a_second_factor_proved_minutes_ago_the_note_is_refused_and_the_log_is_not(): void
    {
        config(['gcc.platform_admin.mfa.required' => true]);

        $stale = $this->operator(countries: null, tokenOverrides: ['mfa_method' => 'totp']);

        $this->postJson(self::NOTES . '?market=SA', ['note' => 'stale factor'], $this->bearer($stale['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'step_up_required');

        $this->getJson(self::NOTES . '?market=SA', $this->bearer($stale['token']))->assertOk();

        DB::table('platform_admin_tokens')->where('token_hash', hash('sha256', $stale['token']))->update(['stepped_up_at' => now()]);

        $this->postJson(self::NOTES . '?market=SA', ['note' => 'fresh factor'], $this->bearer($stale['token']))->assertOk();
    }

    public function test_an_employee_whose_country_scope_excludes_the_market_reaches_neither_half(): void
    {
        $saudiOnly = $this->operator(countries: ['SA']);

        foreach ([['GET', self::NOTES . '?market=KW'], ['POST', self::NOTES . '?market=KW']] as [$method, $uri]) {
            $this->json($method, $uri, ['note' => 'another market'], $this->bearer($saudiOnly['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'market_not_allowed');
        }
    }

    public function test_an_empty_note_and_one_longer_than_the_limit_are_both_refused_rather_than_filed_or_clipped(): void
    {
        $operator = $this->operator(countries: null);

        foreach ([null, '', '   ', 7, ['a note'], str_repeat('a', PlatformMarketNotes::NOTE_LIMIT + 1)] as $given) {
            $this->postJson(self::NOTES . '?market=SA', ['note' => $given], $this->bearer($operator['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'note');
        }

        $this->assertSame(0, DB::table(PlatformMarketNotes::TABLE)->count(), 'nothing was filed');
    }

    /**
     * The trail says a note was written, how long it was, and nothing of what it said.
     *
     * This is the property the slice's own table exists for. The trail's context has always held identifiers and the few parameters the API takes,
     * never a value the request carried; a handover note is a value the request carried, so it is in the table and its LENGTH is in the trail.
     */
    public function test_the_audit_line_holds_the_note_s_id_and_length_and_not_a_word_of_its_text(): void
    {
        $operator = $this->operator(countries: ['KW']);
        $secret = 'The courier manager is called Omar and his number is on the board';

        $this->postJson(self::NOTES . '?market=KW', ['note' => $secret], $this->bearer($operator['token']))->assertOk();

        $line = DB::table('platform_admin_audit_logs')->where('action', 'market_notes.write')->latest('id')->first();
        $this->assertNotNull($line, 'the act wrote a line of the trail');
        $this->assertSame('KW', $line->market);
        $written = (int) DB::table(PlatformMarketNotes::TABLE)->latest('id')->value('id');
        $this->assertSame(
            [
                'after' => ['note_id' => $written],
                'before' => ['note_id' => null],
                'note_id' => $written,
                'note_length' => mb_strlen($secret),
                'params' => ['market' => 'KW'],
                'status' => 200,
            ],
            $this->sortedByKey((array) json_decode((string) $line->context, true)),
        );
        $this->assertStringNotContainsString('Omar', (string) $line->context, 'the trail holds what the operator wrote');
    }

    public function test_the_log_is_newest_first_and_nothing_in_this_api_edits_or_deletes_a_note(): void
    {
        $operator = $this->operator(countries: null);

        foreach (['first', 'second', 'third'] as $note) {
            $this->postJson(self::NOTES . '?market=SA', ['note' => $note], $this->bearer($operator['token']))->assertOk();
        }

        $this->assertSame(
            ['third', 'second', 'first'],
            array_column($this->getJson(self::NOTES . '?market=SA', $this->bearer($operator['token']))->assertOk()->json('data'), 'note'),
        );

        $id = (int) DB::table(PlatformMarketNotes::TABLE)->latest('id')->value('id');
        foreach ([['PUT', self::NOTES . '/' . $id], ['PATCH', self::NOTES . '/' . $id], ['DELETE', self::NOTES . '/' . $id]] as [$method, $uri]) {
            $this->json($method, $uri, ['note' => 'rewritten'], $this->bearer($operator['token']))->assertStatus(404);
        }

        $this->assertSame(3, DB::table(PlatformMarketNotes::TABLE)->count(), 'the log is append-only');
    }

    /** Before the migration both halves say it is unavailable, rather than reading a table that is not there. */
    public function test_before_the_migration_the_log_and_the_note_answer_that_the_service_is_unavailable(): void
    {
        $operator = $this->operator(countries: null);
        $this->rollBackPlatformAdminLevelTwoMigrations();

        foreach ([['GET', self::NOTES . '?market=SA'], ['POST', self::NOTES . '?market=SA']] as [$method, $uri]) {
            $this->json($method, $uri, ['note' => 'before the migration'], $this->bearer($operator['token']))
                ->assertStatus(503)
                ->assertJsonPath('errors.0.code', 'market_notes_not_migrated');
        }
    }

    /**
     * @param list<string>|null $countries
     * @param list<string>|null $capabilities
     * @param array<string, mixed> $tokenOverrides
     *
     * @return array{admin: array<string, mixed>, token: string}
     */
    private function operator(?array $countries, int $level = PlatformAdminGrant::LEVEL_DAILY_OPERATIONS, ?array $capabilities = null, array $tokenOverrides = []): array
    {
        $admin = $this->platformAdmin($countries, grantOverrides: [
            'level' => $level,
            'capabilities' => json_encode($capabilities ?? PlatformAdminGrant::CAPABILITIES),
        ]);

        return ['admin' => $admin, 'token' => $this->mintToken($admin, $tokenOverrides)];
    }
}
