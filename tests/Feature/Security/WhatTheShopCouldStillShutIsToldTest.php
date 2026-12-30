<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Services\Identity\GuestIdentifier;
use App\Services\Identity\WhoAProviderVouchesFor;
use App\Services\Platform\Policy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** What waits for the owner's word is told where the owner looks, with the way to the place where it is decided (SEC-03, SEC-10, CHK-04). */
final class WhatTheShopCouldStillShutIsToldTest extends TestCase
{
    use OpensTheWholeShop;

    private const EVERY_APP = 'until_the_client_ids_of_your_apps_are_entered_a_sign_in_made_for_another_app_is_taken_too';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        View::share('errors', new ViewErrorBag());
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'status' => 1, 'name' => 'Owner']), 'admin')->withoutMiddleware();
        $this->theShopNames(apps: '');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_page_of_the_social_sign_ins_asks_for_the_apps_of_the_shop_and_keeps_them(): void
    {
        $this->get('/admin/third-party/social-login/view')->assertOk()->assertSee(translate(self::EVERY_APP))->assertSee('name="' . WhoAProviderVouchesFor::APP_CLIENTS . '"', false);

        $this->post(route('admin.third-party.social-login.update', ['google']), ['client_id' => 'web', 'client_secret' => 's', WhoAProviderVouchesFor::APP_CLIENTS => "android-app\r\n ios-app"])->assertRedirect();
        Cache::flush();

        $this->assertSame("android-app\nios-app", collect(json_decode(DB::table('business_settings')->where('type', 'social_login')->value('value'), true))->firstWhere('login_medium', 'google')[WhoAProviderVouchesFor::APP_CLIENTS]);
        $this->assertSame([], WhoAProviderVouchesFor::housesThatDoNotAskForWhom());
        $this->get('/admin/third-party/social-login/view')->assertOk()->assertDontSee(translate(self::EVERY_APP))->assertSee('ios-app');
    }

    public function test_the_page_of_security_tells_what_is_left_open_and_no_longer_what_was_shut(): void
    {
        config(['gcc.staff.second_factor.enabled' => false, 'gcc.staff.step_up.enabled' => false]);
        app(Policy::class)->save(values: [GuestIdentifier::THE_RULE => true]);
        $lines = [
            strtr(translate(':house_does_not_know_yet_which_apps_are_yours'), [':house' => 'Google']),
            translate('guests_with_an_old_release_of_the_app_may_still_buy_without_the_new_proof'),
            translate('the_highest_role_of_the_panel_signs_in_with_a_password_only'),
            translate('weighty_changes_of_the_panel_do_not_ask_for_the_password_again'),
        ];

        $told = $this->get('/admin/monitoring/security')->assertOk();
        array_map(static fn (string $line) => $told->assertSee($line), $lines);
        $this->assertFalse(config('gcc.staff.second_factor.enabled'), 'telling is not switching');

        config(['gcc.staff.second_factor.enabled' => true, 'gcc.staff.step_up.enabled' => true]);
        app(Policy::class)->save(values: [GuestIdentifier::THE_RULE => false]);
        $this->theShopNames(apps: 'android-app');

        $told = $this->get('/admin/monitoring/security')->assertOk();
        array_map(static fn (string $line) => $told->assertDontSee($line), $lines);
    }

    private function theShopNames(string $apps): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'social_login'], ['value' => json_encode([['login_medium' => 'google', 'client_id' => 'web', 'client_secret' => 's', 'status' => 1, WhoAProviderVouchesFor::APP_CLIENTS => $apps]])]);
        foreach (['social_media_for_login' => ['google' => 1, 'facebook' => 0, 'apple' => 0], 'login_options' => ['manual_login' => 1, 'otp_login' => 0, 'social_login' => 1]] as $key => $value) {
            DB::table('login_setups')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
        }
        Cache::flush();
    }
}
