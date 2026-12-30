<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Models\Admin;
use App\Models\BusinessSetting;
use App\Services\PushNotificationService;
use App\Services\Settings\MaskedCredentials;
use App\Services\Settings\StoredCredentials;
use Aws\S3\S3Client;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\UsesAnApplicationKeyOfItsOwn;
use Tests\TestCase;

/**
 * Every page of the panel that stores a key is saved at its own address, with the keys as the page showed them, in each form a key may lie in. The keys of
 * that page, and of its neighbours in the same row, are afterwards the bytes they were: only a key typed anew replaces one.
 */
class APageThatIsSavedLeavesEveryKeyAsItLiesTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;
    use UsesAnApplicationKeyOfItsOwn;

    private const SERVICE_ACCOUNT = ['type' => 'service_account', 'private_key_id' => 'secret-push-id', 'private_key' => "secret-push\nkey", 'client_email' => 'a@shop.test'];

    private const MAIL = ['name' => 'Shop', 'host' => 'mail.shop.test', 'driver' => 'smtp', 'port' => '587', 'username' => 'shop', 'encryption' => 'tls'];

    private const STATES = ['plain', 'plain and masked', 'encrypted', 'encrypted and masked', 'does not open'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        $this->buildAuditLogTable();
        $this->useAnApplicationKeyOfItsOwn();
        $this->buildTheKeys();
        config(['addon_admin_routes' => []]);
        $this->withoutMiddleware([AdminMiddleware::class, ActivationCheckMiddleware::class]);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
        Http::preventStrayRequests();
        // Neither writes a file of the shop nor asks the storage provider.
        $this->app->bind(PushNotificationService::class, static fn () => new class extends PushNotificationService {
            public function __construct()
            {
            }

            public function firebaseConfigFileGenerate(array $config): void
            {
            }
        });
        $this->app->bind(S3Client::class, static fn () => new class {
            public function listBuckets(): void
            {
            }
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::dropIfExists('ai_settings');
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function everyPageInEveryState(): array
    {
        $cases = [];
        foreach (['mail', 'sendgrid', 'google', 'facebook', 'apple', 'map', 'push', 'recaptcha', 'storage', 'ai', 'ai limits', 'payment', 'paymera', 'sms'] as $page) {
            foreach (self::STATES as $state) {
                $cases["{$page}: {$state}"] = [$page, $state];
            }
        }

        return $cases;
    }

    #[DataProvider('everyPageInEveryState')]
    public function test_a_page_saved_as_it_was_shown_changes_no_key(string $page, string $state): void
    {
        $this->keysLieAs(state: $state);
        $asTheyLay = $this->keys();

        $this->savePage(page: $page);

        $this->assertSame($asTheyLay, $this->keys());
    }

    #[DataProvider('everyPageInEveryState')]
    public function test_a_key_typed_anew_is_kept_in_the_form_the_owner_chose_and_no_other_key_moves(string $page, string $state): void
    {
        if ($page === 'ai limits') {
            $this->savePage(page: $page, typed: 'x');
            $this->assertStringContainsString('secret-ai', json_encode($this->keys()), 'this page asks for no key');

            return;
        }

        $this->keysLieAs(state: $state);
        $asTheyLay = $this->keys();

        $this->savePage(page: $page, typed: 'a-key-typed-anew');

        $changed = array_diff_assoc($this->keys(), $asTheyLay);
        $this->assertNotSame([], $changed);
        foreach ($changed as $place => $stored) {
            $this->assertStringContainsString($this->placeOf(page: $page), $place);
            str_starts_with($state, 'plain') ? $this->assertStringContainsString('a-key-typed-anew', $stored) : $this->assertStringStartsWith('encrypted:v1:', $stored);
        }
        $trail = json_encode(DB::table('audit_logs')->get(), JSON_UNESCAPED_SLASHES);
        $this->assertStringNotContainsString('a-key-typed-anew', $trail);
        $this->assertStringNotContainsString('secret-', $trail);
        $this->assertStringNotContainsString('encrypted:v1:', $trail);
    }

    /** Two rows of one name, as an old shop may hold them, each keep their own key. */
    public function test_each_of_two_rows_of_one_name_keeps_its_own_key(): void
    {
        DB::table('business_settings')->insert(['type' => 'mail_config', 'value' => json_encode(self::MAIL + ['password' => 'secret-of-the-second-row'])]);
        $this->keysLieAs(state: 'does not open');
        $asTheyLay = $this->keys();

        $this->savePage(page: 'mail');

        $this->assertSame($asTheyLay, $this->keys());
    }

    private function savePage(string $page, ?string $typed = null): void
    {
        $shown = fn (string $name, mixed $value): mixed => $typed ?? app(MaskedCredentials::class)->shown(key: $name, value: $value);
        $set = static fn (string $type): array => (array) json_decode((string) BusinessSetting::query()->where('type', $type)->first()->value, true);
        $house = static fn (string $type, string $name): array => collect($set($type))->firstWhere('login_medium', $name);
        $gateway = static fn (string $name): array => app(StoredCredentials::class)->decode(text: DB::table('addon_settings')->where('key_name', $name)->value('live_values'));
        $third = 'admin.third-party.';

        [$route, $form] = match ($page) {
            'mail' => [$third . 'mail.update', ['status' => 1, 'email' => 'new@shop.test', 'password' => $shown('password', $set('mail_config')['password'])] + self::MAIL],
            'sendgrid' => [$third . 'mail.update-sendgrid', ['status' => 1, 'email' => 'new@shop.test', 'password' => $shown('password', $set('mail_config_sendgrid')['password'])] + self::MAIL],
            'google', 'facebook' => [route($third . 'social-login.update', ['service' => $page]), ['client_id' => 'another', 'client_secret' => $shown('client_secret', $house('social_login', $page)['client_secret'])]],
            'apple' => [route($third . 'social-login.update-apple', ['service' => 'apple']), [
                'client_id' => 'another', 'team_id' => 'T', 'key_id' => $typed ?? $house('apple_login', 'apple')['key_id'], 'client_secret' => $shown('client_secret', $house('apple_login', 'apple')['client_secret']),
            ]],
            'map' => [$third . 'map-api', ['map_api_key' => 'of-the-browser', 'status' => 1, 'map_api_key_server' => $shown('map_api_key_server', getWebConfig('map_api_key_server'))]],
            'push' => [$third . 'firebase-configuration.setup', ['fcm_project_id' => 'p', 'push_notification_key' => $this->thePushKeyAsTheBrowserSendsIt(value: $set('push_notification_key'), typed: $typed)]],
            'recaptcha' => ['admin.settings.authentication.update', [
                'status' => 0, 'site_key' => $set('recaptcha')['site_key'], 'secret_key' => $typed ?? $set('recaptcha')['secret_key'], 'recaptcha_minimum_score' => 0.4, 'forgot_password_verification' => 'email',
            ]],
            'storage' => [$third . 'storage-connection-settings.s3-credential', [
                's3_key' => $typed ?? $set('storage_connection_s3_credential')['key'], 's3_secret' => $shown('secret', $set('storage_connection_s3_credential')['secret']),
                's3_region' => 'eu', 's3_bucket' => 'files', 's3_url' => 'https://files.shop.test',
            ]],
            'ai' => [$third . 'ai-setting.store', ['status' => 0, 'organization_id' => 'o', 'api_key' => $shown('api_key', \Modules\AI\app\Models\AISetting::query()->first()->api_key)]],
            'ai limits' => [$third . 'ai-setting.vendors-usage-limits-update', ['generate_limit' => 7, 'image_upload_limit' => 7]],
            'payment' => [$third . 'payment-method.addon-payment-set', ['gateway' => 'stripe', 'mode' => 'live', 'status' => 0, 'gateway_title' => 'New name',
                'api_key' => $shown('api_key', $gateway('stripe')['api_key']), 'published_key' => $shown('published_key', $gateway('stripe')['published_key'])]],
            'paymera' => [$third . 'payment-method.addon-payment-set', ['gateway' => 'paymera', 'mode' => 'live', 'status' => 0, 'gateway_title' => 'New name', 'terminal_id' => 'T-2', 'username' => 'u',
                'token' => $shown('token', $gateway('paymera')['token']), 'secret_key' => $typed ?? '']],
            // Switched on, so that the page switches every other sender off in its own row.
            'sms' => [$third . 'addon-sms-set', ['gateway' => 'nexmo', 'mode' => 'live', 'status' => 1, 'from' => 'New', 'otp_template' => 'Code #OTP#',
                'api_key' => $shown('api_key', $gateway('nexmo')['api_key']), 'api_secret' => $shown('api_secret', $gateway('nexmo')['api_secret']), 'token' => $shown('token', $gateway('nexmo')['token'])]],
        };

        $method = in_array($page, ['payment', 'paymera', 'sms'], true) ? 'put' : 'post';
        $answer = $this->{$method}(str_starts_with($route, 'http') ? $route : route($route), $form);
        $this->assertLessThan(500, $answer->status(), (string) $answer->exception);
        $this->app->forgetScopedInstances();
    }

    /** A text of several lines comes back from a browser with the line ends of a form. */
    private function thePushKeyAsTheBrowserSendsIt(array $value, ?string $typed): string
    {
        $account = $typed === null ? $value : ['private_key' => $typed, 'private_key_id' => $typed] + $value;
        $text = str_replace("\n", "\r\n", json_encode($account, JSON_PRETTY_PRINT));

        return $typed !== null ? $text : app(MaskedCredentials::class)->shown(key: 'push_notification_key', value: $text);
    }

    private function placeOf(string $page): string
    {
        return [
            'mail' => 'mail_config.', 'sendgrid' => 'mail_config_sendgrid.', 'google' => 'social_login.0.', 'facebook' => 'social_login.1.', 'apple' => 'apple_login.0.', 'map' => 'map_api_key_server',
            'push' => 'push_notification_key.', 'recaptcha' => 'recaptcha.', 'storage' => 'storage_connection_s3_credential.', 'ai' => 'ai', 'payment' => 'stripe.', 'paymera' => 'paymera.', 'sms' => 'nexmo.',
        ][$page];
    }

    private function keysLieAs(string $state): void
    {
        if (!str_starts_with($state, 'plain')) {
            $this->artisan('gcc:stored-keys encrypt --apply')->assertSuccessful()->run();
        }
        if ($state === 'does not open') {
            $this->useAnApplicationKeyOfItsOwn();
        }
        config(['gcc.staff.credentials.masked' => str_ends_with($state, 'masked')]);
        $this->app->forgetScopedInstances();
        cache()->flush();
    }

    /** Every value that is, or holds, a key, as its bytes lie in the database, by the place it lies in. @return array<string, string> */
    private function keys(): array
    {
        $rows = DB::table('business_settings')->whereIn('type', StoredCredentials::SETTINGS)->orderBy('id')->get()->map(static fn (object $row, int $at): array => ["{$row->type}.{$at}" => $row->value]);
        $rows = array_merge(...$rows->all()) + ['ai' => DB::table('ai_settings')->value('api_key')];
        foreach (DB::table('addon_settings')->orderBy('key_name')->get() as $row) {
            $rows["{$row->key_name}.live"] = $row->live_values;
            $rows["{$row->key_name}.test"] = $row->test_values;
        }

        $keys = [];
        foreach ($rows as $place => $text) {
            $set = json_decode($text, true);
            $place = preg_replace('/\.\d+$/', is_array($set) ? '' : '$0', $place) . (is_array($set) && isset($keys[$place]) ? '#2' : '');
            foreach (is_array($set) ? \Illuminate\Support\Arr::dot($set) : ['' => $text] as $field => $value) {
                if (is_string($value) && (str_contains($value, 'secret-') || str_contains($value, 'encrypted:') || str_contains($value, 'typed-anew') || app(MaskedCredentials::class)->isCredential(key: Str::afterLast($field, '.')))) {
                    $at = "{$place}.{$field}";
                    $keys[isset($keys[$at]) ? "{$at}#2" : $at] = $value;
                }
            }
        }

        return $keys;
    }

    private function buildTheKeys(): void
    {
        foreach ([
            'mail_config' => self::MAIL + ['status' => 0, 'password' => 'secret-mail'],
            'mail_config_sendgrid' => self::MAIL + ['status' => 1, 'password' => 'secret-sendgrid'],
            'social_login' => [
                ['login_medium' => 'google', 'client_id' => 'g', 'client_secret' => 'secret-google', 'status' => 1],
                ['login_medium' => 'facebook', 'client_id' => 'f', 'client_secret' => 'secret-facebook', 'status' => 1],
            ],
            'apple_login' => [['login_medium' => 'apple', 'client_id' => 'a', 'client_secret' => 'secret-apple', 'status' => 1, 'team_id' => 't', 'key_id' => 'secret-apple-id', 'service_file' => 'old.p8', 'redirect_url' => '']],
            'push_notification_key' => self::SERVICE_ACCOUNT,
            'recaptcha' => ['status' => 0, 'site_key' => 'secret-site', 'secret_key' => 'secret-recaptcha'],
            'storage_connection_s3_credential' => ['driver' => 's3', 'key' => 'secret-storage-id', 'secret' => 'secret-storage', 'region' => 'eu'],
        ] as $type => $set) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => json_encode($set, JSON_PRETTY_PRINT)]);
        }
        DB::table('business_settings')->updateOrInsert(['type' => 'map_api_key_server'], ['value' => 'secret-map']);

        Schema::dropIfExists('ai_settings');
        Schema::create('ai_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('ai_name');
            $table->longText('api_key')->nullable();
            $table->string('organization_id')->nullable();
            $table->integer('image_upload_limit')->default(0);
            $table->integer('generate_limit')->default(0);
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
        });
        DB::table('ai_settings')->insert(['ai_name' => 'OpenAI', 'api_key' => 'secret-ai', 'status' => 1]);

        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key_name')->nullable();
            $table->longText('live_values')->nullable();
            $table->longText('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('live');
            $table->integer('is_active')->default(1);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
        foreach ([
            'stripe' => ['payment_config', ['api_key' => 'secret-stripe', 'published_key' => 'secret-stripe-half']],
            'paymera' => ['payment_config', ['terminal_id' => 'T-1', 'username' => 'u', 'token' => 'secret-paymera-token', 'secret_key' => 'secret-paymera']],
            'nexmo' => ['sms_config', ['api_key' => 'secret-nexmo', 'api_secret' => 'secret-nexmo-2', 'token' => 'secret-nexmo-3', 'from' => 'f', 'otp_template' => 'o']],
            'twilio' => ['sms_config', ['sid' => 'secret-twilio', 'messaging_service_sid' => 'secret-twilio-2', 'token' => 'secret-twilio-3', 'from' => 'f', 'otp_template' => 'o']],
        ] as $gateway => [$type, $keys]) {
            $set = json_encode(['gateway' => $gateway, 'mode' => 'live', 'status' => 0] + $keys);
            DB::table('addon_settings')->insert(['id' => (string) Str::uuid(), 'key_name' => $gateway, 'settings_type' => $type, 'live_values' => $set, 'test_values' => $set, 'is_active' => 0]);
        }
        cache()->flush();
    }
}
