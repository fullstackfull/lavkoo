<?php

namespace Tests\Feature\PlatformAdmin;

use App\Console\ScheduleDefinition;
use App\Models\PlatformAdminDevice;
use App\Services\PlatformAdmin\PlatformAdminDevices;
use App\Services\PlatformAdmin\PlatformAdminPushTransport;
use App\Services\PlatformAdmin\PlatformAdminTopics;
use App\Services\PlatformAdmin\PlatformAlertPush;
use App\Services\PlatformAdmin\PlatformAlertService;
use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\RecordingPushTransport;
use Tests\Support\SeedsPlatformHealthData;
use Tests\Support\SeedsPlatformMarketData;

/**
 * "The selected market propagates to ... notifications" (l:252), the server's half: what tells the operators' phones of an alert.
 *
 * It is a task of the clock and it ships off. On, an alert is told once while it stands, to the topic of the market it is about and to no other, with
 * the market, the code and a count and nothing else; and before anything leaves, each phone is on what its operator's grant gives them just then, or what
 * it may not hear stays untold. The phone's half, which market it opens, is the seller app's `platform_admin_push_test.dart`.
 */
class AnAlertIsToldToThePhonesOnceTest extends PlatformAdminTestCase
{
    use SeedsPlatformHealthData;
    use SeedsPlatformMarketData;

    private const COMMAND = 'gcc:platform-admin:alerts:push';

    private const DEVICES = self::PREFIX . '/devices';

    private const MIGRATION = 'migrations/2027_02_21_172600_create_platform_alert_pushes_table.php';

    private const DEVICES_MIGRATION = 'migrations/2027_02_21_172700_add_what_is_unsettled_to_platform_admin_devices_table.php';

    /** What stands in this world, worst first: two sold-out products in Kuwait, and an order left pending in each of two markets. */
    private const STANDING = [
        ['lavkoo_pa_kw', 'stock_zero', 2],
        ['lavkoo_pa_sa', 'orders_pending_too_long', 1],
        ['lavkoo_pa_kw', 'orders_pending_too_long', 1],
    ];

    private RecordingPushTransport $push;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
        $this->push = new RecordingPushTransport();
        $this->app->instance(PlatformAdminPushTransport::class, $this->push);
        config([
            'gcc.platform_admin.alerts.push' => ['enabled' => true, 'severities' => 'info,warning,critical', 'project' => 'the-project-the-owner-named'],
            'gcc.platform_admin.alerts.zero_stock_warning_count' => 2,
            'gcc.platform_admin.alerts.zero_stock_critical_count' => 3,
        ]);
    }

    public function test_an_alert_is_told_once_while_it_stands_and_not_once_per_run(): void
    {
        $this->theTaskRuns();
        $this->assertSame(self::STANDING, $this->told());

        foreach ([15, 30, 60 * 24, 60 * 48] as $minutesLater) {
            $this->travel($minutesLater)->minutes();
            $this->theTaskRuns();
        }

        $this->assertSame(self::STANDING, $this->told(), 'four more runs, on three days, told nobody of anything they had been told of');
    }

    public function test_an_alert_that_grows_is_the_alert_it_was(): void
    {
        $this->theTaskRuns();

        DB::table('products')->where('id', 9)->update(['current_stock' => 0]);
        $this->travel(1)->day();
        $this->theTaskRuns();

        $kuwaiti = collect($this->getJson(self::PREFIX . '/alerts?market=KW', $this->bearer($this->mintToken($this->platformAdmin())))->json('data'))->firstWhere('code', 'stock_zero');
        $this->assertSame(['critical', 3], [$kuwaiti['severity'], $kuwaiti['count']], 'the list says how bad it is now');
        $this->assertSame(self::STANDING, $this->told());
    }

    public function test_an_alert_that_was_over_and_is_raised_again_is_told_again_and_not_twice_in_a_day(): void
    {
        $this->theTaskRuns();

        $this->theShelfOfAProductHolds(5);
        $this->travel(15)->minutes();
        $this->theTaskRuns();
        $this->theShelfOfAProductHolds(0);
        $this->travel(15)->minutes();
        $this->theTaskRuns();
        $this->assertSame(self::STANDING, $this->told(), 'it was over for a quarter of an hour, and the phones were told of it today');

        $this->travelTo('2026-11-18 00:05:00');
        $this->theTaskRuns();
        $this->theTaskRuns();
        $this->assertSame([...self::STANDING, ['lavkoo_pa_kw', 'stock_zero', 2]], $this->told());
        $this->assertNotSame($this->push->sent[0]['dedup'], $this->push->sent[3]['dedup'], 'the push service does not take it for the one of yesterday');
    }

    public function test_only_the_severities_the_owner_named_are_told(): void
    {
        config(['gcc.platform_admin.alerts.push.severities' => ' Critical , nonsense']);
        $this->theTaskRuns();
        $this->assertSame([], $this->told(), 'nothing here is critical');

        DB::table('products')->where('id', 9)->update(['current_stock' => 0]);
        $this->theTaskRuns();
        $this->theTaskRuns();
        $this->assertSame([['lavkoo_pa_kw', 'stock_zero', 3]], $this->told());
    }

    /** What the owner has not said keeps the push where it is: every one of these is a server that tells nobody anything. */
    public static function whatTheOwnerHasNotSaid(): array
    {
        return [
            'it is off' => ['gcc.platform_admin.alerts.push.enabled', false],
            'a word that is no switch' => ['gcc.platform_admin.alerts.push.enabled', 'perhaps'],
            'no severity is named' => ['gcc.platform_admin.alerts.push.severities', ''],
            'a severity there is not' => ['gcc.platform_admin.alerts.push.severities', 'urgent'],
            'no project is named' => ['gcc.platform_admin.alerts.push.project', ' '],
            'the API itself is off' => ['gcc.platform_admin.enabled', false],
        ];
    }

    #[DataProvider('whatTheOwnerHasNotSaid')]
    public function test_nothing_is_told_until_everything_the_owner_decides_is_said(string $setting, mixed $value): void
    {
        config([$setting => $value]);

        $this->artisan(self::COMMAND)->expectsOutputToContain('Nothing was sent.')->assertSuccessful();

        $this->assertSame([], $this->push->calls);
        $this->assertSame(0, DB::table('platform_alert_pushes')->count());
    }

    public function test_as_shipped_it_is_off_names_nothing_and_is_not_on_the_clock(): void
    {
        $shipped = (require config_path('gcc.php'))['platform_admin']['alerts']['push'];
        $this->assertSame(['enabled' => false, 'severities' => '', 'project' => ''], $shipped);

        $this->assertSame([], $this->entriesOfTheClock(on: false));

        $entries = $this->entriesOfTheClock(on: true);
        $this->assertCount(1, $entries);
        $this->assertSame('*/15 * * * *', $entries[0]->expression);
        $this->assertTrue($entries[0]->withoutOverlapping, 'a run that is late is not met by the next one');
    }

    /** The transport this platform ships with sends nothing, and it is the one bound: nobody was told, so nothing may be remembered as told. */
    public function test_nothing_is_remembered_as_told_while_the_transport_that_ships_is_the_one_bound(): void
    {
        $this->app->forgetInstance(PlatformAdminPushTransport::class);
        $log = $this->captureLog();

        $this->artisan(self::COMMAND)->expectsOutputToContain('nobody was told')->assertSuccessful();

        $this->assertSame(0, DB::table('platform_alert_pushes')->count());
        $noted = array_values(array_filter($log->getRecords(), static fn ($record): bool => $record['message'] === 'platform admin push is not configured'));
        $this->assertSame(array_column(self::STANDING, 0), array_map(static fn ($record): string => $record['context']['topics'][0], $noted), 'a staging server can see what would have been sent');

        $this->app->instance(PlatformAdminPushTransport::class, $this->push);
        $this->theTaskRuns();
        $this->assertSame(self::STANDING, $this->told(), 'and every alert that stands is still to be told');
    }

    public function test_what_the_push_service_would_not_take_is_told_by_the_next_run_and_the_rest_by_this_one(): void
    {
        $this->push->whileSending = static fn (array $payload) => $payload['code'] === 'stock_zero' ? throw new RuntimeException('the push service is away') : null;
        $this->theTaskRuns(exitCode: 1);
        $this->assertSame([self::STANDING[1], self::STANDING[2]], $this->told());

        $this->push->whileSending = null;
        $this->theTaskRuns();
        $this->theTaskRuns();
        $this->assertSame([self::STANDING[1], self::STANDING[2], self::STANDING[0]], $this->told());
    }

    public function test_a_push_says_the_market_the_code_and_the_count_and_nothing_of_what_is_behind_the_alert(): void
    {
        $this->theTaskRuns();

        $listed = collect($this->getJson(self::PREFIX . '/alerts', $this->bearer($this->mintToken($this->platformAdmin())))->assertOk()->json('data'));
        $this->assertSame([], $listed->reject(static fn (array $alert): bool => $alert['leads_to'] !== [])->all(), 'the signed-in answer says what each is about');

        $this->assertSame(['market', 'code', 'count'], PlatformAlertPush::SENT);
        $this->assertCount(3, $this->push->sent);
        foreach ($this->push->sent as $push) {
            $this->assertSame(['topic', 'payload', 'dedup'], array_keys($push));
            $this->assertSame(PlatformAlertPush::SENT, array_keys($push['payload']));
            $this->assertMatchesRegularExpression('/^[A-Z]{2}\|[a-z_]+\|\d+$/', implode('|', $push['payload']));
            $this->assertMatchesRegularExpression('/^lavkoo_pa_[a-z_]+$/', $push['topic']);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $push['dedup']);
        }
    }

    public function test_without_the_table_that_remembers_nothing_is_told(): void
    {
        Schema::drop('platform_alert_pushes');

        $this->artisan(self::COMMAND)->expectsOutputToContain('platform_alert_pushes')->assertFailed();

        $this->assertSame([], $this->push->calls);
    }

    /** The list withholds the health alerts from a grant without `health`, and a code with a count of one would say what the list withholds. */
    public function test_an_alert_raised_from_the_health_of_a_market_reaches_only_a_grant_that_holds_health(): void
    {
        $this->buildHealthWorld();
        config(['gcc.platform_admin.alerts.payments_stuck_warning_count' => 1]);
        $this->register($this->mintToken($this->platformAdmin(countries: ['KW'])), phone: 'the-phone-of-an-alerts-viewer-000001');
        $this->register($this->mintToken($this->platformAdmin(countries: ['KW'], grantOverrides: ['capabilities' => json_encode(['alerts', 'health'])])), phone: 'the-phone-of-a-health-viewer-0000001');

        $this->theTaskRuns();

        $ofHealth = app(PlatformAlertService::class)->healthSignalCodes();
        $this->assertContains(['lavkoo_pa_sa_health', 'payments_stuck', 2], $this->told());
        foreach ($this->told() as [$topic, $code]) {
            $this->assertSame(in_array($code, $ofHealth, true), str_ends_with($topic, '_health'), "{$code} went to {$topic}");
        }

        $topics = PlatformAdminDevice::query()->orderBy('id')->get()->map(static fn (PlatformAdminDevice $device): array => $device->topicList())->all();
        $this->assertSame([['lavkoo_pa_level_1', 'lavkoo_pa_kw'], ['lavkoo_pa_level_1', 'lavkoo_pa_kw', 'lavkoo_pa_kw_health']], $topics);
    }

    /** A topic reaches every phone that is on it and there is no request to ask the grant again, so it is asked before the first push leaves. */
    public function test_a_phone_hears_what_its_operators_grant_gives_now_and_not_what_it_gave_when_it_registered(): void
    {
        $operator = $this->platformAdmin(countries: ['SA', 'KW'], grantOverrides: ['capabilities' => json_encode(['alerts', 'health'])]);
        $this->register($this->mintToken($operator), phone: 'the-phone-of-the-operator-0000000001');
        $this->push->calls = [];

        DB::table('platform_admin_grants')->where('id', $operator['grant_id'])->update(['countries' => json_encode(['SA', 'AE']), 'capabilities' => json_encode(['alerts'])]);
        $this->theTaskRuns();

        $hears = ['lavkoo_pa_level_1', 'lavkoo_pa_sa', 'lavkoo_pa_ae'];
        $this->assertSame([
            ['unsubscribe', 'the-phone-of-the-operator-0000000001', ['lavkoo_pa_sa_health', 'lavkoo_pa_kw', 'lavkoo_pa_kw_health']],
            ['subscribe', 'the-phone-of-the-operator-0000000001', $hears],
            ['send', 'lavkoo_pa_kw'],
        ], array_slice($this->push->calls, 0, 3));
        $this->assertSame($hears, PlatformAdminDevice::query()->sole()->topicList());

        $this->push->calls = [];
        $this->theTaskRuns();
        $this->assertSame([], $this->push->calls, 'and a phone that is where it belongs is left alone');
    }

    /** The list of alerts refuses a grant that does not hold `alerts`, and so does the phone. Its registration stays, for the day the grant holds them again. */
    public function test_a_phone_whose_grant_lost_the_alerts_hears_of_none_until_it_is_given_them_back(): void
    {
        $operator = $this->platformAdmin(countries: ['KW'], grantOverrides: ['capabilities' => json_encode(['alerts', 'overview'])]);
        $this->register($this->mintToken($operator), phone: 'the-phone-of-the-operator-0000000001');
        $hears = ['lavkoo_pa_level_1', 'lavkoo_pa_kw'];
        $this->push->calls = [];

        DB::table('platform_admin_grants')->where('id', $operator['grant_id'])->update(['capabilities' => json_encode(['overview'])]);
        $this->theTaskRuns();
        $this->assertSame([['unsubscribe', 'the-phone-of-the-operator-0000000001', $hears]], array_values(array_filter($this->push->calls, static fn (array $call): bool => $call[0] !== 'send')));
        $this->assertSame([], PlatformAdminDevice::query()->sole()->topicList());

        $this->push->calls = [];
        DB::table('platform_admin_grants')->where('id', $operator['grant_id'])->update(['capabilities' => json_encode(['alerts'])]);
        $this->theTaskRuns();
        $this->assertSame([['subscribe', 'the-phone-of-the-operator-0000000001', $hears]], $this->push->calls);
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> what ends an operator's reach without a word to their phone: the table and what is written in it */
    public static function whatEndsAnOperatorsReach(): array
    {
        return [
            'the session went idle' => ['platform_admin_tokens', ['last_used_at' => '2026-11-17 06:00:00', 'created_at' => '2026-11-17 06:00:00']],
            'the session ran out' => ['platform_admin_tokens', ['expires_at' => '2026-11-17 11:59:59']],
            'the grant was withdrawn' => ['platform_admin_grants', ['revoked_at' => '2026-11-17 11:00:00']],
            'the grant came to its end' => ['platform_admin_grants', ['expires_at' => '2026-11-17 11:00:00']],
            'the admin was suspended' => ['admins', ['status' => 0]],
            'the password was changed' => ['admins', ['password' => 'another hash']],
        ];
    }

    #[DataProvider('whatEndsAnOperatorsReach')]
    public function test_the_phone_of_an_operator_who_may_see_nothing_any_more_is_taken_off_before_anything_is_told(string $table, array $written): void
    {
        config(['gcc.platform_admin.session.idle_minutes' => 60]);
        $this->register($this->mintToken($this->platformAdmin(countries: ['KW'])), phone: 'the-phone-of-the-operator-0000000001');
        $this->push->calls = [];

        DB::table($table)->update($written);
        $this->theTaskRuns();

        $this->assertSame(['unsubscribe', 'the-phone-of-the-operator-0000000001', ['lavkoo_pa_level_1', 'lavkoo_pa_kw']], $this->push->calls[0]);
        $this->assertSame(0, DB::table('platform_admin_devices')->count());
        $this->assertCount(3, $this->push->sent);
    }

    /** Signing in again on one phone is the ordinary thing: the phone is registered for both sessions, and the end of the old one is not the end of the new. */
    public function test_a_phone_that_signed_in_again_is_not_silenced_by_the_end_of_its_last_session(): void
    {
        config(['gcc.platform_admin.session.idle_minutes' => 60]);
        $operator = $this->platformAdmin(countries: ['SA', 'KW']);
        $before = $this->mintToken($operator);
        $this->register($before, phone: 'the-phone-of-the-operator-0000000001');
        DB::table('platform_admin_grants')->where('id', $operator['grant_id'])->update(['countries' => json_encode(['KW'])]);
        $this->register($this->mintToken($operator), phone: 'the-phone-of-the-operator-0000000001');
        DB::table('platform_admin_tokens')->where('token_hash', hash('sha256', $before))->update(['last_used_at' => now()->subHours(3), 'created_at' => now()->subHours(3)]);
        $this->push->calls = [];

        $this->theTaskRuns();

        $this->assertSame(['unsubscribe', 'the-phone-of-the-operator-0000000001', ['lavkoo_pa_sa']], $this->push->calls[0], 'it leaves the one topic only the old session had');
        $this->assertSame([['lavkoo_pa_level_1', 'lavkoo_pa_kw']], PlatformAdminDevice::query()->get()->map(static fn (PlatformAdminDevice $device): array => $device->topicList())->all());
    }

    /**
     * A push reaches whoever the push service has on the topic. So a phone the service would not move is not taken for moved: what it may not hear is told
     * to nobody until it is off, every run tries again, and the phones beside it are brought up to date all the same.
     */
    public function test_what_a_phone_may_not_hear_any_more_is_told_to_nobody_until_the_phone_is_off_it(): void
    {
        [$narrowed, $withdrawn, $gains] = ['the-phone-of-a-narrowed-operator-0001', 'the-phone-of-a-withdrawn-operator-001', 'the-phone-of-an-operator-who-gains-01'];
        $operators = array_map(fn (string $phone): array => $this->operatorOn(phone: $phone, countries: ['KW']), [$narrowed, $withdrawn, $gains]);
        $this->grantOf($operators[0], ['countries' => json_encode(['SA'])]);
        $this->grantOf($operators[1], ['revoked_at' => '2026-11-17 11:00:00']);
        $this->grantOf($operators[2], ['countries' => json_encode(['SA', 'KW'])]);

        $this->push->whileMoving = $this->aServiceThatWillNotMove($narrowed, $withdrawn);
        foreach (['the first run', 'the second run'] as $run) {
            $this->theTaskIsStarted()
                ->expectsOutputToContain('Phones the push service would not move: 2. Held back while a phone that may not hear them is on their topic: 2.')
                ->assertFailed();
            $this->assertSame([self::STANDING[1]], $this->told(), "{$run}: the alert of Saudi Arabia, once, and neither of Kuwait's");
            $this->assertEqualsCanonicalizing([$narrowed, $withdrawn, $gains], $this->push->hearing(topic: 'lavkoo_pa_kw'), $run);
        }
        $this->assertSame(['lavkoo_pa_level_1', 'lavkoo_pa_kw', 'lavkoo_pa_sa'], $this->push->on[$gains], 'the phone after the ones that would not move is on what it gained');

        $this->push->whileMoving = null;
        $this->theTaskRuns();

        $this->assertSame([self::STANDING[1], self::STANDING[0], self::STANDING[2]], $this->told(), "Kuwait's alerts are told when nobody hears them who may not");
        $this->assertSame([$gains], $this->push->hearing(topic: 'lavkoo_pa_kw'));
        $this->assertSame([$narrowed, $gains], $this->push->hearing(topic: 'lavkoo_pa_sa'));
        $this->assertSame([], $this->push->on[$withdrawn]);
        $this->assertSame([['lavkoo_pa_level_1', 'lavkoo_pa_sa'], ['lavkoo_pa_level_1', 'lavkoo_pa_sa', 'lavkoo_pa_kw']], $this->registered());

        $this->push->calls = [];
        $this->theTaskRuns();
        $this->assertSame([], $this->push->calls, 'and there is nothing left to do');
    }

    /** A phone that was not put on what it gained is not recorded as if it were: it misses what this run tells, and the next run puts it there. */
    public function test_a_phone_the_push_service_would_not_put_on_a_topic_is_put_on_it_by_the_next_run(): void
    {
        $phone = 'the-phone-of-the-operator-0000000001';
        $operator = $this->operatorOn(phone: $phone, countries: ['AE']);
        $this->grantOf($operator, ['countries' => json_encode(['AE', 'KW'])]);

        $this->push->whileMoving = $this->aServiceThatWillNotMove($phone);
        $this->theTaskIsStarted()->expectsOutputToContain('Phones the push service would not move: 1.')->assertFailed();
        $this->assertSame(self::STANDING, $this->told(), 'it hears nothing it may not, so nothing is held back');
        $this->assertSame([], $this->push->hearing(topic: 'lavkoo_pa_kw'));

        $this->push->whileMoving = null;
        $this->theTaskRuns();
        $this->assertSame([$phone], $this->push->hearing(topic: 'lavkoo_pa_kw'));
    }

    /** An answer that is lost on its way is a push service that may have done what it was asked: the phone is taken off that too when its session ends. */
    public function test_a_phone_is_taken_off_a_topic_the_push_service_put_it_on_without_saying_so(): void
    {
        $phone = 'the-phone-of-the-operator-0000000001';
        $operator = $this->operatorOn(phone: $phone, countries: ['AE']);
        $this->grantOf($operator, ['countries' => json_encode(['AE', 'KW'])]);
        $this->push->whileMoving = function (string $call, string $token, array $topics): void {
            $this->push->on[$token] = $topics;
            throw new RuntimeException('the answer was lost');
        };
        $this->theTaskRuns(exitCode: 1);
        $this->assertSame([$phone], $this->push->hearing(topic: 'lavkoo_pa_kw'));

        $this->push->whileMoving = null;
        $this->grantOf($operator, ['countries' => json_encode(['AE'])]);
        $this->theTaskRuns();
        $this->assertSame(['lavkoo_pa_level_1', 'lavkoo_pa_ae'], $this->push->on[$phone]);
    }

    /** @return array<string, array{0: string}> */
    public static function waysAPhoneIsLetGo(): array
    {
        return ['its session signs out' => ['the session'], 'the operator takes this one phone off' => ['the phone']];
    }

    /** The end of a session waits for nobody, and what it could not do is not forgotten with it. */
    #[DataProvider('waysAPhoneIsLetGo')]
    public function test_a_phone_let_go_while_the_push_service_is_away_is_gone_at_once_and_taken_off_by_the_next_run(string $what): void
    {
        $phone = 'the-phone-of-the-operator-0000000001';
        $token = $this->mintToken($this->platformAdmin(countries: ['KW']));
        $this->register($token, phone: $phone);
        $id = PlatformAdminDevice::query()->sole()->getKey();

        $this->push->whileMoving = $this->aServiceThatWillNotMove($phone);
        if ($what === 'the session') {
            $this->postJson(self::PREFIX . '/auth/logout', [], $this->bearer($token))->assertOk();
        } else {
            $this->deleteJson(self::DEVICES . '/' . $id, [], $this->bearer($token))->assertOk()->assertExactJson(['data' => ['removed' => true]]);
            $this->getJson(self::DEVICES, $this->bearer($token))->assertOk()->assertJsonPath('data.devices', []);
            $this->deleteJson(self::DEVICES . '/' . $id, [], $this->bearer($token))->assertNotFound();
        }
        $this->assertSame([], app(PlatformAdminDevices::class)->sendable());

        $this->theTaskRuns(exitCode: 1);
        $this->assertSame([self::STANDING[1]], $this->told(), 'nothing of Kuwait is told while a phone nobody holds a session on is on its topic');

        $this->push->whileMoving = null;
        $this->theTaskRuns();
        $this->assertSame([], $this->push->on[$phone]);
        $this->assertSame(0, DB::table('platform_admin_devices')->count());
        $this->assertCount(3, $this->told());
    }

    public function test_a_phone_that_registers_again_after_it_was_let_go_is_registered(): void
    {
        $phone = 'the-phone-of-the-operator-0000000001';
        $token = $this->mintToken($this->platformAdmin(countries: ['KW']));
        $this->register($token, phone: $phone);
        $this->push->whileMoving = $this->aServiceThatWillNotMove($phone);
        $this->deleteJson(self::DEVICES . '/' . PlatformAdminDevice::query()->sole()->getKey(), [], $this->bearer($token))->assertOk();

        $this->push->whileMoving = null;
        $this->register($token, phone: $phone);
        $this->getJson(self::DEVICES, $this->bearer($token))->assertOk()->assertJsonPath('data.devices.0.topics', ['lavkoo_pa_level_1', 'lavkoo_pa_kw']);

        $this->theTaskRuns();
        $this->assertSame([$phone], $this->push->hearing(topic: 'lavkoo_pa_kw'));
        $this->assertSame(self::STANDING, $this->told());
    }

    /** One phone registered for two sessions that are both over: the row that is left last is the one that takes it off, whichever that is. */
    public function test_a_phone_let_go_by_two_sessions_is_off_every_topic(): void
    {
        $phone = 'the-phone-of-the-operator-0000000001';
        $operator = $this->platformAdmin(countries: ['KW']);
        [$first, $second] = [$this->mintToken($operator), $this->mintToken($operator)];
        $this->register($first, phone: $phone);
        $this->register($second, phone: $phone);
        $this->push->whileMoving = $this->aServiceThatWillNotMove($phone);
        foreach ([$second, $first] as $token) {
            $this->postJson(self::PREFIX . '/auth/logout', [], $this->bearer($token))->assertOk();
        }
        $this->assertSame([$phone], $this->push->hearing(topic: 'lavkoo_pa_kw'));

        $this->push->whileMoving = null;
        $this->theTaskRuns();
        $this->assertSame([], $this->push->on[$phone]);
        $this->assertSame(0, DB::table('platform_admin_devices')->count());
    }

    /** What a phone was on is still known when a registration that dropped it fails half way: asking again takes it off. */
    public function test_a_registration_the_push_service_refused_forgets_nothing_the_phone_was_on(): void
    {
        $phone = 'the-phone-of-the-operator-0000000001';
        $operator = $this->platformAdmin(countries: ['AE', 'KW']);
        $token = $this->mintToken($operator);
        $this->register($token, phone: $phone);
        $this->grantOf($operator, ['countries' => json_encode(['AE'])]);

        $this->push->whileMoving = $this->aServiceThatWillNotMove($phone);
        $this->postJson(self::DEVICES, ['platform' => 'android', 'push_token' => $phone], $this->bearer($token))->assertServerError();

        $this->push->whileMoving = null;
        $this->register($token, phone: $phone);
        $this->assertSame(['lavkoo_pa_level_1', 'lavkoo_pa_ae'], $this->push->on[$phone]);
    }

    /** Between the code and its migration phones register and sessions end as they did, and the task tells nobody anything: it could not say who is still on what. */
    public function test_until_the_columns_that_say_what_a_phone_is_still_on_are_there_nothing_is_told_and_nothing_fails(): void
    {
        Schema::table('platform_admin_devices', static fn (Blueprint $table) => $table->dropColumn(['unsettled_at', 'ended_at']));
        $this->app->forgetScopedInstances();

        $token = $this->mintToken($this->platformAdmin(countries: ['KW']));
        $this->register($token, phone: 'the-phone-of-the-operator-0000000001');
        $this->assertSame([['lavkoo_pa_level_1', 'lavkoo_pa_kw']], $this->registered());
        $this->artisan(self::COMMAND)->expectsOutputToContain('platform_admin_devices')->assertFailed();
        $this->assertSame([], $this->push->sent);

        $this->postJson(self::PREFIX . '/auth/logout', [], $this->bearer($token))->assertOk();
        $this->assertSame(0, DB::table('platform_admin_devices')->count());

        $migration = require database_path(self::DEVICES_MIGRATION);
        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasColumns('platform_admin_devices', ['unsettled_at', 'ended_at']));
    }

    /** A phone that is still to be taken off a topic is not forgotten by a rollback. */
    public function test_the_columns_are_not_dropped_while_a_phone_is_still_to_be_moved(): void
    {
        $phone = 'the-phone-of-the-operator-0000000001';
        $token = $this->mintToken($this->platformAdmin(countries: ['KW']));
        $this->register($token, phone: $phone);
        $this->push->whileMoving = $this->aServiceThatWillNotMove($phone);
        $this->postJson(self::PREFIX . '/auth/logout', [], $this->bearer($token))->assertOk();
        $migration = require database_path(self::DEVICES_MIGRATION);

        try {
            $migration->down();
            $this->fail('the columns were dropped with what they remember');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('platform_admin_devices', $refusal->getMessage());
        }

        $this->push->whileMoving = null;
        $this->theTaskRuns();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('platform_admin_devices', 'ended_at'));
        $migration->down();
        $migration->up();
    }

    public function test_every_alert_goes_to_a_topic_this_api_names_and_no_other_part_of_the_platform_does(): void
    {
        $this->buildHealthWorld();
        config(['gcc.platform_admin.alerts.payments_stuck_warning_count' => 1]);
        $this->theTaskRuns();

        $topics = app(PlatformAdminTopics::class);
        foreach ($this->told() as [$topic]) {
            $this->assertContains($topic, $topics->all());
            $this->assertTrue($topics->isOurs(topic: $topic));
        }
    }

    /** What was told is not thrown away by a rollback: the alerts that stand would all be told again. */
    public function test_the_migration_is_made_once_and_refuses_to_forget_what_was_told(): void
    {
        $migration = require database_path(self::MIGRATION);
        $this->theTaskRuns();
        $migration->up();
        $this->assertSame(3, DB::table('platform_alert_pushes')->count(), 'a second run of it changes nothing');

        try {
            $migration->down();
            $this->fail('the table was dropped with what it remembers');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('platform_alert_pushes', $refusal->getMessage());
        }

        DB::table('platform_alert_pushes')->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('platform_alert_pushes'));
        $migration->down();
        $migration->up();
        $this->assertTrue(Schema::hasTable('platform_alert_pushes'));
    }

    /** Each run is a process of its own, which starts with none of the figures the last one worked out. */
    private function theTaskRuns(int $exitCode = 0): void
    {
        $this->theTaskIsStarted()->assertExitCode($exitCode);
    }

    private function theTaskIsStarted(): PendingCommand
    {
        $this->app->forgetScopedInstances();

        return $this->artisan(self::COMMAND);
    }

    /** @return array{id: int, grant_id: int} an operator with a phone registered for the markets of their grant */
    private function operatorOn(string $phone, array $countries): array
    {
        $operator = $this->platformAdmin(countries: $countries);
        $this->register($this->mintToken($operator), phone: $phone);

        return $operator;
    }

    /** @param array<string, mixed> $written */
    private function grantOf(array $operator, array $written): void
    {
        DB::table('platform_admin_grants')->where('id', $operator['grant_id'])->update($written);
    }

    /** What a push service that is away from these phones answers when one of them is to be moved. */
    private function aServiceThatWillNotMove(string ...$phones): Closure
    {
        return static fn (string $call, string $phone): mixed => in_array($phone, $phones, true) ? throw new RuntimeException('the push service is away') : null;
    }

    /** @return list<list<string>> the topics of each phone in the table */
    private function registered(): array
    {
        return PlatformAdminDevice::query()->orderBy('id')->get()->map(static fn (PlatformAdminDevice $device): array => $device->topicList())->all();
    }

    /** @return list<array{0: string, 1: string, 2: int}> the topic, the code and the count of each push, in the order they left */
    private function told(): array
    {
        return array_map(static fn (array $push): array => [$push['topic'], $push['payload']['code'], $push['payload']['count']], $this->push->sent);
    }

    private function theShelfOfAProductHolds(int $stock): void
    {
        DB::table('products')->where('id', 7)->update(['current_stock' => $stock]);
    }

    private function register(string $token, string $phone): void
    {
        $this->postJson(self::DEVICES, ['platform' => 'android', 'push_token' => $phone], $this->bearer($token))->assertOk();
    }

    /** @return list<Event> */
    private function entriesOfTheClock(bool $on): array
    {
        config(['gcc.platform_admin.alerts.push.enabled' => $on]);
        $clock = new Schedule();
        ScheduleDefinition::define($clock);

        return array_values(array_filter($clock->events(), static fn (Event $event): bool => str_contains((string) $event->command, self::COMMAND)));
    }
}
