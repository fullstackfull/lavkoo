<?php

namespace Tests\Feature\Security;

use App\Enums\GlobalConstant;
use App\Http\Requests\Admin\PaymentMethodUpdateRequest;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Coupon;
use App\Models\OfflinePaymentMethod;
use App\Models\Setting;
use App\Services\AuditTrail;
use App\Services\Monitoring\Support\Redactor;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SettingService;
use App\Services\Settings\MaskedCredentials;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\TestCase;

/**
 * **No value the platform calls a credential is written into the audit trail (G-16, G-15).**
 *
 * The trail records who changed a payment gateway, an SMS service or an accounting connection, and the row it records is the gateway's
 * whole configuration: its key, its secret, its signing secret, its mode. Answering "who changed the credentials and when" needs no copy of
 * them, and keeping one would make `audit_logs` -- a table nothing prunes, which a read-only panel screen renders -- the softest place in
 * the platform to steal them from.
 *
 * ## What this found, and why a word list could not find it
 *
 * `AuditTrail::summarise()` passed every value through the monitoring redactor, whose rules match WORDS: `password`, `secret`, `token`,
 * `api_key`. Five of the field names this platform itself declares a credential are named none of those words, and all five were written
 * into the trail verbatim, measured by driving the platform's own lists through `summarise()`:
 *
 *  - `lwa_client_id`, `key_id`, `project_code` and `channel_identifier` from {@see ChannelCredentialStore::SECRET_KEYS}. This is the gap
 *    `SecretRedactor` was widened for after the leak guard caught Amazon's `client_id` reaching the call log in full while `client_secret`
 *    beside it was masked; the audit trail's redactor was never widened with it.
 *  - `hmac` from {@see GatewayAccountSecrets::NAMES}, the signing secret of Paymob and PayTabs. `hash` is a redactor fragment and `hmac`
 *    does not contain it, and the legacy rule of {@see MaskedCredentials} did not name it either -- so the one screen that renders the
 *    legacy blob was showing it in full as well, which is the sibling fix in `CredentialsAreMaskedInTheAdminFormTest`.
 *
 * So this test holds no list of names. It reads the platform's three statements of what a credential is and requires the trail to mask a
 * value stored under each of them, the discipline `SecretRedactorCoversEveryStoredSecretTest` put on the call log: a credential field added
 * tomorrow fails here until the trail covers it, rather than appearing in a table kept for ever.
 *
 * ## And the trail still has to say what changed
 *
 * A line that masks everything is no more use than one that masks nothing. The names the platform deliberately SHOWS -- a `public_key`,
 * which the gateway's own script publishes to the customer's browser, a `gateway_title`, a mode, a status -- are asserted readable in the
 * same breath, and the KEY of a masked credential is kept, so "the secret key changed" is still answerable from the line.
 *
 * ## Teeth, each measured and each read
 *
 * Putting `AuditTrail::redactor()` back to the plain monitoring redactor turns 13 of these tests red -- five credential names in both the
 * column form and the blob form, and the list test that names them. Taking `hmac` back out of `MaskedCredentials` turns 1 red, in
 * `CredentialsAreMaskedInTheAdminFormTest`: the two fixes are independent, because the trail gets `hmac` from
 * `GatewayAccountSecrets::NAMES` and the form gets it from its own rule.
 *
 * ## The names a gateway invents
 *
 * The lists above are the ones the platform's own accounts are filled from. A gateway's set is filled from its FORM, and the form asks for the
 * gateway's own names: `merchant_key`, `working_key`, `sid`, `activation_code`. So the two columns a set is stored in pass the rule both
 * credential forms are masked by before the redactor, and the last group reads the names out of the two forms themselves: a field added to
 * either of them tomorrow, and named like a credential, is covered or fails here.
 */
class TheAuditTrailStoresNoCredentialTest extends TestCase
{
    use BuildsAuditLogTable;

    /**
     * What a stored credential stands for here.
     *
     * Not shaped like any real key: `scripts/ci/leak-guard.php` refuses a credential-shaped literal in an added line, and it is right to --
     * a reader cannot tell an invented example from a secret somebody pasted, and nor can the guard.
     */
    private const CANARY = 'the-stored-credential-nobody-may-read';

    /**
     * Every field name this platform declares a credential, from its own lists, minus the ones it deliberately shows.
     *
     * @return array<string, array{0: string}>
     */
    public static function credentialNames(): array
    {
        $names = [];
        foreach (ChannelCredentialStore::SECRET_KEYS as $keys) {
            foreach ($keys as $key) {
                $names[$key] = true;
            }
        }

        foreach ([...GatewayAccountSecrets::NAMES, GatewayAccountSecrets::WEBHOOK_SECRET] as $key) {
            $names[$key] = true;
        }

        foreach (MaskedCredentials::NOT_CREDENTIALS as $readable) {
            unset($names[$readable]);
        }

        return array_combine(
            array_keys($names),
            array_map(static fn (string $name): array => [$name], array_keys($names)),
        );
    }

    /** @return array<string, array{0: string}> what a reader of the trail has to be able to see */
    public static function readableNames(): array
    {
        $names = ['public_key', 'gateway_title', 'mode', 'status', 'gateway', 'key_name', 'supported_country'];

        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    public function test_the_platform_states_what_a_credential_is_in_more_than_one_place(): void
    {
        $names = array_keys(self::credentialNames());

        $this->assertGreaterThanOrEqual(
            13,
            count($names),
            'the three credential lists between them name at least thirteen fields, and this test is only as good as the lists it reads',
        );

        foreach (['lwa_client_id', 'key_id', 'project_code', 'channel_identifier', 'hmac'] as $found) {
            $this->assertContains($found, $names, "{$found} is one of the names this test was written for: a list it came from has stopped being read");
        }

        $this->assertNotContains('public_key', $names, 'the one credential name the platform deliberately shows must stay out, or the trail would hide a change for no gain');
    }

    #[DataProvider('credentialNames')]
    public function test_a_credential_is_not_written_into_the_trail_under_its_own_column(string $key): void
    {
        $summary = AuditTrail::summarise([$key => self::CANARY]);

        $this->assertSame(Redactor::MASK, $summary[$key] ?? null, "a value stored under {$key} reaches audit_logs as it came");
    }

    #[DataProvider('credentialNames')]
    public function test_a_credential_is_not_written_into_the_trail_inside_a_settings_blob(string $key): void
    {
        $summary = AuditTrail::summarise(['key_name' => 'paymob_accept', 'live_values' => [$key => self::CANARY]]);

        $this->assertStringNotContainsString(self::CANARY, (string) $summary['live_values'], "a {$key} inside live_values reaches audit_logs as it came");
        $this->assertStringContainsString($key, (string) $summary['live_values'], 'the NAME of the credential stays, or the line no longer says what changed');
    }

    #[DataProvider('readableNames')]
    public function test_the_configuration_a_reader_needs_is_still_in_the_line(string $key): void
    {
        $blob = AuditTrail::summarise(['live_values' => [$key => 'readable']]);

        $this->assertStringContainsString('readable', (string) $blob['live_values'], "{$key} is configuration a reader of the trail has to see");
    }

    /**
     * The blob reaches the trail as an array from a model save and as JSON text from a mass update, and both shapes have to be covered.
     *
     * Three shapes, because three different rules carry them: an array is recursed into by key, a JSON object is decoded and then recursed
     * into, and a JSON LIST is not decoded at all and is left to the free-text rules -- which catch it only because a record in it still
     * writes `"secret_key":"…"`, a name joined to its value by a colon. The one shape nothing here covers is a list of
     * `{"key": …, "value": …}` records, where the name and the value are separate fields and only pairing them would say which is the
     * secret; no writer in this repository stores a credential that way, and it is named here rather than left looking covered.
     */
    public function test_a_credential_is_masked_whether_the_blob_is_an_array_or_the_json_a_mass_update_wrote(): void
    {
        foreach ([
            'the array the model casts' => ['secret_key' => self::CANARY, 'hmac' => self::CANARY, 'gateway_title' => 'Paymob'],
            'the json a mass update wrote' => '{"secret_key":"' . self::CANARY . '","hmac":"' . self::CANARY . '","gateway_title":"Paymob"}',
            'a json list of blobs' => '[{"secret_key":"' . self::CANARY . '","hmac":"' . self::CANARY . '"}]',
            'json a caller encoded before the model encoded it again' => json_encode('{"secret_key":"' . self::CANARY . '","hmac":"' . self::CANARY . '"}'),
        ] as $shape => $value) {
            $summary = AuditTrail::summarise(['live_values' => $value]);

            $this->assertStringNotContainsString(self::CANARY, (string) $summary['live_values'], "{$shape}: the credential survived");
        }
    }

    /**
     * Every credential the payment-gateway form and the SMS form ask for, by the name the provider gives it, in both columns and in both shapes a
     * set reaches the trail in -- and one the platform keeps nested and no form asks for, the access key it renews for 019.
     */
    public function test_no_credential_the_two_credential_forms_ask_for_reaches_the_trail(): void
    {
        $asked = $this->everyCredentialTheTwoFormsAskFor();
        $this->assertGreaterThanOrEqual(25, count($asked), 'the two forms ask for some thirty differently named credentials, and this is only as good as the names it reads');

        foreach (['merchant_key', 'working_key', 'sid', 'activation_code', 'access_code', 'pass_phrase'] as $aGatewaysOwnName) {
            $this->assertContains($aGatewaysOwnName, $asked);
        }

        // A handful to a line: the trail shortens a long value, and a shortened one is no longer the JSON this reads back.
        foreach (array_chunk($asked, 5) as $names) {
            $set = array_fill_keys($names, self::CANARY) + ['api' => ['key' => self::CANARY, 'expiration_date' => '2030-01-01'], 'gateway_title' => 'Card'];
            $masked = array_fill_keys($names, Redactor::MASK) + ['api' => ['key' => Redactor::MASK, 'expiration_date' => '2030-01-01'], 'gateway_title' => 'Card'];

            foreach (['live_values', 'test_values'] as $column) {
                foreach ([$set, json_encode($set)] as $written) {
                    $summary = (string) AuditTrail::summarise([$column => $written])[$column];

                    $this->assertStringNotContainsString(self::CANARY, $summary);
                    $this->assertSame($masked, json_decode($summary, true), 'every name stays, and what is no credential stays readable');
                }
            }
        }
    }

    /** @return list<string> every field either form requires whose name the masking rule calls a credential's */
    private function everyCredentialTheTwoFormsAskFor(): array
    {
        $this->buildAddonSettingsTable();
        $fields = [];

        foreach (GlobalConstant::configurablePaymentGateways() as $gateway) {
            $posted = Request::create('/admin/third-party/payment-method/addon-payment-set', 'PUT', ['gateway' => $gateway, 'secret_key' => 'x']);
            $fields += PaymentMethodUpdateRequest::createFrom($posted, new PaymentMethodUpdateRequest())->rules();
        }

        foreach (['releans', 'twilio', 'nexmo', '2factor', 'msg91', 'hubtel', 'paradox', 'signal_wire', '019_sms', 'viatech', 'global_sms', 'akandit_sms', 'sms_to', 'alphanet_sms'] as $provider) {
            try {
                app(SettingService::class)->getSMSModuleValidationData(new Request(['gateway' => $provider]));
            } catch (ValidationException $refusal) {
                $fields += $refusal->validator->getRules();
            }
        }

        return array_values(array_filter(array_keys($fields), app(MaskedCredentials::class)->isCredential(...)));
    }

    /** The columns the trail never records at all are still dropped rather than masked: a line about them is noise either way. */
    public function test_the_never_recorded_columns_are_absent_and_not_merely_masked(): void
    {
        $summary = AuditTrail::summarise([
            'password' => self::CANARY,
            'auth_token' => self::CANARY,
            'remember_token' => self::CANARY,
            'key_name' => 'paymob_accept',
        ]);

        $this->assertSame(['key_name' => 'paymob_accept'], $summary);
    }

    /**
     * The end-to-end half: a real settings write through the model, and the line it left read back out of the table.
     *
     * `addon_settings` is written with mass updates all over this application, which raise no model event, so the recording is
     * `AuditedBuilder`'s rather than the observer's -- and whether the value is summarised on THAT path is a different question from
     * whether `summarise()` is correct. Both writers are driven here.
     */
    public function test_a_real_settings_write_leaves_a_line_with_no_credential_in_it(): void
    {
        $this->buildAuditLogTable();
        $this->buildAddonSettingsTable();

        $gateway = Setting::create([
            'id' => (string) Str::uuid(),
            'key_name' => 'paymob_accept',
            'settings_type' => 'payment_config',
            'live_values' => ['secret_key' => self::CANARY, 'hmac' => self::CANARY, 'gateway_title' => 'Paymob'],
            'test_values' => ['secret_key' => self::CANARY],
            'mode' => 'live',
            'is_active' => 1,
        ]);

        Setting::where('key_name', 'paymob_accept')->update([
            'live_values' => json_encode(['secret_key' => self::CANARY . '-rotated', 'hmac' => self::CANARY, 'gateway_title' => 'Paymob']),
        ]);

        $lines = DB::table('audit_logs')->get();

        $this->assertGreaterThanOrEqual(2, $lines->count(), 'the create and the mass update each leave a line');

        foreach ($lines as $line) {
            foreach (['before', 'after', 'context'] as $column) {
                $this->assertStringNotContainsString(
                    self::CANARY,
                    (string) ($line->{$column} ?? ''),
                    "audit_logs.{$column} of {$line->action} holds the credential",
                );
            }
        }

        $this->assertStringContainsString('paymob_accept', (string) $lines->first()->context, 'the line still names the gateway it was about');
        $this->assertSame('paymob_accept', $gateway->key_name);
    }

    /**
     * The other four kinds of change the criterion names -- a role, an employee, a payment method and a promotion -- each through the
     * writer the application uses for it.
     *
     * These four are recorded by the OBSERVER (`ObserverServiceProvider` registers it on eleven models) rather than by the builder, and an
     * employee is the one that matters most: `Admin::getAttributes()` holds the password hash and the remember token, and `$hidden` is about
     * what a RESPONSE shows, not about what an observer reads, so nothing but the trail's own ignore list keeps them out of the table.
     */
    public function test_a_role_an_employee_a_payment_method_and_a_promotion_are_each_recorded_without_a_secret(): void
    {
        $this->buildAuditLogTable();
        $this->buildAuditedPanelTables();

        $role = AdminRole::create(['name' => 'Finance', 'module_access' => json_encode(['reports']), 'status' => 1]);
        $employee = Admin::create([
            'name' => 'Noura',
            'email' => 'noura@example.test',
            'admin_role_id' => $role->id,
            'password' => bcrypt(self::CANARY),
            'remember_token' => self::CANARY,
            'status' => 1,
        ]);
        // The ARRAY the real writer passes (`OfflinePaymentMethodService::getOfflinePaymentMethodData()`), not the JSON of it: the column is
        // cast, so handing it a string double-encodes the value, and a double-encoded blob defeats both the trail's decode (it begins with a
        // quote, not a brace) and its free-text rules (every inner quote is escaped, so no name reads as joined to its value). That shape is
        // not one any writer in this repository produces, and it was this test's own mistake until MariaDB showed it -- SQLite had passed.
        $method = OfflinePaymentMethod::create(['method_name' => 'Bank transfer', 'method_informations' => [['api_key' => self::CANARY]], 'status' => 1]);
        $coupon = Coupon::create(['title' => 'Launch', 'code' => 'LAUNCH10', 'coupon_type' => 'discount_on_purchase', 'discount' => 10, 'discount_type' => 'percent', 'status' => 1]);

        $employee->update(['name' => 'Noura A.']);

        $actions = DB::table('audit_logs')->pluck('action')->all();

        foreach (['access.role_created', 'access.employee_created', 'access.employee_updated', 'payment.offline_method_created', 'promotion.coupon_created'] as $action) {
            $this->assertContains($action, $actions, "no line was written for {$action}");
        }

        foreach (DB::table('audit_logs')->get() as $line) {
            foreach (['before', 'after', 'context'] as $column) {
                $this->assertStringNotContainsString(
                    self::CANARY,
                    (string) ($line->{$column} ?? ''),
                    "audit_logs.{$column} of {$line->action} holds a secret",
                );
            }
        }

        $created = DB::table('audit_logs')->where('action', 'access.employee_created')->value('after');

        $this->assertStringNotContainsString('password', (string) $created, "an employee's password is not recorded even as a masked key: it is dropped");
        $this->assertStringNotContainsString('remember_token', (string) $created, 'nor is the remember token');
        $this->assertStringContainsString('Noura', (string) $created, 'and the line still says what the change was');
        $this->assertSame($role->id, $employee->admin_role_id);
        $this->assertSame('Bank transfer', $method->method_name);
        $this->assertSame('LAUNCH10', $coupon->code);
    }

    /** The four audited panel tables, with the columns their models write and nothing else. */
    private function buildAuditedPanelTables(): void
    {
        foreach (['admin_roles', 'admins', 'offline_payment_methods', 'coupons'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('admin_roles', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->text('module_access')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('admins', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('image')->nullable();
            $table->unsignedBigInteger('admin_role_id')->nullable();
            $table->string('password')->nullable();
            $table->string('remember_token')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('offline_payment_methods', static function (Blueprint $table): void {
            $table->id();
            $table->string('method_name')->nullable();
            $table->text('method_informations')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('coupons', static function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('code')->nullable();
            $table->string('coupon_type')->nullable();
            $table->decimal('discount', 40, 20)->default(0);
            $table->string('discount_type')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
    }

    /** `addon_settings` as the migrations shape it: `live_values` is text, and the model casts it. */
    private function buildAddonSettingsTable(): void
    {
        if (Schema::hasTable('addon_settings')) {
            DB::table('addon_settings')->delete();

            return;
        }

        Schema::create('addon_settings', static function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }
}
