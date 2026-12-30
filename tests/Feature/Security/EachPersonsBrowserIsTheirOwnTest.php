<?php

namespace Tests\Feature\Security;

use App\Enums\SellerPushSubject;
use App\Models\Seller;
use App\Models\SellerDevice;
use App\Services\Notification\SellerPhones;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A browser signed in to the vendor panel follows the rule a phone does: it is its person's own, it is alerted of what they may read, and it is let
 * go of when they sign out. Driven through the panel's real routes, with the middleware that knows a staff member from the owner left on; who would
 * be alerted is asked of the one reader every sender asks.
 *
 * While the setting is off the shop's row names one browser and saving it is the owner's alone, which
 * {@see VendorStaffBankPushTokenAndGetWritesTest} holds.
 */
class EachPersonsBrowserIsTheirOwnTest extends VendorPanelTestCase
{
    private const OWNERS_BROWSER = 'browser-of-the-owner';

    private const STAFF_BROWSER = 'browser-of-the-staff';

    private int $packer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffTables();
        Schema::table('sellers', static function (Blueprint $table): void {
            foreach (['auth_token', 'cm_firebase_token', 'cm_firebase_token_web', 'app_language'] as $column) {
                $table->string($column)->nullable();
            }
        });
        $this->app->instance('firebase.messaging', new class {
        });
        Schema::dropIfExists('seller_devices');
        (require database_path('migrations/2027_03_12_110000_create_seller_devices_table.php'))->up();
        config(['gcc.seller.staff_phones' => true]);

        $this->packer = $this->insertStaffMember(name: 'packer', permissions: ['orders.view']);
        $this->signInAs(self::SELLER);
        $this->saveTheBrowser(self::OWNERS_BROWSER);
        $this->flushSession();
    }

    public function test_a_staff_browser_is_told_beside_the_owners_and_replaces_nothing(): void
    {
        $this->signInAsStaff($this->packer);
        $this->saveTheBrowser(self::STAFF_BROWSER);

        $this->assertSame(self::OWNERS_BROWSER, DB::table('sellers')->where('id', self::SELLER)->value('cm_firebase_token_web'));
        $this->assertSame([SellerDevice::WEB, SellerDevice::WEB], DB::table('seller_devices')->pluck('platform')->all());
        $this->assertEqualsCanonicalizing([self::OWNERS_BROWSER, self::STAFF_BROWSER], $this->toldOf(SellerPushSubject::Orders));
        $this->assertSame([self::OWNERS_BROWSER], $this->toldOf(SellerPushSubject::Payouts));
    }

    public function test_a_staff_member_who_signs_out_of_the_panel_silences_their_browser_alone(): void
    {
        $this->signInAsStaff($this->packer);
        $this->saveTheBrowser('another-browser-of-the-staff');
        $this->saveTheBrowser(self::STAFF_BROWSER);

        $this->get('/vendor/staff-auth/logout')->assertRedirect();

        $this->assertEqualsCanonicalizing([self::OWNERS_BROWSER, 'another-browser-of-the-staff'], $this->toldOf(SellerPushSubject::Orders));
    }

    /** The panel's own sign-out is the button on every page, a staff member's included, and it leaves the owner's browser where it is. */
    public function test_the_panels_own_sign_out_silences_whoever_pressed_it(): void
    {
        $this->signInAsStaff($this->packer);
        $this->saveTheBrowser(self::STAFF_BROWSER);

        $this->get('/vendor/auth/logout')->assertRedirect();
        $this->assertSame([self::OWNERS_BROWSER], $this->toldOf(SellerPushSubject::Orders));

        $this->signInAs(self::SELLER);
        $this->saveTheBrowser(self::OWNERS_BROWSER);
        $this->get('/vendor/auth/logout')->assertRedirect();
        $this->assertSame([], $this->toldOf(SellerPushSubject::Orders));
        $this->assertSame(0, DB::table('seller_devices')->count());
    }

    public function test_a_browser_one_person_leaves_to_another_is_told_of_what_the_new_one_may_read(): void
    {
        $this->signInAsStaff($this->packer);
        $this->saveTheBrowser(self::OWNERS_BROWSER);

        $this->assertSame([self::OWNERS_BROWSER], $this->toldOf(SellerPushSubject::Orders));
        $this->assertSame([], $this->toldOf(SellerPushSubject::Payouts), 'the shop\'s row still named the browser as its owner\'s');
    }

    public function test_an_owner_who_changes_their_password_in_the_panel_is_alerted_nowhere_and_their_staff_still_are(): void
    {
        $this->signInAsStaff($this->packer);
        $this->saveTheBrowser(self::STAFF_BROWSER);
        $this->flushSession();

        $this->signInAs(self::SELLER)->patchJson('/vendor/profile/update/' . self::SELLER, ['password' => 'Another-Pass-1!', 'confirm_password' => 'Another-Pass-1!', 'current_password' => self::OWN_PASSWORD])->assertOk();

        $this->assertSame([self::STAFF_BROWSER], $this->toldOf(SellerPushSubject::Orders));
    }

    public function test_an_owner_who_resets_their_password_from_the_link_is_alerted_nowhere_and_their_staff_still_are(): void
    {
        $this->signInAsStaff($this->packer);
        $this->saveTheBrowser(self::STAFF_BROWSER);
        $this->flushSession();
        auth()->guard('seller')->logout();
        Schema::dropIfExists('password_resets');
        Schema::create('password_resets', static function (Blueprint $table): void {
            $table->id();
            foreach (['identity', 'token', 'user_type'] as $column) {
                $table->string($column);
            }
            $table->timestamps();
        });
        $owner = Seller::findOrFail(self::SELLER);
        $owner->forceFill(['email' => 'owner@example.test', 'cm_firebase_token' => 'phone-only-the-shops-row-names', 'auth_token' => 'signed-in'])->save();
        DB::table('password_resets')->insert(['identity' => 'owner@example.test', 'token' => 'the-link', 'user_type' => 'seller']);
        $this->assertContains('phone-only-the-shops-row-names', $this->toldOf(SellerPushSubject::Orders));

        $this->post('/vendor/auth/forgot-password/reset-password', ['reset_token' => 'the-link', 'password' => 'Another-Pass-1!', 'confirm_password' => 'Another-Pass-1!'])
            ->assertRedirect(route('vendor.auth.login'));

        $this->assertSame([self::STAFF_BROWSER], $this->toldOf(SellerPushSubject::Orders));
    }

    public function test_a_member_who_may_do_nothing_registers_a_browser_that_is_told_nothing(): void
    {
        $this->signInAsStaff($this->insertStaffMember(name: 'newcomer', permissions: null));
        $this->saveTheBrowser(self::STAFF_BROWSER);

        foreach (SellerPushSubject::cases() as $subject) {
            $this->assertSame([self::OWNERS_BROWSER], $this->toldOf($subject), $subject->name);
        }
    }

    private function saveTheBrowser(string $token): void
    {
        $this->postJson('/vendor/system/save-fcm-web-token', ['token' => $token])->assertOk();
    }

    /** @return list<string> */
    private function toldOf(SellerPushSubject $subject): array
    {
        return array_column(app(SellerPhones::class)->of(seller: Seller::findOrFail(self::SELLER), subject: $subject), 'token');
    }
}
