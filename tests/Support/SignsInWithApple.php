<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

/**
 * A social sign-in of the app from end to end without leaving the machine: the shop's Apple settings, a signing key made for the run and
 * read from a folder of the test, Apple's answer faked, and Passport's own tables for the token the customer gets.
 *
 * Apple is the one of the three whose call goes through the framework's client, which a test can answer for; the other two open a
 * connection of their own.
 */
trait SignsInWithApple
{
    private const PASSPORT_TABLES = [
        '2016_06_01_000001_create_oauth_auth_codes_table', '2016_06_01_000002_create_oauth_access_tokens_table',
        '2016_06_01_000003_create_oauth_refresh_tokens_table', '2016_06_01_000004_create_oauth_clients_table',
        '2016_06_01_000005_create_oauth_personal_access_clients_table',
    ];

    protected function letCustomersSignInWithApple(): void
    {
        foreach (self::PASSPORT_TABLES as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        DB::table('oauth_clients')->insert([
            'id' => 1, 'name' => 'Customer app', 'secret' => 'throwaway-secret', 'provider' => 'users', 'redirect' => 'http://localhost',
            'personal_access_client' => 1, 'password_client' => 0, 'revoked' => 0,
        ]);
        DB::table('oauth_personal_access_clients')->insert(['client_id' => 1]);
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('temporary_token')->nullable();
        });

        if (!Schema::hasTable('login_setups')) {
            Schema::create('login_setups', static function (Blueprint $table): void {
                $table->id();
                $table->string('key')->nullable();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        $apple = [
            'team_id' => 'TEAM', 'key_id' => 'KEY', 'client_id' => 'shop.test', 'service_file' => 'key.p8',
            'redirect_url' => 'https://shop.test/apple',
        ];
        DB::table('business_settings')->insert(['type' => 'apple_login', 'value' => json_encode([$apple])]);
        $this->keepAppleSigningKey();
    }

    /** What the app posts after Apple has let this customer in. */
    protected function whatAppleSaysOf(User $customer): array
    {
        $claims = base64_encode((string) json_encode(['email' => $customer->email, 'sub' => 'apple-user']));
        Http::fake(['https://appleid.apple.com/auth/token' => Http::response(['id_token' => "header.{$claims}.signature"])]);

        return ['token' => 'from-the-app', 'unique_id' => 'one-time-code', 'medium' => 'apple', 'email' => $customer->email];
    }

    private function keepAppleSigningKey(): void
    {
        $folder = storage_path('framework/testing/apple');
        URL::useAssetOrigin('file://' . $folder);
        openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $key);
        $path = substr(dynamicStorage(path: 'storage/app/public/apple-login/key.p8'), strlen('file://'));
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $key);
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($folder));
    }
}
