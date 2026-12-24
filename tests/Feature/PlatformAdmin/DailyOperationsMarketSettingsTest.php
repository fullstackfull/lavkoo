<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformMarketOperationalSettings;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsPlatformMarketData;

/**
 * L2-5 of GCC-20's daily operations: changing one of a market's OPERATIONAL settings.
 *
 * **The candidate list says to read this row twice, and the first case below is why**: the scope is a list of three keys, and the test asserts the list
 * itself as well as walking it. "Selected local operational settings" is the phrase that can quietly become anything, because `business_settings` is
 * where this platform keeps settings that are not operational as well; a fourth key cannot be added without a case here saying what it is and why it
 * is not financial.
 *
 * **None of the three moves money, opens or closes a market, publishes legal text or alters tax**, and the cases hold that against the things an
 * operator might reasonably expect to find beside them: the currency, the activation state, the legal entity and the tax rates are each named as out of
 * scope, in the answer itself, and each is refused by name.
 */
class DailyOperationsMarketSettingsTest extends PlatformAdminTestCase
{
    use SeedsPlatformMarketData;

    private const SETTINGS = self::PREFIX . '/market-settings';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    /** THE ROW THE CANDIDATE LIST ASKS TO BE READ TWICE: the scope is these three, written out, with what each is for. */
    public function test_the_whole_scope_is_these_three_settings_and_the_answer_says_what_is_not_in_it(): void
    {
        $this->assertSame(
            ['support_telephone', 'delivery_window', 'order_note_template'],
            array_keys(PlatformMarketOperationalSettings::SETTINGS),
            'a setting was added to or taken from this action: say what it is for, and that changing it moves no money and activates nothing',
        );

        foreach (PlatformMarketOperationalSettings::SETTINGS as $setting => $declared) {
            $this->assertArrayHasKey('means', $declared, $setting . ' must say what it is for');
            $this->assertArrayHasKey('limit', $declared, $setting . ' must say how long a value may be');
            $this->assertGreaterThan(0, $declared['limit']);
        }

        $page = $this->getJson(self::SETTINGS . '?market=SA', $this->bearer($this->operator(countries: null)['token']))->assertOk();

        $this->assertSame(array_keys(PlatformMarketOperationalSettings::SETTINGS), $page->json('meta.settings_in_scope'));
        $this->assertSame(PlatformMarketOperationalSettings::NOT_IN_SCOPE, $page->json('meta.not_in_scope'));
        $this->assertArrayHasKey('currency', $page->json('meta.not_in_scope'), 'the money of a market must be named as out of scope');
        $this->assertArrayHasKey('active', $page->json('meta.not_in_scope'), 'country activation must be named as out of scope');
    }

    public function test_an_operator_of_the_market_changes_one_setting_and_the_answer_says_what_it_was(): void
    {
        $operator = $this->operator(countries: ['KW']);

        $first = $this->postJson(self::SETTINGS . '?market=KW', ['setting' => 'support_telephone', 'value' => '+965 1 800 100'], $this->bearer($operator['token']))->assertOk();

        $this->assertSame('KW', $first->json('data.market'));
        $this->assertSame('support_telephone', $first->json('data.setting'));
        $this->assertNull($first->json('data.from'), 'nobody had set it');
        $this->assertSame('+965 1 800 100', $first->json('data.to'));

        $second = $this->postJson(self::SETTINGS . '?market=KW', ['setting' => 'support_telephone', 'value' => '+965 1 800 200'], $this->bearer($operator['token']))->assertOk();

        $this->assertSame('+965 1 800 100', $second->json('data.from'), 'the change says what the setting WAS');
        $this->assertSame('+965 1 800 200', $second->json('data.to'));

        $current = collect($this->getJson(self::SETTINGS . '?market=KW', $this->bearer($operator['token']))->assertOk()->json('data'))
            ->firstWhere('setting', 'support_telephone');

        $this->assertTrue($current['set']);
        $this->assertSame('+965 1 800 200', $current['value']);
        $this->assertSame($operator['admin']['id'], $current['changed_by']);
        $this->assertSame(2, DB::table(PlatformMarketOperationalSettings::TABLE)->count(), 'the log is append-only: both changes are rows');
    }

    /** A setting nobody has set and one an operator CLEARED are different facts, and the answer says which. */
    public function test_a_setting_nobody_has_set_and_one_that_was_cleared_are_told_apart(): void
    {
        $operator = $this->operator(countries: null);

        $never = collect($this->getJson(self::SETTINGS . '?market=AE', $this->bearer($operator['token']))->assertOk()->json('data'))
            ->firstWhere('setting', 'delivery_window');
        $this->assertFalse($never['set']);
        $this->assertNull($never['value']);
        $this->assertNull($never['changed_at']);

        $this->postJson(self::SETTINGS . '?market=AE', ['setting' => 'delivery_window', 'value' => '2 to 4 days'], $this->bearer($operator['token']))->assertOk();
        $cleared = $this->postJson(self::SETTINGS . '?market=AE', ['setting' => 'delivery_window', 'value' => null], $this->bearer($operator['token']))->assertOk();

        $this->assertSame('2 to 4 days', $cleared->json('data.from'));
        $this->assertNull($cleared->json('data.to'));

        $now = collect($this->getJson(self::SETTINGS . '?market=AE', $this->bearer($operator['token']))->assertOk()->json('data'))
            ->firstWhere('setting', 'delivery_window');
        $this->assertTrue($now['set'], 'a cleared setting HAS been set: somebody decided there is none');
        $this->assertNull($now['value']);
        $this->assertNotNull($now['changed_at']);
    }

    /** Every key outside the list is refused, and the refusal hands back the list rather than making a caller guess. */
    public function test_a_setting_outside_the_scope_is_refused_with_the_scope_in_the_answer(): void
    {
        $operator = $this->operator(countries: null);

        foreach (array_keys(PlatformMarketOperationalSettings::NOT_IN_SCOPE) as $forbidden) {
            $this->postJson(self::SETTINGS . '?market=SA', ['setting' => $forbidden, 'value' => 'anything'], $this->bearer($operator['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'setting')
                ->assertJsonPath('errors.0.settings', array_keys(PlatformMarketOperationalSettings::SETTINGS));
        }

        foreach (['', null, 'commission_rate', 'storefront_country', ['support_telephone']] as $given) {
            $this->postJson(self::SETTINGS . '?market=SA', ['setting' => $given, 'value' => 'x'], $this->bearer($operator['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'setting');
        }

        $this->assertSame(0, DB::table(PlatformMarketOperationalSettings::TABLE)->count(), 'the refusals wrote nothing');
    }

    public function test_a_value_longer_than_the_setting_s_own_limit_is_refused_rather_than_clipped(): void
    {
        $operator = $this->operator(countries: null);

        foreach (PlatformMarketOperationalSettings::SETTINGS as $setting => $declared) {
            $this->postJson(
                self::SETTINGS . '?market=SA',
                ['setting' => $setting, 'value' => str_repeat('9', $declared['limit'] + 1)],
                $this->bearer($operator['token']),
            )
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'value');
        }

        $this->assertSame(0, DB::table(PlatformMarketOperationalSettings::TABLE)->count());
    }

    /** A setting of one market is a setting of no other, which is the whole of the market scope for this act. */
    public function test_a_setting_of_one_market_is_a_setting_of_no_other(): void
    {
        $operator = $this->operator(countries: null);

        $this->postJson(self::SETTINGS . '?market=KW', ['setting' => 'support_telephone', 'value' => '+965 1 800 100'], $this->bearer($operator['token']))->assertOk();

        $saudi = collect($this->getJson(self::SETTINGS . '?market=SA', $this->bearer($operator['token']))->assertOk()->json('data'))
            ->firstWhere('setting', 'support_telephone');

        $this->assertFalse($saudi['set'], "Kuwait's telephone number became Saudi Arabia's");
        $this->assertNull($saudi['value']);
    }

    public function test_another_market_and_an_employee_of_another_market_are_both_refused(): void
    {
        $kuwait = $this->operator(countries: ['KW']);

        foreach ([['GET', self::SETTINGS . '?market=SA'], ['POST', self::SETTINGS . '?market=SA']] as [$method, $uri]) {
            $this->json($method, $uri, ['setting' => 'support_telephone', 'value' => '+966 1 800 100'], $this->bearer($kuwait['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'market_not_allowed');
        }

        foreach ([['GET', self::SETTINGS . '?market=all'], ['POST', self::SETTINGS]] as [$method, $uri]) {
            $this->json($method, $uri, ['setting' => 'support_telephone', 'value' => '+965 1'], $this->bearer($kuwait['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'one_market_only');
        }

        $this->assertSame(0, DB::table(PlatformMarketOperationalSettings::TABLE)->count());
    }

    public function test_a_level_one_grant_holding_every_capability_reaches_neither_half(): void
    {
        $monitor = $this->operator(countries: null, level: PlatformAdminGrant::LEVEL_MONITOR);

        foreach ([['GET', self::SETTINGS . '?market=SA'], ['POST', self::SETTINGS . '?market=SA']] as [$method, $uri]) {
            $this->json($method, $uri, ['setting' => 'support_telephone', 'value' => '+966 1'], $this->bearer($monitor['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'level_not_allowed');
        }

        $this->assertSame(0, DB::table(PlatformMarketOperationalSettings::TABLE)->count());
    }

    /** The key is apart from `configuration`: being shown how a market is configured is not being trusted to change part of it. */
    public function test_the_capability_is_asked_for_as_well_as_the_level_and_the_configuration_read_does_not_buy_it(): void
    {
        foreach ([
            array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [PlatformAdminGrant::CAPABILITY_MARKET_SETTINGS])),
            ['markets', PlatformAdminGrant::CAPABILITY_CONFIGURATION],
        ] as $capabilities) {
            $withoutTheKey = $this->operator(countries: null, capabilities: $capabilities);

            $this->postJson(self::SETTINGS . '?market=SA', ['setting' => 'support_telephone', 'value' => '+966 1'], $this->bearer($withoutTheKey['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'capability_not_allowed')
                ->assertJsonPath('errors.0.capability', PlatformAdminGrant::CAPABILITY_MARKET_SETTINGS);
        }
    }

    public function test_without_a_second_factor_proved_minutes_ago_the_change_is_refused_and_the_read_is_not(): void
    {
        config(['gcc.platform_admin.mfa.required' => true]);

        $stale = $this->operator(countries: null, tokenOverrides: ['mfa_method' => 'totp']);

        $this->postJson(self::SETTINGS . '?market=SA', ['setting' => 'support_telephone', 'value' => '+966 1'], $this->bearer($stale['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'step_up_required');

        $this->getJson(self::SETTINGS . '?market=SA', $this->bearer($stale['token']))->assertOk();

        DB::table('platform_admin_tokens')->where('token_hash', hash('sha256', $stale['token']))->update(['stepped_up_at' => now()]);

        $this->postJson(self::SETTINGS . '?market=SA', ['setting' => 'support_telephone', 'value' => '+966 1'], $this->bearer($stale['token']))->assertOk();
    }

    /**
     * The act writes to its own table and to nothing else -- above all not to `business_settings`.
     *
     * That is the line between this act and the class above it. A per-market operational setting is a row of this log; a platform setting is somebody
     * else's decision, and an act that reached `business_settings` would be making it.
     */
    public function test_the_change_writes_to_its_own_table_and_never_to_the_platform_s_settings(): void
    {
        $operator = $this->operator(countries: null);
        $settings = DB::table('business_settings')->orderBy('id')->get()->toJson();
        $products = DB::table('products')->orderBy('id')->get()->toJson();

        $this->postJson(self::SETTINGS . '?market=SA', ['setting' => 'order_note_template', 'value' => 'Thank you for your order'], $this->bearer($operator['token']))->assertOk();

        $this->assertSame($settings, DB::table('business_settings')->orderBy('id')->get()->toJson(), 'the act wrote a platform setting');
        $this->assertSame($products, DB::table('products')->orderBy('id')->get()->toJson(), 'the act wrote to the catalogue');
    }

    /** The trail names the setting and the ROW, and carries neither the old value nor the new one. */
    public function test_the_audit_line_names_the_setting_and_the_row_and_not_the_value(): void
    {
        $operator = $this->operator(countries: ['KW']);
        $telephone = '+965 1 800 999';

        $this->postJson(self::SETTINGS . '?market=KW', ['setting' => 'support_telephone', 'value' => $telephone], $this->bearer($operator['token']))->assertOk();

        $line = DB::table('platform_admin_audit_logs')->where('action', 'market_settings.write')->latest('id')->first();
        $this->assertNotNull($line, 'the act wrote a line of the trail');
        $this->assertSame('KW', $line->market);
        $change = (int) DB::table(PlatformMarketOperationalSettings::TABLE)->latest('id')->value('id');
        $this->assertSame(
            [
                'after' => ['change_id' => $change],
                'before' => ['change_id' => null],
                'change_id' => $change,
                'cleared' => false,
                'params' => ['market' => 'KW'],
                'setting' => 'support_telephone',
                'status' => 200,
            ],
            $this->sortedByKey((array) json_decode((string) $line->context, true)),
        );
        $this->assertStringNotContainsString('800 999', (string) $line->context, 'the trail holds the value that was written');
    }

    /** Before the migration both halves say it is unavailable, rather than reading a table that is not there. */
    public function test_before_the_migration_both_halves_answer_that_the_service_is_unavailable(): void
    {
        $operator = $this->operator(countries: null);
        $this->rollBackPlatformAdminLevelTwoMigrations();

        foreach ([['GET', self::SETTINGS . '?market=SA'], ['POST', self::SETTINGS . '?market=SA']] as [$method, $uri]) {
            $this->json($method, $uri, ['setting' => 'support_telephone', 'value' => '+966 1'], $this->bearer($operator['token']))
                ->assertStatus(503)
                ->assertJsonPath('errors.0.code', 'market_settings_not_migrated');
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
