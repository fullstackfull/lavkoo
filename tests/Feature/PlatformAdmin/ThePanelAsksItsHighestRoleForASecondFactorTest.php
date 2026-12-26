<?php

namespace Tests\Feature\PlatformAdmin;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\PlatformAdmin\PlatformAdminMfaEnrolment;
use App\Services\Staff\AdminSecondFactor;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;

/**
 * The panel's highest role signs in with a second factor (the owner's security decisions of 2026-12-24): the one the platform app asks of the same person,
 * behind a switch that ships off. Every sign-in here goes through the real form's address and the real `admin` middleware.
 */
class ThePanelAsksItsHighestRoleForASecondFactorTest extends MfaTestCase
{
    use BuildsAuditLogTable;

    private const PROBE = '/admin/zz-second-factor-probe';

    private const ORDINARY_ROLE = 2;

    /** The sign-in form lets one address try three times a minute; that barrier has its own test, so each try here comes from an address of its own. */
    private int $tries = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // A code belongs to thirty seconds: a test that crossed into the next ones would meet another answer.
        $this->travelTo(now()->startOfMinute()->addSeconds(10));

        $this->buildAuditLogTable();
        DB::table('audit_logs')->delete();
        Schema::table('admins', static fn (Blueprint $table) => $table->string('remember_token', 100)->nullable());
        DB::table('business_settings')->insert([['type' => 'admin_login_url', 'value' => 'the-owner'], ['type' => 'employee_login_url', 'value' => 'the-staff']]);
        $this->releaseEveryRateLimit();

        Route::get(ltrim(self::PROBE, '/'), static fn (): string => 'inside')->middleware(['web', 'admin']);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
        config(['gcc.staff.second_factor.enabled' => true]);
    }

    public function test_as_shipped_the_highest_role_signs_in_with_a_password_alone_and_no_factor_is_looked_for(): void
    {
        config(['gcc.staff.second_factor.enabled' => (require config_path('gcc.php'))['staff']['second_factor']['enabled']]);
        $master = $this->makeAdmin(['id' => 1]);
        Schema::drop('platform_admin_mfa_factors');

        $this->assertStringNotContainsString(AdminSecondFactor::CODE_FIELD, $this->theFormAt('the-owner'));
        $this->signIn($master)->assertRedirect(route('admin.dashboard.index'));

        $this->assertIsInside($master);
        $this->assertSame([], $this->linesAboutTheFactor());
    }

    public function test_a_password_and_the_code_of_the_app_let_the_highest_role_in_whatever_the_number_of_its_account(): void
    {
        foreach ([$this->enrolledAdmin(adminOverrides: ['id' => 1]), $this->enrolledAdmin()] as $master) {
            $this->signIn($master, code: $this->totpFor($master['factor']))->assertRedirect(route('admin.dashboard.index'));

            $this->assertIsInside($master);
            Auth::guard('admin')->logout();
        }

        $this->assertSame([], $this->linesAboutTheFactor(), 'a sign-in that went as it should leaves no line');
    }

    /** One answer for everything, so that nobody learns from it that the password was the right one. */
    public function test_without_the_right_code_the_right_password_is_answered_as_a_wrong_one_is(): void
    {
        $this->freezeTime();
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1]);
        $spent = $this->totpFor($master['factor'], steps: -1);
        DB::table('platform_admin_mfa_factors')->where('admin_id', 1)->update(['last_used_step' => intdiv(now()->timestamp, 30) - 1]);

        $answers = [];
        foreach (['no code' => null, 'a wrong code' => $this->aWrongCodeFor($master), 'a code used before' => $spent, 'not a code' => 'letmein'] as $case => $code) {
            $this->signIn($master, code: $code)->assertRedirect('/login/the-owner');
            $answers[] = $this->lastToast();
            $this->assertIsOutside($case);
        }
        $this->signIn(['password' => 'not-the-password'] + $master, code: $this->totpFor($master['factor']))->assertRedirect('/login/the-owner');
        $answers[] = $this->lastToast();
        $this->assertIsOutside('the right code and a wrong password');

        $this->assertCount(1, array_unique($answers));
        $this->assertStringContainsString('the code is not right', $answers[0]);
        $this->assertSame(
            array_map(static fn (string $reason): array => ['access.second_factor_refused', 'admin 1', ['reason' => $reason]], ['malformed_input', 'wrong_code', 'replayed_code', 'malformed_input']),
            $this->linesAboutTheFactor(),
            'whoever knew the password and did not get in is on the trail each time, without what was typed; a wrong password is not, as before',
        );
    }

    /** @return array<string, array{callable(self, array<string, mixed>): void}> */
    public static function factorsThatLetNobodyIn(): array
    {
        return [
            'none' => [static fn (self $test, array $master): mixed => DB::table('platform_admin_mfa_factors')->delete()],
            'one nobody confirmed' => [static fn (self $test, array $master): mixed => DB::table('platform_admin_mfa_factors')->update(['confirmed_at' => null])],
            'one made for another account that carried this number' => [static fn (self $test, array $master): mixed => DB::table('platform_admin_mfa_factors')->update(['admin_fingerprint' => hash('sha256', 'another')])],
            'one whose secret cannot be read' => [static fn (self $test, array $master): mixed => DB::table('platform_admin_mfa_factors')->update(['secret' => 'not encrypted with this key'])],
            'no table for it yet' => [static fn (self $test, array $master): mixed => Schema::drop('platform_admin_mfa_factors')],
        ];
    }

    #[DataProvider('factorsThatLetNobodyIn')]
    public function test_the_highest_role_does_not_sign_in_while_its_factor_is_not_one_that_works(callable $spoil): void
    {
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1]);
        $spoil($this, $master);

        $this->signIn($master, code: $this->totpFor($master['factor']))->assertRedirect('/login/the-owner');

        $this->assertIsOutside('a factor that does not work');
        $this->assertCount(1, $this->linesAboutTheFactor());
    }

    public function test_a_recovery_code_lets_them_in_once_and_the_trail_says_how_many_are_left(): void
    {
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1]);
        $code = strtoupper($master['factor']['recovery_codes'][3]);

        $this->signIn($master, code: $code)->assertRedirect(route('admin.dashboard.index'));
        $this->assertIsInside($master);
        Auth::guard('admin')->logout();

        $this->signIn($master, code: $code)->assertRedirect('/login/the-owner');
        $this->assertIsOutside('a recovery code that was used');

        $this->assertSame(['access.second_factor_recovery_code_used', 'admin 1', ['recovery_codes_left' => 9]], $this->linesAboutTheFactor()[0]);
    }

    public function test_an_employee_of_any_other_role_signs_in_and_is_remembered_as_before(): void
    {
        $employee = $this->makeAdmin(['id' => 5, 'admin_role_id' => self::ORDINARY_ROLE]);

        $response = $this->signIn($employee, fields: ['remember' => 'on']);

        $response->assertRedirect(route('admin.dashboard.index'))->assertCookie($this->rememberCookie());
        $this->assertIsInside($employee);
    }

    /** The app and the panel are two doors with one key: what was used at one is used at the other, and the guesses at both are counted together. */
    public function test_a_code_used_in_the_app_is_not_taken_at_the_panel_nor_the_other_way_round(): void
    {
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1]);
        $code = $this->totpFor($master['factor']);
        $this->second(['challenge' => $this->challengeFor($master), 'code' => $code])->assertOk();

        $this->signIn($master, code: $code);
        $this->assertIsOutside('a code the app has used');

        $next = $this->totpFor($master['factor'], steps: 1);
        $this->signIn($master, code: $next)->assertRedirect(route('admin.dashboard.index'));
        $this->second(['challenge' => $this->challengeFor($master), 'code' => $next])->assertStatus(401);
    }

    public function test_enough_wrong_codes_shut_the_door_to_a_right_one_until_the_time_is_over(): void
    {
        config(['gcc.platform_admin.mfa.lockout_failures' => 3, 'gcc.platform_admin.mfa.lockout_minutes' => 15]);
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1]);
        $this->second(['challenge' => $this->challengeFor($master), 'code' => $this->aWrongCodeFor($master)])->assertStatus(401);

        $this->signIn($master, code: $this->aWrongCodeFor($master));
        $this->signIn($master, code: $this->aWrongCodeFor($master));
        $this->signIn($master, code: $this->totpFor($master['factor']))->assertRedirect('/login/the-owner');
        $this->assertIsOutside('locked out');

        $this->assertSame(
            [['wrong_code', false], ['wrong_code', true], ['locked_out', false]],
            array_map(static fn (array $line): array => [$line[2]['reason'], $line[2]['locked_out_now'] ?? false], $this->linesAboutTheFactor()),
        );

        $this->travel(16)->minutes();
        $this->signIn($master, code: $this->totpFor($master['factor']))->assertRedirect(route('admin.dashboard.index'));
        $this->assertIsInside($master);
    }

    /** Whoever forgets the code has guessed nothing: the lock that a stranger's guesses close is not closed by them, here or in the app. */
    public function test_a_sign_in_without_a_code_is_no_guess(): void
    {
        config(['gcc.platform_admin.mfa.lockout_failures' => 3]);
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1]);

        foreach (range(1, 4) as $ignored) {
            $this->signIn($master)->assertRedirect('/login/the-owner');
        }

        $this->signIn($master, code: $this->totpFor($master['factor']))->assertRedirect(route('admin.dashboard.index'));
    }

    /** The day it is switched on, everybody of that role who is already inside is asked: the session ends, and so does the cookie that would have opened the next. */
    public function test_a_session_that_was_opened_without_a_code_ends_at_its_next_request(): void
    {
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1]);
        $another = $this->enrolledAdmin();
        $employee = $this->makeAdmin(['id' => 77, 'admin_role_id' => self::ORDINARY_ROLE]);

        foreach ([[$master, '/login/the-owner'], [$another, '/login/the-staff']] as [$account, $form]) {
            config(['gcc.staff.second_factor.enabled' => false]);
            $this->signIn($account)->assertRedirect(route('admin.dashboard.index'));
            $this->assertIsInside($account);

            config(['gcc.staff.second_factor.enabled' => true]);
            $this->nextRequest()->get(self::PROBE)->assertRedirect($form);
            $this->assertIsOutside('a session from before the switch');
        }

        config(['gcc.staff.second_factor.enabled' => false]);
        $this->signIn($employee);
        config(['gcc.staff.second_factor.enabled' => true]);
        $this->assertIsInside($employee);
    }

    public function test_nobody_who_needs_a_code_is_remembered_and_a_cookie_from_before_opens_nothing(): void
    {
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1, 'remember_token' => $token = Str::random(60)]);
        $cookie = "1|{$token}|" . DB::table('admins')->where('id', 1)->value('password');

        config(['gcc.staff.second_factor.enabled' => false]);
        $this->nextRequest()->withCookie($this->rememberCookie(), $cookie)->get(self::PROBE)->assertOk();
        session()->flush();

        config(['gcc.staff.second_factor.enabled' => true]);
        $this->nextRequest()->withCookie($this->rememberCookie(), $cookie)->get(self::PROBE)->assertRedirect('/login/the-owner');
        $this->assertNotSame($token, DB::table('admins')->where('id', 1)->value('remember_token'), 'the cookie is spent, not only refused');
        $this->defaultCookies = [];

        $this->signIn($master, code: $this->totpFor($master['factor']), fields: ['remember' => 'on'])
            ->assertRedirect(route('admin.dashboard.index'))->assertCookieMissing($this->rememberCookie());
    }

    /** @return array<string, array{callable(self): void}> */
    public static function whatEndsASessionThatACodeOpened(): array
    {
        return [
            'the factor was reset on the server' => [static fn (): mixed => app(PlatformAdminMfaEnrolment::class)->reset(adminId: 1)],
            'the factor was replaced by a new one' => [static function (self $test): void {
                app(PlatformAdminMfaEnrolment::class)->reset(adminId: 1);
                $test->enrolFactor(adminId: 1);
            }],
            'the session says it was somebody else' => [static fn (): mixed => session()->put(AdminSecondFactor::SESSION_KEY, ['admin' => 2] + session(AdminSecondFactor::SESSION_KEY))],
            'the session holds something else there' => [static fn (): mixed => session()->put(AdminSecondFactor::SESSION_KEY, true)],
        ];
    }

    #[DataProvider('whatEndsASessionThatACodeOpened')]
    public function test_a_session_lasts_only_as_long_as_the_factor_that_opened_it(callable $end): void
    {
        $master = $this->enrolledAdmin(adminOverrides: ['id' => 1]);
        $this->signIn($master, code: $this->totpFor($master['factor']));
        $this->assertIsInside($master);

        $end($this);

        $this->nextRequest()->get(self::PROBE)->assertRedirect('/login/the-owner');
        $this->assertIsOutside('the factor is not the one that let them in');
    }

    public function test_both_forms_ask_for_the_code_and_say_who_needs_it_only_while_it_is_asked(): void
    {
        foreach (['the-owner', 'the-staff'] as $form) {
            $page = $this->theFormAt($form);

            $this->assertStringContainsString('name="' . AdminSecondFactor::CODE_FIELD . '"', $page);
            $this->assertStringContainsString('autocomplete="one-time-code"', $page);
            $this->assertStringContainsString('Only the accounts of the top management need it', $page);
        }
    }

    /** @param array<string, mixed> $fields */
    private function signIn(array $account, ?string $code = null, array $fields = []): TestResponse
    {
        $isTheFirst = $account['id'] === 1;

        return $this->nextRequest()->from($isTheFirst ? '/login/the-owner' : '/login/the-staff')->withServerVariables(['REMOTE_ADDR' => '203.0.113.' . ++$this->tries])
            ->post('/login', ['email' => $account['email'], 'password' => $account['password'], 'role' => $isTheFirst ? 'admin' : 'employee'] + ($code === null ? [] : [AdminSecondFactor::CODE_FIELD => $code]) + $fields);
    }

    /** One process serves every request of a test and keeps whom the guard resolved and the cookies it was to send; a server starts with neither. */
    private function nextRequest(): static
    {
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();

        return $this;
    }

    /** @return list<array{string, string, array<string, mixed>}> what the trail says of a second factor, oldest first: the action, whom it is about, and what is told of it */
    private function linesAboutTheFactor(): array
    {
        return DB::table('audit_logs')->where('action', 'like', 'access.second_factor%')->orderBy('id')->get()
            ->map(static fn (object $line): array => [$line->action, "{$line->subject_type} {$line->subject_id}", json_decode($line->context, true)])->all();
    }

    private function assertIsInside(array $account): void
    {
        $this->nextRequest()->get(self::PROBE)->assertOk()->assertSee('inside');
        $this->assertSame($account['id'], Auth::guard('admin')->id());
    }

    private function assertIsOutside(string $case): void
    {
        $this->nextRequest();
        $this->assertFalse(Auth::guard('admin')->check(), $case);
        $this->get(self::PROBE)->assertNotFound();
    }

    private function aWrongCodeFor(array $account): string
    {
        $right = array_map(fn (int $steps): string => $this->totpFor($account['factor'], steps: $steps), range(-2, 2));

        return (string) collect(range(100000, 100010))->map(static fn (int $code): string => (string) $code)->first(static fn (string $code): bool => !in_array($code, $right, true));
    }

    private function rememberCookie(): string
    {
        return Auth::guard('admin')->getRecallerName();
    }

    private function lastToast(): string
    {
        return (string) data_get(collect(session('laravel-toaster-magic::messages'))->last(), 'message');
    }

    private function theFormAt(string $address): string
    {
        return (string) $this->nextRequest()->withServerVariables(['REMOTE_ADDR' => '198.51.100.' . ++$this->tries])->get("/login/{$address}")->assertOk()->getContent();
    }
}
