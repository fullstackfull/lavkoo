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
use App\Models\Admin;
use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\Base32;
use App\Services\PlatformAdmin\PhoneAccessOfThePanel;
use App\Services\PlatformAdmin\PhoneKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;

/** The page of the panel that gives and withdraws the access of the management app: the main administrator's alone, off as shipped, and every change on the trail. */
class TheMainAdministratorGivesThePhoneItsAccessTest extends MfaTestCase
{
    private const PAGE = '/admin/settings/phone-access';

    private const PASSWORD = 'the-word-of-the-main-one';

    private Admin $main;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfMinute()->addSeconds(10));
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
        $this->main = $this->adminModel($this->makeAdmin(['admin_role_id' => 1, 'password' => bcrypt(self::PASSWORD)]));
        config(['gcc.platform_admin.access_from_the_panel' => true]);

        // The frame of the panel asks for the settings of a whole shop, which is not what is asked here.
        $frame = sys_get_temp_dir() . '/frame-of-the-panel-' . getmypid();
        File::ensureDirectoryExists("{$frame}/layouts/admin");
        File::put("{$frame}/layouts/admin/app.blade.php", "@yield('content')");
        View::getFinder()->prependLocation($frame);
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($frame));
    }

    public function test_every_key_there_is_stands_on_the_page_once(): void
    {
        $this->assertEqualsCanonicalizing(PlatformAdminGrant::CAPABILITIES, PhoneKeys::all());
    }

    public function test_as_shipped_nothing_is_given_and_what_was_given_can_still_be_withdrawn(): void
    {
        config(['gcc.platform_admin.access_from_the_panel' => (require config_path('gcc.php'))['platform_admin']['access_from_the_panel']]);
        $person = $this->enrolledAdmin();
        $token = $this->signInWithMfa($person);
        $before = DB::table('platform_admin_grants')->count();

        $this->give($this->makeAdmin()['id'])->assertForbidden();
        $this->asMain()->post(self::PAGE . "/{$person['id']}/second-factor", ['step_up_password' => self::PASSWORD])->assertForbidden();
        $this->assertSame($before, DB::table('platform_admin_grants')->count());

        $this->asMain()->post(self::PAGE . "/{$person['id']}/withdraw")->assertRedirect();
        $this->getJson(self::PREFIX . '/me', $this->bearer($token))->assertUnauthorized();
    }

    public function test_nobody_but_the_main_administrator_reaches_any_of_its_addresses(): void
    {
        $person = $this->enrolledAdmin();
        $employee = $this->adminModel($this->makeAdmin(['admin_role_id' => 2]));
        $trail = DB::table('platform_admin_audit_logs')->count();

        foreach (['', "/{$person['id']}/withdraw", "/{$person['id']}/sign-out", "/{$person['id']}/second-factor", "/{$person['id']}/second-factor/confirm"] as $address) {
            $this->actingAs($employee, 'admin')->post(self::PAGE . $address, $this->form($person['id']))->assertRedirect(route('admin.dashboard.index'));
        }
        $this->actingAs($employee, 'admin')->get(self::PAGE)->assertRedirect(route('admin.dashboard.index'));

        $this->assertNull(DB::table('platform_admin_grants')->where('admin_id', $person['id'])->value('revoked_at'));
        $this->assertSame($trail, DB::table('platform_admin_audit_logs')->count());
    }

    public function test_access_is_given_after_the_own_password_for_the_country_of_the_shop_and_says_who_gave_it(): void
    {
        $id = $this->makeAdmin()['id'];

        $this->give($id, ['step_up_password' => 'another'])->assertRedirect();
        $this->assertDatabaseMissing('platform_admin_grants', ['admin_id' => $id]);

        $this->give($id)->assertSessionHasNoErrors()->assertRedirect();
        $this->asMain()->get(self::PAGE)->assertOk()->assertDontSee('KW');

        $grant = PlatformAdminGrant::query()->where('admin_id', $id)->sole();
        $this->assertSame([1, ['SA'], ['overview', 'orders'], $this->main->id], [$grant->level, $grant->countryList(), $grant->capabilityList(), $grant->granted_by]);
        $line = DB::table('platform_admin_audit_logs')->where('action', 'grant.created')->sole();
        $this->assertSame(['panel', $this->main->id], [json_decode($line->context, true)['source'], json_decode($line->context, true)['operator']['admin_id']]);
    }

    public function test_a_country_the_shop_does_not_sell_in_is_refused_and_a_key_that_acts_asks_where_the_approval_is(): void
    {
        $id = $this->makeAdmin()['id'];

        $this->give($id, ['countries' => ['KW']])->assertSessionHasErrors('countries.0');
        $this->give($id, ['keys' => ['orders', 'order_delivery']])->assertSessionHasErrors('approval');
        $this->assertDatabaseMissing('platform_admin_grants', ['admin_id' => $id]);

        $this->give($id, ['keys' => ['orders', 'order_delivery'], 'approval' => 'The letter of the owner'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('platform_admin_grants', ['admin_id' => $id, 'level' => 2]);

        config(['gcc.storefronts.enabled' => true]);
        $this->assertContains('KW', array_keys(app(PhoneAccessOfThePanel::class)->markets()));
    }

    public function test_the_second_factor_is_shown_once_and_counts_only_after_its_code(): void
    {
        $person = $this->platformAdmin();

        $shown = $this->asMain()->post(self::PAGE . "/{$person['id']}/second-factor", ['step_up_password' => self::PASSWORD]);
        $shown->assertOk();
        $this->assertStringContainsString('no-store', (string) $shown->headers->get('Cache-Control'));
        $factor = $shown->original->getData()['factor'];
        $this->assertStringNotContainsString($factor->secret, json_encode(session()->all()) . DB::table('platform_admin_audit_logs')->get()->toJson());

        $right = $this->totpFor(['base32' => $factor->secret, 'secret' => Base32::decode($factor->secret)]);
        $this->asMain()->post(self::PAGE . "/{$person['id']}/second-factor/confirm", ['code' => $right === '000000' ? '000001' : '000000']);
        $this->assertNull(DB::table('platform_admin_mfa_factors')->where('admin_id', $person['id'])->value('confirmed_at'));
        $this->asMain()->post(self::PAGE . "/{$person['id']}/second-factor/confirm", ['code' => $right]);
        $this->assertNotNull(DB::table('platform_admin_mfa_factors')->where('admin_id', $person['id'])->value('confirmed_at'));
        $this->assertSame(['mfa.enrolled', 'mfa.confirm_failed', 'mfa.confirmed'], DB::table('platform_admin_audit_logs')->where('admin_id', $person['id'])->orderBy('id')->pluck('action')->all());
    }

    /** @param array<string, mixed> $changes */
    private function give(int $adminId, array $changes = []): TestResponse
    {
        return $this->asMain()->post(self::PAGE, $changes + $this->form($adminId));
    }

    /** @return array<string, mixed> */
    private function form(int $adminId): array
    {
        return ['admin_id' => $adminId, 'countries' => ['SA'], 'keys' => ['overview', 'orders'], 'step_up_password' => self::PASSWORD];
    }

    private function asMain(): static
    {
        return $this->actingAs($this->main, 'admin');
    }
}
