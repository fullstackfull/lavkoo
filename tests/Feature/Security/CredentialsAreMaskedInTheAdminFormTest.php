<?php

namespace Tests\Feature\Security;

use App\Services\Settings\MaskedCredentials;
use App\Services\SocialLoginService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A stored gateway or SMS credential is shown back to the panel as a mask rather than as itself, and a form that was shown a mask gives the
 * credential back unchanged (G-16).
 *
 * The two screens render every value of `addon_settings.live_values` into an input, so a live installation had every API key, secret and
 * auth token of every configured gateway in the HTML of one panel page -- readable in the page source, in a screenshot, and by any employee
 * whose role reaches the third-party module.
 *
 * `gcc.staff.credentials.masked` ships OFF and the first group below is that: every value is shown exactly as it is shown today and the
 * save path hands the submitted set back key for key, which is the SHAPE of the answer and not only its contents -- a save that dropped or
 * added a key would be a different save even if every value it kept were right.
 *
 * The wiring of the two screens and the two save paths is asserted by scanning them, in the last group: the credential field of each form goes
 * through this service and each save path restores through it, and a file that stops doing either fails here. The two screens rendered whole,
 * through their own routes, are {@see TheStoredGatewayCredentialsAreEncryptedAndMaskedTest}, beside what is stored behind them.
 */
class CredentialsAreMaskedInTheAdminFormTest extends TestCase
{
    /**
     * What a stored credential stands for here.
     *
     * Deliberately not shaped like a real key: a gateway-shaped literal in a test file is a thing `scripts/ci/leak-guard.php` refuses, and
     * it is right to -- a reader cannot tell an invented example from a secret somebody pasted, and nor can the guard.
     */
    private const SECRET = 'the-stored-credential';

    /** The gateway form's own field, and the save path that writes what it posts. */
    private const WIRED = [
        'resources/views/admin-views/third-party/payment-method/_payment-gateways-offcanvas.blade.php',
        'resources/views/admin-views/third-party/sms/_provider.blade.php',
        'resources/views/admin-views/third-party/mail/_account.blade.php',
        'resources/views/admin-views/third-party/map-api/index.blade.php',
        'resources/views/admin-views/third-party/social-login/_house.blade.php',
        'resources/views/admin-views/third-party/firebase-configuration/index.blade.php',
        'resources/views/admin-views/third-party/meta-app/index.blade.php',
        'app/Http/Controllers/Admin/ThirdParty/PaymentMethodController.php',
        'app/Http/Controllers/Admin/ThirdParty/SMSModuleController.php',
        'app/Http/Controllers/Admin/ThirdParty/MailController.php',
        'app/Http/Controllers/Admin/ThirdParty/GoogleMapAPIController.php',
        'app/Services/SocialLoginService.php',
        'Modules/AI/resources/views/admin-views/ai-setting/index.blade.php',
        'Modules/AI/app/Http/Controllers/Admin/AISettingController.php',
        'app/Http/Controllers/Admin/ThirdParty/MetaAppIntegrationController.php',
        'app/Http/Controllers/Admin/Notification/PushNotificationSettingsController.php',
    ];

    private MaskedCredentials $credentials;

    protected function setUp(): void
    {
        parent::setUp();

        $this->credentials = app(MaskedCredentials::class);
    }

    /** @return array<string, array{0: string}> the key names the six markets' gateways and SMS services actually store secrets under */
    public static function credentialNames(): array
    {
        $names = [
            'api_key', 'secret_key', 'app_key', 'auth_token', 'account_sid', 'password', 'hash_key', 'private_key', 'client_secret',
            'callback_token', 'signature_key', 'salt_key', 'merchant_pin', 'credential_id',
            // The signing secret of Paymob and PayTabs, and the one credential name on no other fragment's path: `hash` is a fragment and
            // `hmac` does not contain it, so this screen rendered it in full while the key and the secret beside it were masked.
            // `App\Services\Payments\GatewayAccountSecrets::NAMES` is the platform's own word that it is a credential -- that class
            // encrypts it at rest -- and `App\Services\AuditTrail` keeps it out of the trail for the same reason.
            'hmac',
            // MTN Cash's terminal code, the access code of HyperPay, Amazon and CCAvenue, Amazon's pass phrase in both spellings, and
            // WorldPay's signing secret, whose whole name is three letters.
            'activation_code', 'access_code', 'pass_phrase', 'passphrase', 'mac',
            // And as a form posts them from inside a list: by the name of the value, or by the name of the list.
            'api[key]', 'secret[anything]',
        ];

        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    /** @return array<string, array{0: string}> what an operator has to be able to read */
    public static function configurationNames(): array
    {
        $names = [
            'gateway', 'mode', 'status', 'supported_country', 'gateway_title', 'public_key', 'publishable_key', 'sender_id', 'from', 'base_url', 'key_name',
            // Names that hold the letters of a credential's and are none: `mac` is one only when it is the whole name, and what a list called
            // `api` says beside its key is read like anything else.
            'pharmacy_id', 'machine_name', 'country_code', 'api[expiration_date]',
        ];

        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    // ---- the switch is off: the screens and the saves are what they are today --------------------------------------------

    public function test_the_switch_ships_off(): void
    {
        $this->assertFalse($this->credentials->isEnabled(), 'masking ships off');
    }

    #[DataProvider('credentialNames')]
    public function test_with_the_switch_off_a_credential_is_shown_as_itself(string $key): void
    {
        $this->assertSame(self::SECRET, $this->credentials->shown(key: $key, value: self::SECRET), "{$key} must be the field it is today");
    }

    /**
     * Off, a save is the save it is today in SHAPE as well as in contents: the same keys, in the same order, with the same values -- so a
     * screen that posts a mask (which off it cannot) is not quietly repaired either.
     */
    public function test_with_the_switch_off_the_submitted_set_is_handed_straight_back(): void
    {
        $submitted = ['gateway' => 'stripe', 'api_key' => MaskedCredentials::MASK, 'secret_key' => 'typed-by-hand', 'status' => 1];

        $restored = $this->credentials->restore(submitted: $submitted, stored: ['api_key' => self::SECRET]);

        $this->assertSame($submitted, $restored, 'off, nothing is restored and no key moves');
        $this->assertSame(array_keys($submitted), array_keys($restored), 'nor is a key added or dropped');
    }

    // ---- the switch is on ------------------------------------------------------------------------------------------------

    #[DataProvider('credentialNames')]
    public function test_with_the_switch_on_a_stored_credential_is_shown_as_a_mask(string $key): void
    {
        $this->switchItOn();

        $this->assertSame(MaskedCredentials::MASK, $this->credentials->shown(key: $key, value: self::SECRET), "{$key} is a credential");
    }

    #[DataProvider('configurationNames')]
    public function test_with_the_switch_on_configuration_is_still_shown(string $key): void
    {
        $this->switchItOn();

        $this->assertSame('readable', $this->credentials->shown(key: $key, value: 'readable'), "{$key} is configuration an operator reads");
    }

    /** A credential that is not set yet shows nothing, so an empty field still means "no credential". */
    public function test_with_the_switch_on_an_unset_credential_shows_nothing(): void
    {
        $this->switchItOn();

        $this->assertSame('', $this->credentials->shown(key: 'api_key', value: ''));
        $this->assertNull($this->credentials->shown(key: 'api_key', value: null));
    }

    /** A value that is not a string -- the supported-country list, a status -- is handed back as it came and never masked. */
    public function test_with_the_switch_on_a_value_that_is_not_text_is_untouched(): void
    {
        $this->switchItOn();

        $this->assertSame(['SA', 'AE'], $this->credentials->shown(key: 'supported_country', value: ['SA', 'AE']));
        $this->assertSame(1, $this->credentials->shown(key: 'status', value: 1));
    }

    /**
     * The half that makes the mask safe. Both screens write the whole submitted set into `live_values`, so a form saved without the
     * credential being retyped posts the mask -- and the stored secret has to come back, or pressing Save on a gateway's title would
     * silently destroy its key.
     */
    public function test_with_the_switch_on_a_masked_field_is_restored_from_the_stored_row(): void
    {
        $this->switchItOn();

        $restored = $this->credentials->restore(
            submitted: ['gateway' => 'stripe', 'api_key' => MaskedCredentials::MASK, 'gateway_title' => 'Stripe renamed'],
            stored: ['gateway' => 'stripe', 'api_key' => self::SECRET, 'gateway_title' => 'Stripe'],
        );

        $this->assertSame(self::SECRET, $restored['api_key'], 'the stored credential survives a save of another field');
        $this->assertSame('Stripe renamed', $restored['gateway_title'], 'and the edited field is still the edit');
        $this->assertSame(['gateway', 'api_key', 'gateway_title'], array_keys($restored), 'the set keeps its shape');
    }

    /** A credential the operator really did retype is saved, which is the whole point of the field still being editable. */
    public function test_with_the_switch_on_a_retyped_credential_is_saved(): void
    {
        $this->switchItOn();

        $restored = $this->credentials->restore(
            submitted: ['api_key' => 'the-retyped-credential'],
            stored: ['api_key' => self::SECRET],
        );

        $this->assertSame('the-retyped-credential', $restored['api_key']);
    }

    /** The mask is not a secret and must never become one: a row that holds no credential restores to empty, not to asterisks. */
    public function test_a_mask_posted_for_a_credential_nothing_is_stored_for_never_becomes_the_credential(): void
    {
        $this->switchItOn();

        foreach ([null, ['api_key' => null], []] as $stored) {
            $restored = $this->credentials->restore(submitted: ['api_key' => MaskedCredentials::MASK], stored: $stored);

            $this->assertSame('', $restored['api_key'], 'the mask is never stored as a credential');
        }
    }

    /**
     * A stored set that holds a list -- 019 keeps its access key and the day it expires together -- is masked, posted and restored value by
     * value: the list is one field for each value, and what comes back under those names is the list again.
     */
    public function test_a_credential_inside_a_list_is_masked_posted_and_restored_like_any_other(): void
    {
        $this->switchItOn();
        $stored = ['gateway' => '019_sms', 'sender' => 'Lavkoo', 'api' => ['key' => self::SECRET, 'expiration_date' => '2030-01-01']];

        $fields = $this->credentials->fields(set: $stored);
        $this->assertSame(['gateway' => '019_sms', 'sender' => 'Lavkoo', 'api[key]' => self::SECRET, 'api[expiration_date]' => '2030-01-01'], $fields);

        $shown = array_map(fn (string $field): mixed => $this->credentials->shown(key: $field, value: $fields[$field]), array_combine(array_keys($fields), array_keys($fields)));
        $this->assertSame(['gateway' => '019_sms', 'sender' => 'Lavkoo', 'api[key]' => MaskedCredentials::MASK, 'api[expiration_date]' => '2030-01-01'], $shown);

        parse_str(http_build_query($shown), $posted);
        $this->assertSame(['key' => MaskedCredentials::MASK, 'expiration_date' => '2030-01-01'], $posted['api'], 'the names the fields post under are the list again');
        $this->assertSame($stored, $this->credentials->restore(submitted: $posted, stored: $stored));
        $this->assertSame(['api' => ['key' => '']], $this->credentials->restore(submitted: ['api' => ['key' => MaskedCredentials::MASK]], stored: ['api' => 'not a list']));
    }

    /** The set of a gateway that holds no list is printed field for field as it always was: the same names, in the same order. */
    public function test_a_flat_set_is_the_fields_it_always_was(): void
    {
        $set = ['gateway' => 'stripe', 'status' => 1, 'api_key' => self::SECRET, 'published_key' => null, 7 => 'x'];

        $this->assertSame($set, $this->credentials->fields(set: $set));
    }

    /** Configuration that happens to equal the mask is left alone: only a credential is restored, so a title of asterisks stays one. */
    public function test_a_configuration_field_equal_to_the_mask_is_not_restored(): void
    {
        $this->switchItOn();

        $restored = $this->credentials->restore(
            submitted: ['gateway_title' => MaskedCredentials::MASK],
            stored: ['gateway_title' => 'Stripe'],
        );

        $this->assertSame(MaskedCredentials::MASK, $restored['gateway_title']);
    }

    // ---- the wiring, scanned ---------------------------------------------------------------------------------------------

    /**
     * The two forms and the two save paths go through this service. Scanned rather than rendered, for the reason in the class docblock: a
     * field that stops asking, or a save that stops restoring, is the defect, and both are visible in the file.
     *
     * @return array<string, array{0: string}>
     */
    public static function wiredFiles(): array
    {
        return array_combine(self::WIRED, array_map(static fn (string $file): array => [$file], self::WIRED));
    }

    #[DataProvider('wiredFiles')]
    public function test_the_credential_screens_and_their_saves_go_through_the_one_service(string $file): void
    {
        $source = (string) file_get_contents(base_path($file));

        $this->assertStringContainsString('MaskedCredentials::class', $source, "{$file} must ask the one service what a credential field shows or keeps.");
    }

    /** Neither form may print a stored value straight into the field any more, which is the line the defect was on. */
    public function test_neither_credential_form_prints_a_stored_value_unmasked(): void
    {
        foreach (['resources/views/admin-views/third-party/payment-method/_payment-gateways-offcanvas.blade.php', 'resources/views/admin-views/third-party/sms/_provider.blade.php'] as $form) {
            $source = (string) file_get_contents(base_path($form));

            $this->assertStringNotContainsString('showDemoModeInputValue(value: $value)', $source, "{$form} prints a stored credential straight into the field.");
        }
    }

    /** The password of the mail server is not in the page while the masks are on, and it is there as it always was while they are off. */
    public function test_the_mail_form_hides_the_password_of_the_server(): void
    {
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        $account = array_fill_keys(['name', 'host', 'driver', 'port', 'username', 'email_id', 'encryption'], 'open') + ['password' => self::SECRET];
        $form = fn (): string => view('admin-views.third-party.mail._account', ['account' => $account, 'of' => 'smtp', 'passwordId' => 'smtpPassword'])->render();

        $this->assertStringContainsString(self::SECRET, $form());

        $this->switchItOn();

        $this->assertStringNotContainsString(self::SECRET, $form());
        $this->assertStringContainsString(MaskedCredentials::MASK, $form());
    }

    /** A sign-in secret that comes back as the mask is the secret that is kept, a new one takes its place, and the other house is not touched. */
    public function test_the_secret_of_a_sign_in_house_survives_a_form_that_showed_a_mask(): void
    {
        $this->switchItOn();
        $kept = (object) ['value' => json_encode([
            ['login_medium' => 'google', 'client_id' => 'old', 'client_secret' => self::SECRET, 'status' => 1],
            ['login_medium' => 'facebook', 'client_id' => 'theirs', 'client_secret' => 'another', 'status' => 1],
        ])];
        $sent = fn (string $secret): array => app(SocialLoginService::class)
            ->getUpdateData(request: new Request(['client_id' => 'new', 'client_secret' => $secret]), socialLogin: $kept, service: 'google');

        $this->assertSame(['new', self::SECRET], [$sent(MaskedCredentials::MASK)[0]['client_id'], $sent(MaskedCredentials::MASK)[0]['client_secret']]);
        $this->assertSame('written-anew', $sent('written-anew')[0]['client_secret']);
        $this->assertSame('another', $sent(MaskedCredentials::MASK)[1]['client_secret']);
    }

    private function switchItOn(): void
    {
        config()->set('gcc.staff.credentials.masked', true);
    }
}
