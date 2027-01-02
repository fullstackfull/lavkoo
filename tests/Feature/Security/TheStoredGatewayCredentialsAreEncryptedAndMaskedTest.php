<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Payment_Methods\MtnCashPaymentController;
use App\Http\Controllers\Payment_Methods\PaymobController;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Models\Admin;
use App\Models\MtnCashTerminal;
use App\Models\Setting;
use App\Services\Payments\GatewayReadiness;
use App\Services\Payments\PaymobTransactionInquiry;
use App\Services\Settings\MaskedCredentials;
use App\Services\Settings\StoredCredentials;
use App\Traits\SmsGateway;
use App\Traits\UpdateClass;
use App\Utils\SMSModule;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response as ProviderResponse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as OutboundRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\CapturesLogRecords;
use Tests\Support\RemovesFilesItCreated;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\UsesAnApplicationKeyOfItsOwn;
use Tests\TestCase;

/**
 * **Legacy gateway and SMS credentials are masked in the admin form and encrypted at rest (G-16, `g:341`).**
 *
 * The whole sentence, on the production code: a gateway and an SMS provider are saved through the panel's own routes, and then three readers
 * are asked. The TABLE, which must hold no plain credential in either column. The PAGE, rendered through its own route, which must show the
 * mask and neither the credential nor the ciphertext of it. And the provider's own code, which must be handed the exact credential -- a value
 * that is safe at rest and useless at checkout would be a shop that cannot take a payment.
 *
 * Both settings ship OFF, and the second group is that: the text stored is byte for byte the text the platform has always stored, written out
 * here in full, so a change of one character of an installation that never turned either on is red.
 *
 * Then the cases the sentence has to survive: the operator's command there and back, a code whose name says nothing (MTN Cash), a credential
 * inside a nested list that the platform renews by itself (019), the software update, an add-on that reads the rows with code of its own, a
 * field nobody filled in, and a credential that no longer opens.
 *
 * No provider is ever called. The three that are driven to their request are answered by a fake, which is also how the credential they send is
 * read.
 */
class TheStoredGatewayCredentialsAreEncryptedAndMaskedTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use CapturesLogRecords;
    use RemovesFilesItCreated;
    use RestoresLanguageFiles;
    use UsesAnApplicationKeyOfItsOwn;

    /** What an encrypted value begins with. Written out and not read from the class: rows on a server are recognised by it, so it may not change. */
    private const MARKER = 'encrypted:v1:';

    /** @var array<string, mixed> what an operator types into the Paymob form */
    private const PAYMOB_FORM = [
        'gateway' => 'paymob_accept',
        'mode' => 'live',
        'status' => 0,
        'supported_country' => 'KSA',
        'public_key' => 'the-readable-public-half',
        'secret_key' => 'the-paymob-secret',
        'integration_id' => '4455',
        'hmac' => 'the-paymob-signing-secret',
        'gateway_title' => 'Card',
    ];

    /** @var array<string, mixed> what an operator types into the Twilio form */
    private const TWILIO_FORM = [
        'gateway' => 'twilio',
        'mode' => 'live',
        'status' => 0,
        'sid' => 'the-twilio-account',
        'messaging_service_sid' => 'the-twilio-service',
        'token' => 'the-twilio-secret',
        'from' => '+10000000000',
        'otp_template' => 'Your code is #OTP#',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        $this->buildTheCredentialRows();
        $this->buildTheMessagingAccountTheSmsPageReads();
        $this->buildAuditLogTable();
        $this->useAnApplicationKeyOfItsOwn();

        foreach (['cash_on_delivery', 'digital_payment', 'offline_payment', 'firebase_otp_verification'] as $setting) {
            DB::table('business_settings')->insert(['type' => $setting, 'value' => json_encode(['status' => 0, 'web_api_key' => ''])]);
        }

        // The layout and the licence check need the installed database. The permission gate and everything after it are the routes' own.
        config(['addon_admin_routes' => []]);
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([AdminMiddleware::class, ActivationCheckMiddleware::class]);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $this->removeTheFilesItCreated(folders: [base_path('Modules/Gateways/Addon'), base_path('Modules/Gateways')]);
        Schema::dropIfExists('mtn_cash_terminals');
        Schema::dropIfExists('zender_settings');
        Schema::dropIfExists('addon_settings');
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- both settings on: the table, the page and the provider's own code ------------------------------------------------------

    public function test_a_gateway_saved_through_its_form_is_ciphertext_at_rest_a_mask_on_the_page_and_itself_to_its_own_code(): void
    {
        $this->switchBothOn();
        $this->aRowOf('paymob_accept');

        $this->save(self::PAYMOB_FORM);

        foreach (StoredCredentials::COLUMNS as $column) {
            $this->assertHoldsNoPlainSecret(gateway: 'paymob_accept', column: $column, secrets: ['the-paymob-secret', 'the-paymob-signing-secret']);
            $stored = json_decode($this->raw('paymob_accept', $column), true);
            $this->assertStringStartsWith(self::MARKER, $stored['secret_key']);
            $this->assertStringStartsWith(self::MARKER, $stored['hmac']);
            $this->assertSame(
                ['gateway' => 'paymob_accept', 'mode' => 'live', 'status' => 0, 'supported_country' => 'KSA', 'public_key' => 'the-readable-public-half', 'integration_id' => '4455'],
                array_diff_key($stored, ['secret_key' => true, 'hmac' => true]),
                'everything that is no credential is stored as it was typed',
            );
        }

        $page = $this->open('admin.third-party.payment-method.index');
        $this->assertShowsTheMaskFor(page: $page, form: 'paymob_accept-form', fields: ['secret_key', 'hmac']);
        $this->assertShowsNothingStored(page: $page, secrets: ['the-paymob-secret', 'the-paymob-signing-secret']);
        $this->assertStringContainsString('value="4455"', $page, 'and what an operator reads is still readable');

        $this->assertThePaymobCodeReads(secret: 'the-paymob-secret', hmac: 'the-paymob-signing-secret');

        // The page is saved as it was shown, masks and all, with a new title: the credentials survive it, encrypted.
        $this->save(['secret_key' => MaskedCredentials::MASK, 'hmac' => MaskedCredentials::MASK, 'gateway_title' => 'Card, renamed'] + self::PAYMOB_FORM);
        $this->assertHoldsNoPlainSecret(gateway: 'paymob_accept', column: 'live_values', secrets: ['the-paymob-secret', MaskedCredentials::MASK]);
        $this->assertThePaymobCodeReads(secret: 'the-paymob-secret', hmac: 'the-paymob-signing-secret');
    }

    public function test_an_sms_provider_saved_through_its_form_is_ciphertext_at_rest_a_mask_on_the_page_and_itself_to_the_sender(): void
    {
        $this->switchBothOn();
        $this->aRowOf('twilio', type: 'sms_config');
        $this->aRowOf('global_sms', type: 'sms_config');
        $secrets = ['the-twilio-account', 'the-twilio-service', 'the-twilio-secret'];

        $this->save(self::TWILIO_FORM, route: 'admin.third-party.addon-sms-set');

        foreach (StoredCredentials::COLUMNS as $column) {
            $this->assertHoldsNoPlainSecret(gateway: 'twilio', column: $column, secrets: $secrets);
            $this->assertSame('+10000000000', json_decode($this->raw('twilio', $column), true)['from']);
        }

        $page = $this->open('admin.third-party.sms-module');
        $this->assertShowsTheMaskFor(page: $page, form: 'sms-twilio-form', fields: ['sid', 'messaging_service_sid', 'token']);
        $this->assertShowsNothingStored(page: $page, secrets: $secrets);
        $this->assertStringContainsString('value="Your code is #OTP#"', $page);

        $this->assertSame(['sid' => 'the-twilio-account', 'messaging_service_sid' => 'the-twilio-service', 'token' => 'the-twilio-secret'], array_intersect_key(
            SMSModule::get_settings('twilio'),
            ['sid' => true, 'messaging_service_sid' => true, 'token' => true],
        ), 'the sender of the platform is handed the exact credentials');

        // The other sender, through a provider it calls over HTTP, up to the request that leaves.
        $this->save([
            'gateway' => 'global_sms', 'mode' => 'live', 'status' => 1,
            'user_name' => 'the-readable-user', 'password' => 'the-global-secret', 'from' => 'Lavkoo', 'otp_template' => 'Code #OTP#',
        ], route: 'admin.third-party.addon-sms-set');
        $this->assertHoldsNoPlainSecret(gateway: 'global_sms', column: 'live_values', secrets: ['the-global-secret']);

        Http::fake(['api.smsglobal.com/*' => Http::response('OK')]);
        $this->assertSame('success', $this->theOtherSender()::global_sms('+96550000000', '1234'));
        Http::assertSent(static fn (OutboundRequest $sent): bool => str_contains($sent->url(), 'password=the-global-secret&'));
    }

    /** Turning one provider on turns the others off, which rewrites their rows without a form of theirs: their credentials stay, encrypted. */
    public function test_switching_a_provider_off_from_another_ones_form_keeps_its_credentials(): void
    {
        $this->switchBothOn();
        $this->aRowOf('twilio', type: 'sms_config');
        $this->aRowOf('nexmo', type: 'sms_config', values: ['gateway' => 'nexmo', 'mode' => 'live', 'status' => '1', 'api_key' => 'the-nexmo-key', 'api_secret' => 'the-nexmo-secret']);

        $this->save(['status' => 1] + self::TWILIO_FORM, route: 'admin.third-party.addon-sms-set');

        $this->assertHoldsNoPlainSecret(gateway: 'nexmo', column: 'live_values', secrets: ['the-nexmo-key', 'the-nexmo-secret']);
        $this->assertSame(
            ['gateway' => 'nexmo', 'mode' => 'live', 'status' => 0, 'api_key' => 'the-nexmo-key', 'api_secret' => 'the-nexmo-secret'],
            SMSModule::get_settings('nexmo'),
            'it is switched off and holds what it held',
        );
    }

    // ---- both settings off: what is stored and shown is what has always been ----------------------------------------------------

    public function test_with_both_settings_off_the_stored_text_is_byte_for_byte_what_it_has_always_been(): void
    {
        $this->assertFalse((bool) config('gcc.staff.credentials.masked'), 'masking ships off');
        $this->assertFalse((bool) config(StoredCredentials::SWITCH), 'and so does the encryption');
        $this->assertMatchesRegularExpression('/^GCC_ADMIN_CREDENTIALS_ENCRYPTED=false$/m', (string) file_get_contents(base_path('.env.example')));
        $this->aRowOf('paymob_accept');
        $this->aRowOf('twilio', type: 'sms_config');

        $this->save(self::PAYMOB_FORM);
        $this->save(self::TWILIO_FORM, route: 'admin.third-party.addon-sms-set');

        foreach (StoredCredentials::COLUMNS as $column) {
            $this->assertSame(
                '{"gateway":"paymob_accept","mode":"live","status":0,"supported_country":"KSA","public_key":"the-readable-public-half",'
                . '"secret_key":"the-paymob-secret","integration_id":"4455","hmac":"the-paymob-signing-secret"}',
                $this->raw('paymob_accept', $column),
            );
            $this->assertSame(
                '{"gateway":"twilio","mode":"live","status":0,"sid":"the-twilio-account","messaging_service_sid":"the-twilio-service",'
                . '"token":"the-twilio-secret","from":"+10000000000","otp_template":"Your code is #OTP#"}',
                $this->raw('twilio', $column),
            );
        }

        $this->assertStringContainsString('value="the-paymob-secret"', $this->open('admin.third-party.payment-method.index'));
        $this->assertStringContainsString('value="the-twilio-secret"', $this->open('admin.third-party.sms-module'));
        $this->assertThePaymobCodeReads(secret: 'the-paymob-secret', hmac: 'the-paymob-signing-secret');

        // A caller that encodes its set itself, as the software update does, has that very text stored: its own spacing and its own spelling.
        $itsOwnText = '{"gateway": "twilio", "token": "the-twilio-secret", "otp_template": "رمزك #OTP#"}';
        Setting::query()->where('key_name', 'twilio')->update(['live_values' => $itsOwnText]);
        $this->assertSame($itsOwnText, $this->raw('twilio'));
    }

    /** Turning the setting off strands nothing: a row saved while it was on is still read, and is plain again once its form is saved. */
    public function test_turning_the_encryption_off_again_strands_nothing(): void
    {
        $this->switchBothOn();
        $this->aRowOf('paymob_accept');
        $this->save(self::PAYMOB_FORM);

        config([StoredCredentials::SWITCH => false]);

        $this->assertThePaymobCodeReads(secret: 'the-paymob-secret', hmac: 'the-paymob-signing-secret');
        $this->save(['secret_key' => MaskedCredentials::MASK, 'hmac' => MaskedCredentials::MASK] + self::PAYMOB_FORM);
        $this->assertSame('the-paymob-secret', json_decode($this->raw('paymob_accept'), true)['secret_key']);
    }

    // ---- the operator's command -------------------------------------------------------------------------------------------------

    public function test_the_command_converts_the_stored_rows_and_puts_them_back_exactly(): void
    {
        $this->aRowOf('paymob_accept', values: array_diff_key(self::PAYMOB_FORM, ['gateway_title' => true]));
        $this->aRowOf('twilio', type: 'sms_config', values: self::TWILIO_FORM);
        // The shape the software update has always written for the gateways it adds empty: JSON inside JSON. There is nothing in it to encrypt.
        Setting::create(['id' => (string) Str::uuid(), 'key_name' => 'phonepe', 'settings_type' => 'payment_config', 'live_values' => '{"gateway":"phonepe","salt_Key":""}', 'test_values' => null, 'mode' => 'test', 'is_active' => 0]);
        $asItWas = $this->everyRow();

        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'encrypt'])
            ->expectsOutputToContain('Dry run: nothing was written. 4 stored set(s) would be rewritten')
            ->assertSuccessful();
        $this->assertSame($asItWas, $this->everyRow(), 'without --apply it only reports');

        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'encrypt', '--apply' => true])
            ->doesntExpectOutputToContain('the-paymob-secret')
            ->doesntExpectOutputToContain(self::MARKER)
            ->assertSuccessful();

        foreach (StoredCredentials::COLUMNS as $column) {
            $this->assertHoldsNoPlainSecret(gateway: 'paymob_accept', column: $column, secrets: ['the-paymob-secret', 'the-paymob-signing-secret']);
            $this->assertHoldsNoPlainSecret(gateway: 'twilio', column: $column, secrets: ['the-twilio-account', 'the-twilio-service', 'the-twilio-secret']);
        }
        $this->assertThePaymobCodeReads(secret: 'the-paymob-secret', hmac: 'the-paymob-signing-secret');
        $this->assertSame('the-twilio-secret', SMSModule::get_settings('twilio')['token']);

        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'encrypt', '--apply' => true])
            ->expectsOutputToContain('There is no credential to encrypt.')
            ->assertSuccessful();

        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'decrypt', '--apply' => true])->assertSuccessful();
        $this->assertSame($asItWas, $this->everyRow(), 'and back, to the byte');
        $this->assertSame(
            ['settings.gateway_credentials_encrypted', 'settings.gateway_credentials_decrypted'],
            DB::table('audit_logs')->where('action', 'like', 'settings.gateway_credentials_%')->orderBy('id')->pluck('action')->all(),
            'each conversion leaves a line, and a report leaves none',
        );
    }

    public function test_the_command_answers_a_direction_it_does_not_know(): void
    {
        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'both'])->assertFailed();
    }

    /** The row MyFatoorah keeps is encrypted by its own writer: neither the command nor a save of the model touches it. */
    public function test_the_myfatoorah_row_is_left_to_its_own_writer(): void
    {
        $this->switchBothOn();
        $this->aRowOf('fatoorah', values: ['gateway' => 'fatoorah', 'api_key' => 'what-its-own-writer-stored']);
        $asItWas = $this->everyRow();

        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'encrypt', '--apply' => true])->assertSuccessful();
        Setting::query()->where('key_name', 'fatoorah')->firstOrFail()->update(['live_values' => ['gateway' => 'fatoorah', 'api_key' => 'what-its-own-writer-stored']]);

        $this->assertSame($asItWas, $this->everyRow());
    }

    /** And the shared form does not write it: it is configured on its own page, whose reader could not use what this form stores. */
    public function test_the_shared_form_refuses_myfatoorah(): void
    {
        $this->aRowOf('fatoorah', values: ['gateway' => 'fatoorah', 'api_key' => 'what-its-own-writer-stored']);
        $asItWas = $this->everyRow();

        $this->put(route('admin.third-party.payment-method.addon-payment-set'), [
            'gateway' => 'fatoorah', 'mode' => 'live', 'status' => 1, 'api_key' => 'typed-into-the-shared-form', 'gateway_title' => 'MyFatoorah',
        ])->assertSessionHasErrors('gateway');

        $this->assertSame($asItWas, $this->everyRow());
    }

    // ---- the cases the sentence has to survive ----------------------------------------------------------------------------------

    /** MTN Cash activates its terminal with a code of eight characters whose name holds none of the usual words -- and the mask is eight long. */
    public function test_the_activation_code_of_mtn_cash_is_masked_encrypted_and_sent_to_mtn_as_it_is(): void
    {
        $this->switchBothOn();
        $this->aRowOf('mtn_cash');
        $this->aTerminalOf('terminal-7');
        $form = [
            'gateway' => 'mtn_cash', 'mode' => 'live', 'status' => 0, 'serial' => 'serial-1', 'api_url' => 'https://mtn.example.test/pos',
            'terminal_id' => 'terminal-7', 'activation_code' => 'A1B2C3D4', 'gateway_title' => 'MTN Cash',
        ];

        $this->save($form);
        $this->assertHoldsNoPlainSecret(gateway: 'mtn_cash', column: 'live_values', secrets: ['A1B2C3D4']);
        $this->assertHoldsNoPlainSecret(gateway: 'mtn_cash', column: 'test_values', secrets: ['A1B2C3D4']);

        $page = $this->open('admin.third-party.payment-method.index');
        $this->assertShowsTheMaskFor(page: $page, form: 'mtn_cash-form', fields: ['activation_code']);
        $this->assertShowsNothingStored(page: $page, secrets: ['A1B2C3D4']);

        $this->save(['activation_code' => MaskedCredentials::MASK] + $form);

        Http::fake(['mtn.example.test/*' => Http::response(['Errno' => 0, 'Settings' => ['Currency' => 760]])]);
        app()->call([app(MtnCashPaymentController::class), 'activate']);
        Http::assertSent(static fn (OutboundRequest $sent): bool => $sent['Secret'] === 'A1B2C3D4');
    }

    /** The 019 provider keeps its access key inside a list, and the platform renews that key by itself, with no form and no operator. */
    public function test_the_nested_key_of_019_is_masked_encrypted_and_renewed_encrypted(): void
    {
        $this->switchBothOn();
        $this->aRowOf('019_sms', type: 'sms_config', values: [
            'gateway' => '019_sms', 'mode' => 'live', 'status' => '1', 'username' => 'the-readable-user', 'password' => 'the-019-password',
            'username_for_token' => 'the-019-token-user', 'sender' => 'Lavkoo', 'otp_template' => 'Code #OTP#',
            'api' => ['key' => 'the-019-old-key', 'expiration_date' => '2026-01-01 00:00:00'],
        ]);
        $this->app->bind(HttpClient::class, static fn (): HttpClient => new HttpClient(['handler' => new MockHandler([
            new ProviderResponse(body: '<xml><status>0</status><message>the-019-new-key</message><expiration_date>2030-01-01 00:00:00</expiration_date></xml>'),
        ])]));

        $this->assertTrue($this->theOtherSender()::generate_019_api(), 'the provider handed out a new key');

        foreach (StoredCredentials::COLUMNS as $column) {
            $this->assertHoldsNoPlainSecret(gateway: '019_sms', column: $column, secrets: ['the-019-new-key', 'the-019-old-key', 'the-019-password', 'the-019-token-user']);
            $stored = json_decode($this->raw('019_sms', $column), true)['api'];
            $this->assertStringStartsWith(self::MARKER, $stored['key']);
            $this->assertSame('2030-01-01 00:00:00', $stored['expiration_date'], 'when it expires is no credential');
        }
        $this->assertSame('the-019-new-key', $this->theOtherSender()::get_settings('019_sms')['api']['key'], 'and the sender reads the exact key');

        // The page lists six providers and this is not one of them, so the form is handed the row the page would hand it.
        $form = view('admin-views.third-party.sms-index', [
            'smsGateways' => [Setting::query()->where('key_name', '019_sms')->firstOrFail()],
            'paymentGatewayPublishedStatus' => 0, 'paymentUrl' => '', 'companyPhone' => '', 'firebaseOtpVerification' => ['status' => 0, 'web_api_key' => ''],
        ])->render();
        $this->assertShowsTheMaskFor(page: $form, form: 'sms-019_sms-form', fields: ['api[key]', 'password', 'username_for_token']);
        $this->assertShowsNothingStored(page: $form, secrets: ['the-019-new-key', 'the-019-password', 'the-019-token-user']);
        $this->assertStringContainsString('value="2030-01-01 00:00:00"', $form);
    }

    /** The software update fills gateway and SMS rows itself, from the old settings table and by adding a field to a row that is there. */
    public function test_what_the_software_update_writes_is_encrypted_too(): void
    {
        $this->switchBothOn();
        $this->aRowOf('stripe');
        $this->aRowOf('releans', type: 'sms_config');
        $this->aRowOf('paymob_accept', values: ['gateway' => 'paymob_accept', 'hmac' => 'the-paymob-signing-secret', 'secret_key' => 'the-paymob-secret']);
        $this->aRowOf('2factor', type: 'sms_config', values: ['gateway' => '2factor', 'status' => 1, 'api_key' => 'the-2factor-key']);
        DB::table('business_settings')->insert([
            ['type' => 'stripe', 'value' => json_encode(['status' => 1, 'api_key' => 'the-stripe-key', 'published_key' => 'the-stripe-published-key'])],
            ['type' => 'releans_sms', 'value' => json_encode(['status' => 1, 'api_key' => 'the-releans-key', 'from' => 'Lavkoo', 'otp_template' => 'Code #OTP#'])],
        ]);

        $update = new class {
            use UpdateClass {
                paymentGatewayDataUpdate as public;
                sms_gateway_data_update as public;
            }
        };
        $update->paymentGatewayDataUpdate();
        $update->sms_gateway_data_update();
        $update->getInsertDataOfVersion('15.1');

        foreach (StoredCredentials::COLUMNS as $column) {
            $this->assertHoldsNoPlainSecret(gateway: 'stripe', column: $column, secrets: ['the-stripe-key', 'the-stripe-published-key']);
            $this->assertHoldsNoPlainSecret(gateway: 'releans', column: $column, secrets: ['the-releans-key']);
            $this->assertHoldsNoPlainSecret(gateway: 'paymob_accept', column: $column, secrets: ['the-paymob-secret', 'the-paymob-signing-secret']);
            $this->assertHoldsNoPlainSecret(gateway: '2factor', column: $column, secrets: ['the-2factor-key']);
        }
        $this->assertSame('the-stripe-key', json_decode($this->rowOfTheGatewayCode('stripe')->live_values, true)['api_key']);
        $this->assertSame('the-releans-key', SMSModule::get_settings('releans')['api_key']);
        $this->assertSame('the-paymob-secret', json_decode($this->rowOfTheGatewayCode('paymob_accept')->live_values, true)['secret_key']);
        $this->assertSame(['the-2factor-key', 'OTP1'], [SMSModule::get_settings('2factor')['api_key'], SMSModule::get_settings('2factor')['otp_template']]);
    }

    /** The SMS request itself completes a row that is missing a field, before the form is validated. */
    public function test_the_row_the_sms_request_completes_is_encrypted_too(): void
    {
        $this->switchBothOn();
        $this->aRowOf('2factor', type: 'sms_config', values: ['gateway' => '2factor', 'status' => 1, 'api_key' => 'the-2factor-key']);

        $aFormWithoutTheTemplate = ['gateway' => '2factor', 'mode' => 'live', 'status' => 1, 'api_key' => MaskedCredentials::MASK];

        $this->put(route('admin.third-party.addon-sms-set'), $aFormWithoutTheTemplate);

        $this->assertHoldsNoPlainSecret(gateway: '2factor', column: 'live_values', secrets: ['the-2factor-key']);
        $this->assertSame(['the-2factor-key', 'Your OTP is: #OTP#'], [SMSModule::get_settings('2factor')['api_key'], SMSModule::get_settings('2factor')['otp_template']]);

        $ciphertext = json_decode($this->raw('2factor'), true)['api_key'];
        $this->useAnApplicationKeyOfItsOwn();
        $this->app->forgetScopedInstances();
        $this->put(route('admin.third-party.addon-sms-set'), $aFormWithoutTheTemplate);
        $this->assertSame($ciphertext, json_decode($this->raw('2factor'), true)['api_key'], 'a credential that does not open stays as it stands');
    }

    /** The paid Gateways add-on reads the two columns with code of its own. While it is published nothing is encrypted, and the way back stays open. */
    public function test_while_the_gateways_add_on_is_published_nothing_is_encrypted_and_the_command_refuses(): void
    {
        $this->switchBothOn();
        $this->aRowOf('paymob_accept');
        $this->aRowOf('stripe');
        $this->save(['gateway' => 'stripe', 'mode' => 'live', 'status' => 0, 'api_key' => 'the-stripe-key', 'published_key' => 'the-stripe-published-key', 'gateway_title' => 'Stripe']);
        $this->publishTheGatewaysAddOn();
        $log = $this->captureLog();

        $this->save(self::PAYMOB_FORM);

        $this->assertSame('the-paymob-secret', json_decode($this->raw('paymob_accept'), true)['secret_key'], 'the add-on reads this column itself');
        $this->assertTheLogSaysWhyTheSaveStayedPlain(log: $log, gateway: 'paymob_accept', reason: 'the Gateways add-on is published');

        $asItWas = $this->everyRow();
        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'encrypt', '--apply' => true])
            ->expectsOutputToContain('Refusing to encrypt')
            ->assertFailed();
        $this->assertSame($asItWas, $this->everyRow());

        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'decrypt', '--apply' => true])->assertSuccessful();
        $this->assertSame('the-stripe-key', json_decode($this->raw('stripe'), true)['api_key'], 'an operator can still put the credentials back for the add-on');
    }

    /** The example application key is published with the source, so what it encrypts is readable by anybody and lost when it is replaced (DR-2). */
    public function test_nothing_is_encrypted_with_the_published_example_key(): void
    {
        preg_match('/^APP_KEY=(\S+)$/m', (string) file_get_contents(base_path('.env.example')), $published);
        $this->useTheApplicationKey(key: $published[1]);
        $this->switchBothOn();
        $this->aRowOf('paymob_accept');
        $log = $this->captureLog();

        $this->save(self::PAYMOB_FORM);

        $this->assertSame('the-paymob-secret', json_decode($this->raw('paymob_accept'), true)['secret_key']);
        $this->assertTheLogSaysWhyTheSaveStayedPlain(log: $log, gateway: 'paymob_accept', reason: 'APP_KEY is the example key');
        $asItWas = $this->everyRow();
        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'encrypt', '--apply' => true])
            ->expectsOutputToContain('Refusing to encrypt')
            ->assertFailed();
        $this->assertSame($asItWas, $this->everyRow());
    }

    /** A credential nobody filled in is not encrypted: "empty" is what the readiness check, the page and the gateway all read from it. */
    public function test_a_field_nobody_filled_in_stays_empty_everywhere(): void
    {
        $this->switchBothOn();
        $this->aRowOf('paymob_accept', values: ['secret_key' => '', 'hmac' => null, 'status' => 0] + array_diff_key(self::PAYMOB_FORM, ['gateway_title' => true]));

        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'encrypt', '--apply' => true])->assertSuccessful();

        $stored = json_decode($this->raw('paymob_accept'), true);
        $this->assertSame('', $stored['secret_key']);
        $this->assertNull($stored['hmac']);
        $this->assertSame('live_values has no secret_key, hmac', app(GatewayReadiness::class)->all('paymob_accept')[0]['verdict']);
        $this->assertStringContainsString('value=""', $this->inputOf(page: $this->open('admin.third-party.payment-method.index'), form: 'paymob_accept-form', field: 'secret_key'));

        $this->put(route('admin.third-party.payment-method.addon-payment-set'), ['secret_key' => ''] + self::PAYMOB_FORM)->assertSessionHasErrors('secret_key');
        $this->assertSame('', json_decode($this->raw('paymob_accept'), true)['secret_key'], 'and the form still asks for it');
    }

    /**
     * The application key was replaced, so nothing opens. The gateway is one that is not configured: no exception where a customer pays, one
     * line in the log for each field, naming the gateway and the field and never the value -- and nothing stored is thrown away, so putting
     * the key back puts the gateway back.
     */
    public function test_a_credential_that_no_longer_opens_is_an_empty_one_with_a_warning_and_is_never_thrown_away(): void
    {
        $this->switchBothOn();
        $theKeyItWasEncryptedWith = config('app.key');
        $this->aRowOf('paymob_accept');
        $this->aRowOf('twilio', type: 'sms_config');
        $this->aRowOf('nexmo', type: 'sms_config', values: ['gateway' => 'nexmo', 'mode' => 'live', 'status' => 0, 'api_key' => '', 'api_secret' => '']);
        $this->save(self::PAYMOB_FORM);
        $this->save(self::TWILIO_FORM, route: 'admin.third-party.addon-sms-set');
        $ciphertext = json_decode($this->raw('paymob_accept'), true)['secret_key'];

        $this->useAnApplicationKeyOfItsOwn();
        $this->app->forgetScopedInstances();
        $log = $this->captureLog();

        $this->assertThePaymobCodeReads(secret: '', hmac: '');
        $this->assertFalse(app(PaymobTransactionInquiry::class)->canAsk(account: null), 'there is no key to ask Paymob with');
        $this->assertSame('live_values has no secret_key, hmac', app(GatewayReadiness::class)->all('paymob_accept')[0]['verdict']);

        $warnings = array_values(array_filter($log->getRecords(), static fn ($record): bool => $record->message === 'gateway_credentials.unreadable'));
        $this->assertSame(
            [['gateway' => 'paymob_accept', 'field' => 'secret_key'], ['gateway' => 'paymob_accept', 'field' => 'hmac']],
            array_map(static fn ($record): array => $record->context, $warnings),
            'one warning for each field, however often it is read',
        );
        $this->assertStringNotContainsString($ciphertext, json_encode(array_map(static fn ($record): array => $record->toArray(), $log->getRecords())));

        $page = $this->open('admin.third-party.payment-method.index');
        $this->assertStringContainsString('value=""', $this->inputOf(page: $page, form: 'paymob_accept-form', field: 'secret_key'));

        // Another provider is turned on, which rewrites this one's row, and the command runs: both leave what does not open where it stands.
        $this->save(['gateway' => 'nexmo', 'mode' => 'live', 'status' => 1, 'api_key' => 'k', 'api_secret' => 's', 'token' => 't', 'from' => 'f', 'otp_template' => 'o'], route: 'admin.third-party.addon-sms-set');
        // Twilio's account is typed in again under the new key, so its row holds a credential that opens beside two that do not.
        $twilio = ['sid' => app(StoredCredentials::class)->encrypted(set: ['sid' => 'a-new-twilio-account'])['sid']] + json_decode($this->raw('twilio'), true);
        DB::table('addon_settings')->where('key_name', 'twilio')->update(['live_values' => json_encode($twilio)]);
        $this->artisan('gcc:gateway-credentials:convert', ['direction' => 'decrypt', '--apply' => true])->assertFailed();
        $this->assertSame(['sid' => 'a-new-twilio-account'] + $twilio, json_decode($this->raw('twilio'), true), 'only what opens is put back in plain text');

        $this->useTheApplicationKey(key: $theKeyItWasEncryptedWith);
        $this->app->forgetScopedInstances();
        $this->assertThePaymobCodeReads(secret: 'the-paymob-secret', hmac: 'the-paymob-signing-secret');
        $this->assertSame('the-twilio-secret', SMSModule::get_settings('twilio')['token']);
    }

    /** What is encrypted is the credential of ONE field: the same ciphertext under a name the form shows is not that credential any more. */
    public function test_a_ciphertext_opens_only_under_the_name_it_was_encrypted_for(): void
    {
        $credentials = app(StoredCredentials::class);
        $stored = $credentials->encrypted(set: ['gateway' => 'stripe', 'api_key' => 'the-stripe-key', 'base_url' => 'https://example.test']);

        $this->assertSame('the-stripe-key', $credentials->decrypted(set: $stored)['api_key']);
        $this->assertSame('', $credentials->decrypted(set: ['base_url' => $stored['api_key']] + $stored)['base_url']);
    }

    /** Each value keeps its type, and what was encrypted once is not encrypted again. */
    public function test_a_value_comes_back_as_what_it_was_and_is_encrypted_once(): void
    {
        $credentials = app(StoredCredentials::class);
        $set = ['pin' => 1234, 'api_key' => '1234', 'hash' => 'مفتاح', 'secret' => ['nested' => 'x', 'deeper' => ['still' => 'y']], 'token' => true, 'mode' => 'live', 'password' => ''];

        $once = $credentials->encrypted(set: $set);

        $this->assertSame($once, $credentials->encrypted(set: $once));
        $this->assertSame($set, $credentials->decrypted(set: $once));
        $this->assertStringStartsWith(self::MARKER, $once['secret']['deeper']['still'], 'everything inside a list with a credential\'s name is one');
        $this->assertSame([true, 'live', ''], [$once['token'], $once['mode'], $once['password']]);
    }

    /** A save of the model is a change when the form at rest changes, and none when the same credential is only encrypted anew. */
    public function test_a_model_saved_with_the_same_credentials_is_changed_only_when_they_were_plain(): void
    {
        $this->aRowOf('stripe', values: ['gateway' => 'stripe', 'api_key' => 'the-stripe-key']);
        $this->switchBothOn();

        $row = Setting::query()->where('key_name', 'stripe')->firstOrFail();
        $row->live_values = ['gateway' => 'stripe', 'api_key' => 'the-stripe-key'];
        $this->assertTrue($row->isDirty('live_values'), 'a credential about to be encrypted is a change, or it would stay in plain text');
        $row->save();
        $this->assertHoldsNoPlainSecret(gateway: 'stripe', column: 'live_values', secrets: ['the-stripe-key']);

        $row->refresh();
        $row->live_values = ['gateway' => 'stripe', 'api_key' => 'the-stripe-key'];
        $this->assertFalse($row->isDirty('live_values'));
        $row->live_values = ['gateway' => 'stripe', 'api_key' => 'another-key'];
        $this->assertTrue($row->isDirty('live_values'));
    }

    // ---- the trail ---------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: bool}> */
    public static function eitherWay(): array
    {
        return ['encryption off' => [false], 'encryption on' => [true]];
    }

    /** Who changed a gateway's credentials is recorded without them, whatever the gateway calls them and whatever they are at rest. */
    #[DataProvider('eitherWay')]
    public function test_the_audit_line_of_a_save_holds_neither_the_credential_nor_its_ciphertext(bool $encrypted): void
    {
        config([StoredCredentials::SWITCH => $encrypted]);
        $this->aRowOf('ccavenue');

        foreach (['first', 'second'] as $turn) {
            $this->save(['gateway' => 'ccavenue', 'mode' => 'live', 'status' => 0, 'merchant_id' => '77', 'working_key' => "the-{$turn}-working-key", 'access_code' => "the-{$turn}-access-code", 'gateway_title' => 'Card']);
        }

        $lines = DB::table('audit_logs')->where('action', 'settings.integration_updated')->get();
        $this->assertCount(2, $lines);
        $written = json_encode($lines, JSON_UNESCAPED_SLASHES);

        foreach (['the-first-working-key', 'the-second-working-key', 'the-first-access-code', 'the-second-access-code', self::MARKER] as $mustNotBeThere) {
            $this->assertStringNotContainsString($mustNotBeThere, $written);
        }
        $this->assertSame(
            ['gateway' => 'ccavenue', 'mode' => 'live', 'status' => 0, 'merchant_id' => '[redacted]', 'working_key' => '[redacted]', 'access_code' => '[redacted]'],
            json_decode(json_decode($lines[1]->after, true)['live_values'], true),
            'and the line still says which fields were written',
        );
    }

    // ---- the world ---------------------------------------------------------------------------------------------------------------

    /** The form never shows the key Paymera gave a shop, so an empty field is no wish to be rid of it, and one box says that wish. */
    public function test_the_key_paymera_gave_the_shop_is_kept_until_it_is_taken_away(): void
    {
        $this->aRowOf(gateway: 'paymera');
        $form = ['gateway' => 'paymera', 'mode' => 'live', 'status' => 0, 'gateway_title' => 'Paymera', 'terminal_id' => 'T-1', 'username' => 'shop', 'token' => 'a-token'];
        $kept = fn (): ?string => json_decode($this->raw(gateway: 'paymera'), true)['secret_key'] ?? null;

        $this->save(form: ['secret_key' => 'given-by-paymera'] + $form);
        $this->assertSame('given-by-paymera', $kept());
        $this->save(form: ['secret_key' => ''] + $form);
        $this->assertSame('given-by-paymera', $kept());
        $this->save(form: ['secret_key' => '', 'forget_secret_key' => '1'] + $form);
        $this->assertNull($kept());
    }

    public function test_the_api_key_of_paymob_is_kept_until_it_is_taken_away(): void
    {
        $this->aRowOf(gateway: 'paymob_accept');
        $form = ['gateway' => 'paymob_accept', 'mode' => 'live', 'status' => 0, 'gateway_title' => 'Paymob', 'supported_country' => 'KSA', 'public_key' => 'p', 'secret_key' => 's', 'integration_id' => '1', 'hmac' => 'h'];
        $kept = fn (): ?string => json_decode($this->raw(gateway: 'paymob_accept'), true)['api_key'] ?? null;

        $this->save(form: $form);
        $this->assertNull($kept(), 'a shop that writes none is saved as it was');
        $this->save(form: ['api_key' => 'made-up-key'] + $form);
        $this->save(form: ['api_key' => ''] + $form);
        $this->assertSame('made-up-key', $kept());
        $this->save(form: ['api_key' => '', 'forget_api_key' => '1'] + $form);
        $this->assertNull($kept());
    }

    private function buildTheCredentialRows(): void
    {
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
    }

    /** The SMS page asks whether the WhatsApp gateway is on. It is not: the table is there, and it is empty. */
    private function buildTheMessagingAccountTheSmsPageReads(): void
    {
        Schema::create('zender_settings', static function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
    }

    /** A row as an installation holds it, written past the model, in plain text. @param array<string, mixed> $values */
    private function aRowOf(string $gateway, string $type = 'payment_config', array $values = ['mode' => 'live']): void
    {
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(),
            'key_name' => $gateway,
            'settings_type' => $type,
            'mode' => 'live',
            'is_active' => 0,
            'live_values' => json_encode($values),
            'test_values' => json_encode($values),
            'additional_data' => null,
        ]);
    }

    private function aTerminalOf(string $terminal): void
    {
        Schema::create('mtn_cash_terminals', static function (Blueprint $table): void {
            $table->id();
            $table->string('terminal_id');
            $table->text('private_key')->nullable();
            $table->text('public_key')->nullable();
            $table->boolean('is_activated')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->text('terminal_settings')->nullable();
            $table->timestamps();
        });
        $pair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($pair, $private);
        MtnCashTerminal::create([
            'terminal_id' => $terminal,
            'private_key' => Crypt::encryptString($private),
            'public_key' => Crypt::encryptString(openssl_pkey_get_details($pair)['key']),
            'is_activated' => false,
        ]);
    }

    private function publishTheGatewaysAddOn(): void
    {
        $this->fileOnDisk(path: base_path('Modules/Gateways/Addon/info.php'), content: "<?php\n\nreturn ['is_published' => 1];\n");
        $this->assertSame(1, getCheckAddonPublishedStatus(moduleName: 'Gateways'));
    }

    private function switchBothOn(): void
    {
        config(['gcc.staff.credentials.masked' => true, StoredCredentials::SWITCH => true]);
    }

    /** @param array<string, mixed> $form */
    private function save(array $form, string $route = 'admin.third-party.payment-method.addon-payment-set'): TestResponse
    {
        return $this->put(route($route), $form)->assertSessionHasNoErrors()->assertRedirect();
    }

    private function open(string $route): string
    {
        return (string) $this->get(route($route))->assertOk()->getContent();
    }

    private function raw(string $gateway, string $column = 'live_values'): string
    {
        return (string) DB::table('addon_settings')->where('key_name', $gateway)->value($column);
    }

    /** @return list<array<string, mixed>> */
    private function everyRow(): array
    {
        return DB::table('addon_settings')->orderBy('id')->get(['id', 'key_name', 'live_values', 'test_values', 'mode', 'is_active'])->map(static fn (object $row): array => (array) $row)->all();
    }

    /** The row as a gateway's own controller asks for it. */
    private function rowOfTheGatewayCode(string $gateway): object
    {
        return app(PaymobController::class)->payment_config($gateway, 'payment_config');
    }

    private function theOtherSender(): string
    {
        return (new class {
            use SmsGateway;
        })::class;
    }

    /** What the gateway's controller holds after it was built, which is what it signs and sends with, and what the inquiry asks Paymob with. */
    private function assertThePaymobCodeReads(string $secret, string $hmac): void
    {
        $controller = app(PaymobController::class);
        $values = (new ReflectionProperty($controller, 'config_values'))->getValue($controller);
        $this->assertSame([$secret, $hmac], [$values['secret_key'], $values['hmac']]);

        if ($secret !== '') {
            Http::fake(['ksa.paymob.com/*' => Http::response(['id' => 1])]);
            app(PaymobTransactionInquiry::class)->transaction(account: null, reference: '1');
            Http::assertSent(static fn (OutboundRequest $sent): bool => $sent->hasHeader('Authorization', 'Token ' . $secret));
        }
    }

    /** @param list<string> $secrets */
    private function assertHoldsNoPlainSecret(string $gateway, string $column, array $secrets): void
    {
        $stored = $this->raw($gateway, $column);
        $this->assertStringContainsString(self::MARKER, $stored);
        $this->assertIsArray(json_decode($stored, true), 'the column is still JSON');

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $stored, "{$column} of {$gateway} holds a credential in plain text");
        }
    }

    /** @param list<string> $fields */
    private function assertShowsTheMaskFor(string $page, string $form, array $fields): void
    {
        foreach ($fields as $field) {
            $this->assertStringContainsString('value="' . MaskedCredentials::MASK . '"', $this->inputOf(page: $page, form: $form, field: $field), "{$field} is a credential");
        }
    }

    /** @param list<string> $secrets */
    private function assertShowsNothingStored(string $page, array $secrets): void
    {
        foreach ([...$secrets, self::MARKER] as $mustNotBeThere) {
            $this->assertStringNotContainsString($mustNotBeThere, $page);
        }
    }

    /** One input of one form of a rendered page, whole. */
    private function inputOf(string $page, string $form, string $field): string
    {
        $from = strpos($page, 'id="' . $form . '"');
        $this->assertNotFalse($from, "the page has no form {$form}");
        $markup = substr($page, $from, strpos($page, '</form>', $from) - $from);
        $this->assertSame(1, preg_match('/<input[^>]*\sname="' . preg_quote($field, '/') . '"[^>]*>/s', $markup, $input), "{$form} has no field {$field}");

        return $input[0];
    }

    private function assertTheLogSaysWhyTheSaveStayedPlain(TestHandler $log, string $gateway, string $reason): void
    {
        $warnings = array_values(array_filter($log->getRecords(), static fn ($record): bool => $record->message === 'gateway_credentials.stored_in_plain_text'));

        $this->assertNotSame([], $warnings, 'a save that could not be encrypted says so');
        $this->assertSame($gateway, $warnings[0]->context['gateway']);
        $this->assertStringContainsString($reason, $warnings[0]->context['reason']);
        $this->assertStringNotContainsString('the-paymob-secret', json_encode($warnings[0]->toArray()));
    }
}
