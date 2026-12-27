<?php

namespace Tests\Feature\Security;

use App\Services\Identity\PasswordOfAProviderAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/** What the provider and everybody else can read of an account is never what opens it; a password its owner has set still does. */
class AnAccountOfAProviderIsNotOpenedByItsOwnNameTest extends CustomerPasswordResetTestCase
{
    private const SOCIAL_ID = '104412345678901234567';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::hasColumn('users', 'social_id') || Schema::table('users', static fn ($table) => $table->string('social_id')->nullable());
    }

    public function test_the_app_refuses_the_email_and_the_providers_number_as_a_password(): void
    {
        foreach ([self::OWNER_EMAIL, self::SOCIAL_ID] as $known) {
            $id = $this->customer(self::OWNER_PHONE, self::OWNER_EMAIL, ['password' => Hash::make($known), 'social_id' => self::SOCIAL_ID, 'login_medium' => 'apple']);

            $this->assertLessThan(500, $this->loginWithTheApp(self::OWNER_EMAIL, $known, 'email')->getStatusCode());
            $this->assertSame(0, $this->tokensOf($id));
            DB::table('users')->where('id', $id)->delete();
        }
    }

    public function test_the_website_refuses_it_too(): void
    {
        $this->customer(self::OWNER_PHONE, self::OWNER_EMAIL, ['password' => Hash::make(self::OWNER_EMAIL), 'social_id' => self::SOCIAL_ID]);

        $this->post('/customer/auth/login', ['login_type' => 'manual-login', 'user_identity' => self::OWNER_EMAIL, 'password' => self::OWNER_EMAIL]);
        $this->assertGuest('customer');
    }

    public function test_a_password_the_owner_has_set_opens_it(): void
    {
        $id = $this->customer(self::OWNER_PHONE, self::OWNER_EMAIL, ['password' => Hash::make(self::NEW_PASSWORD), 'social_id' => self::SOCIAL_ID]);

        $this->loginWithTheApp(self::OWNER_EMAIL, self::NEW_PASSWORD, 'email')->assertOk();
        $this->assertSame(1, $this->tokensOf($id));
    }

    public function test_a_new_account_of_a_provider_begins_with_a_password_nobody_knows(): void
    {
        $this->assertFalse(Hash::check(self::OWNER_EMAIL, PasswordOfAProviderAccount::nobodyKnows()));
        foreach (['Customer/Auth/SocialAuthController', 'RestAPI/v1/auth/SocialAuthController', 'RestAPI/v1/auth/CustomerAPIAuthController', 'Customer/Auth/CustomerAuthController'] as $door) {
            $this->assertStringNotContainsString('bcrypt(random_int', file_get_contents(app_path("Http/Controllers/{$door}.php")));
            $this->assertDoesNotMatchRegularExpression('/bcrypt\(\$(data|userSocialData)/', file_get_contents(app_path("Http/Controllers/{$door}.php")));
        }
    }
}
