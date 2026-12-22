<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAlertAcknowledgements;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\Support\SeedsPlatformMarketData;

/**
 * L2-3 of GCC-20's daily operations: recording that an operator has SEEN one of a market's alerts.
 *
 * **It silences nothing, and that is the first thing asked here**: the list is asked again after an acknowledgement and the alert is still in it, at
 * the severity it had. Deciding that an alert does not matter is a higher class of decision and is not built, so the act must not be able to approach
 * it by accident.
 *
 * The id in the path is resolved against the live list for the markets the operator may see, which is the whole of the isolation: there is no market
 * parameter to forget to check, because a caller can only name an alert they are being shown. The refusals below walk the four ways that can fail --
 * an id that is nothing, another market's id, a health alert's id in the hands of somebody without `health`, and a condition that is not raised --
 * and they are one answer, because an id is a sha1 of a code and a country and guessing one is a moment's work.
 */
class DailyOperationsAlertAcknowledgementsTest extends PlatformAdminTestCase
{
    use BuildsPaymentRequestsTable;
    use SeedsPlatformMarketData;

    private const ALERTS = self::PREFIX . '/alerts';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    public function test_an_operator_of_the_market_acknowledges_and_the_row_and_the_trail_both_say_what_was_seen(): void
    {
        $operator = $this->operator(countries: ['KW']);
        $alert = $this->oneAlertOf(market: 'KW', token: $operator['token']);

        $response = $this->postJson($this->acknowledgement($alert['id']), ['note' => 'Chased the courier'], $this->bearer($operator['token']))->assertOk();

        $this->assertSame($alert['id'], $response->json('data.alert_id'));
        $this->assertSame($alert['code'], $response->json('data.alert_code'));
        $this->assertSame('KW', $response->json('data.market'));
        $this->assertSame($operator['admin']['id'], $response->json('data.acknowledged.by'));
        $this->assertSame('Chased the courier', $response->json('data.acknowledged.note'));

        $row = DB::table(PlatformAlertAcknowledgements::TABLE)->latest('id')->first();
        $this->assertNotNull($row);
        $this->assertSame($alert['code'], $row->alert_code, 'the CONDITION is recorded, not the id');
        $this->assertSame('KW', $row->storefront_country);
        $this->assertSame($operator['admin']['id'], (int) $row->acknowledged_by);
        $this->assertSame('Chased the courier', $row->note);

        $line = DB::table('platform_admin_audit_logs')->where('action', 'alerts.acknowledge')->latest('id')->first();
        $this->assertNotNull($line, 'the act wrote a line of the trail');
        $this->assertSame('KW', $line->market);
        $this->assertSame(
            [
                'acknowledgement_id' => (int) $row->id,
                'after' => ['acknowledgement_id' => (int) $row->id],
                'alert_code' => $alert['code'],
                'before' => ['acknowledgement_id' => null],
                // The id the caller named, recorded by the trail as every route's path parameters are. It is the one place the id appears at all:
                // the ROW keeps the condition, because an id is derived from the condition and could be derived differently tomorrow.
                'params' => ['id' => $alert['id']],
                'severity' => $alert['severity'],
                'status' => 200,
            ],
            $this->sortedByKey((array) json_decode((string) $line->context, true)),
            'the line says which condition was acknowledged and how severe it was',
        );
    }

    /** THE SENTENCE THE ROW OF THE CANDIDATE LIST IS BUILT ON: an acknowledged alert is still an alert. */
    public function test_acknowledging_silences_nothing_and_changes_no_figure_of_the_platform(): void
    {
        $operator = $this->operator(countries: null);
        $before = $this->getJson(self::ALERTS, $this->bearer($operator['token']))->assertOk()->json('data');
        $alert = $this->oneAlertOf(market: 'KW', token: $operator['token']);
        $orders = DB::table('orders')->orderBy('id')->get()->toJson();
        $products = DB::table('products')->orderBy('id')->get()->toJson();

        $this->postJson($this->acknowledgement($alert['id']), [], $this->bearer($operator['token']))->assertOk();

        $after = $this->getJson(self::ALERTS, $this->bearer($operator['token']))->assertOk()->json('data');

        $this->assertSame(array_column($before, 'id'), array_column($after, 'id'), 'an acknowledged alert left the list');
        $this->assertSame(array_column($before, 'severity'), array_column($after, 'severity'), 'an acknowledgement changed a severity');
        $this->assertSame($orders, DB::table('orders')->orderBy('id')->get()->toJson(), 'the act wrote to an order');
        $this->assertSame($products, DB::table('products')->orderBy('id')->get()->toJson(), 'the act wrote to the catalogue');

        $acknowledged = array_values(array_filter($after, static fn (array $row): bool => $row['id'] === $alert['id']));
        $this->assertSame($operator['admin']['id'], $acknowledged[0]['acknowledged']['by'], 'the list now says who saw it');
        $this->assertNull($acknowledged[0]['acknowledged']['note']);

        foreach ($after as $row) {
            $this->assertArrayHasKey('acknowledged', $row, 'every alert carries the member, filled or null');
            if ($row['id'] !== $alert['id']) {
                $this->assertNull($row['acknowledged'], 'acknowledging one condition acknowledged another');
            }
        }
    }

    public function test_an_alert_of_a_country_this_operator_may_not_see_is_not_found(): void
    {
        $everywhere = $this->operator(countries: null);
        $saudi = $this->oneAlertOf(market: 'SA', token: $everywhere['token']);
        $kuwait = $this->operator(countries: ['KW']);

        $this->postJson($this->acknowledgement($saudi['id']), [], $this->bearer($kuwait['token']))
            ->assertStatus(404)
            ->assertJsonPath('errors.0.code', 'alert_not_found');

        $this->assertSame(0, DB::table(PlatformAlertAcknowledgements::TABLE)->count(), 'the refusal recorded nothing');
    }

    /**
     * An employee restricted to other countries cannot acknowledge this market's alert, even holding the key and the class.
     *
     * The same property as the market above, reached the other way: there the grant named the markets, here the employee's own country scope does,
     * and `PlatformAdminPrincipal` is where the two meet. Both have to hold, or a staff restriction would be a panel-only rule.
     */
    public function test_an_employee_whose_country_scope_excludes_the_market_is_not_shown_the_alert_to_acknowledge(): void
    {
        $everywhere = $this->operator(countries: null);
        $kuwait = $this->oneAlertOf(market: 'KW', token: $everywhere['token']);
        $saudiOnly = $this->operator(countries: ['SA']);

        $this->postJson($this->acknowledgement($kuwait['id']), [], $this->bearer($saudiOnly['token']))
            ->assertStatus(404)
            ->assertJsonPath('errors.0.code', 'alert_not_found');

        $this->assertSame(0, DB::table(PlatformAlertAcknowledgements::TABLE)->count());
    }

    /**
     * A health alert cannot be acknowledged by an operator who is not shown health alerts.
     *
     * This is the case the shared {@see \App\Services\PlatformAdmin\PlatformAlertHealthFigures} exists for. The id is `sha1('payments_stuck|SA')`
     * truncated -- two public strings -- so an operator who merely does not SEE the alert could compute its id in a moment, and a second copy of the
     * capability rule in the acknowledge path would have handed them the condition anyway.
     */
    public function test_a_health_alert_is_not_found_for_an_operator_who_does_not_hold_the_health_capability(): void
    {
        $this->giveStuckSaudiPayments(3);

        $withHealth = $this->operator(countries: null);
        $health = $this->oneAlertOf(market: 'SA', token: $withHealth['token'], code: 'payments_stuck');

        $withoutHealth = $this->operator(
            countries: null,
            capabilities: array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [PlatformAdminGrant::CAPABILITY_HEALTH])),
        );

        $this->assertNotContains(
            'payments_stuck',
            array_column($this->getJson(self::ALERTS, $this->bearer($withoutHealth['token']))->assertOk()->json('data'), 'code'),
            'the list itself must withhold it, or this test proves nothing about the act',
        );

        $this->postJson($this->acknowledgement($health['id']), [], $this->bearer($withoutHealth['token']))
            ->assertStatus(404)
            ->assertJsonPath('errors.0.code', 'alert_not_found');

        $this->postJson($this->acknowledgement($health['id']), [], $this->bearer($withHealth['token']))->assertOk();
    }

    /** A condition that is not raised cannot be acknowledged, so an operator cannot sign off a problem before it exists. */
    public function test_a_condition_that_is_not_raised_and_an_id_that_is_nothing_are_the_same_answer(): void
    {
        $operator = $this->operator(countries: null);
        $notRaised = substr(sha1('legal_not_ready|KW'), 0, 16);

        $this->assertNotContains(
            $notRaised,
            array_column($this->getJson(self::ALERTS, $this->bearer($operator['token']))->assertOk()->json('data'), 'id'),
            'the world raises this condition after all, so the case below proves nothing',
        );

        foreach ([$notRaised, 'nothinglikeanid', str_repeat('0', 16)] as $id) {
            $this->postJson($this->acknowledgement($id), [], $this->bearer($operator['token']))
                ->assertStatus(404)
                ->assertJsonPath('errors.0.code', 'alert_not_found');
        }

        $this->assertSame(0, DB::table(PlatformAlertAcknowledgements::TABLE)->count());
    }

    public function test_a_level_one_grant_holding_every_capability_reaches_the_list_and_not_the_act(): void
    {
        $everywhere = $this->operator(countries: null);
        $alert = $this->oneAlertOf(market: 'KW', token: $everywhere['token']);
        $monitor = $this->operator(countries: null, level: PlatformAdminGrant::LEVEL_MONITOR);

        $this->getJson(self::ALERTS, $this->bearer($monitor['token']))->assertOk();

        $this->postJson($this->acknowledgement($alert['id']), [], $this->bearer($monitor['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'level_not_allowed');

        $this->assertSame(0, DB::table(PlatformAlertAcknowledgements::TABLE)->count());
    }

    /** The key is apart from `alerts` on purpose: being shown every alert is not being trusted to put your name against one. */
    public function test_the_capability_is_asked_for_as_well_as_the_level_and_the_read_key_does_not_buy_it(): void
    {
        $everywhere = $this->operator(countries: null);
        $alert = $this->oneAlertOf(market: 'KW', token: $everywhere['token']);

        foreach ([
            array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [PlatformAdminGrant::CAPABILITY_ALERT_ACKNOWLEDGEMENT])),
            ['alerts', PlatformAdminGrant::CAPABILITY_HEALTH],
        ] as $capabilities) {
            $withoutTheKey = $this->operator(countries: null, capabilities: $capabilities);

            $this->postJson($this->acknowledgement($alert['id']), [], $this->bearer($withoutTheKey['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'capability_not_allowed')
                ->assertJsonPath('errors.0.capability', PlatformAdminGrant::CAPABILITY_ALERT_ACKNOWLEDGEMENT);
        }
    }

    public function test_without_a_second_factor_proved_minutes_ago_the_act_is_refused_and_the_list_is_not(): void
    {
        // The alert is read BEFORE the second factor is made compulsory: with it on, a token that has proved none cannot read anything at all, and
        // what this case is about is the ACT being refused while the READ is not.
        $everywhere = $this->operator(countries: null);
        $alert = $this->oneAlertOf(market: 'KW', token: $everywhere['token']);

        config(['gcc.platform_admin.mfa.required' => true]);

        $stale = $this->operator(countries: null, tokenOverrides: ['mfa_method' => 'totp']);

        $this->postJson($this->acknowledgement($alert['id']), [], $this->bearer($stale['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'step_up_required');

        $this->getJson(self::ALERTS, $this->bearer($stale['token']))->assertOk();

        DB::table('platform_admin_tokens')->where('token_hash', hash('sha256', $stale['token']))->update(['stepped_up_at' => now()]);

        $this->postJson($this->acknowledgement($alert['id']), [], $this->bearer($stale['token']))->assertOk();
    }

    /**
     * Acknowledging twice is recorded twice, and the list shows the latest -- the opposite of L2-2's one-open-ask rule, on purpose.
     *
     * An ask is a request made OF A SELLER, so asking twice pesters somebody and is refused. An acknowledgement is a note to one's own team, so a
     * second operator saying a day later that they have seen the same thing is a fact worth keeping. It also means a condition that clears and is
     * raised again can be acknowledged again, which this build could not otherwise manage: nothing stores the history of an alert, so there is no
     * episode for a one-row rule to be scoped to.
     */
    public function test_a_second_operator_acknowledging_the_same_condition_is_recorded_and_shown(): void
    {
        $first = $this->operator(countries: null);
        $second = $this->operator(countries: ['KW']);
        $alert = $this->oneAlertOf(market: 'KW', token: $first['token']);

        $this->postJson($this->acknowledgement($alert['id']), ['note' => 'Looked at it'], $this->bearer($first['token']))->assertOk();
        $this->postJson($this->acknowledgement($alert['id']), ['note' => 'Still waiting'], $this->bearer($second['token']))->assertOk();

        $this->assertSame(2, DB::table(PlatformAlertAcknowledgements::TABLE)->count(), 'both acknowledgements are kept');

        $shown = array_values(array_filter(
            $this->getJson(self::ALERTS, $this->bearer($first['token']))->assertOk()->json('data'),
            static fn (array $row): bool => $row['id'] === $alert['id'],
        ));

        $this->assertSame($second['admin']['id'], $shown[0]['acknowledged']['by'], 'the latest is the one shown');
        $this->assertSame('Still waiting', $shown[0]['acknowledged']['note']);
    }

    public function test_a_note_longer_than_the_limit_is_refused_rather_than_clipped(): void
    {
        $operator = $this->operator(countries: null);
        $alert = $this->oneAlertOf(market: 'KW', token: $operator['token']);

        $this->postJson(
            $this->acknowledgement($alert['id']),
            ['note' => str_repeat('a', PlatformAlertAcknowledgements::NOTE_LIMIT + 1)],
            $this->bearer($operator['token']),
        )
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_field')
            ->assertJsonPath('errors.0.field', 'note');

        $this->assertSame(0, DB::table(PlatformAlertAcknowledgements::TABLE)->count());
    }

    /** Before the migration the act says it is unavailable, and the list still answers -- with the member null for every alert. */
    public function test_before_the_migration_the_act_is_unavailable_and_the_list_still_answers(): void
    {
        $operator = $this->operator(countries: null);
        $alert = $this->oneAlertOf(market: 'KW', token: $operator['token']);
        $this->rollBackPlatformAdminLevelTwoMigrations();

        $this->postJson($this->acknowledgement($alert['id']), [], $this->bearer($operator['token']))
            ->assertStatus(503)
            ->assertJsonPath('errors.0.code', 'alert_acknowledgements_not_migrated');

        foreach ($this->getJson(self::ALERTS, $this->bearer($operator['token']))->assertOk()->json('data') as $row) {
            $this->assertNull($row['acknowledged'], 'with no table the member is null, not absent');
        }
    }

    private function acknowledgement(string $alertId): string
    {
        return self::ALERTS . '/' . $alertId . '/acknowledgement';
    }

    /**
     * One alert of a market, read from the endpoint rather than computed, so the test names an alert the way a client does.
     *
     * @return array<string, mixed>
     */
    private function oneAlertOf(string $market, string $token, ?string $code = null): array
    {
        $alerts = array_values(array_filter(
            $this->getJson(self::ALERTS . '?market=' . $market, $this->bearer($token))->assertOk()->json('data'),
            static fn (array $alert): bool => $code === null || $alert['code'] === $code,
        ));

        $this->assertNotEmpty($alerts, "the world raises no alert for {$market}, so this test would prove nothing");

        return $alerts[0];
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
