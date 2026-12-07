<?php

namespace Tests\Feature\Security;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Exceptions\AuditLineNotWrittenException;
use App\Models\Admin;
use App\Services\AuditLogger;
use App\Services\Staff\SensitiveAdminAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A payment gateway's or a mail server's credentials cannot be changed without the trail saying so (G-14, fourth criterion).
 *
 * **What was already there, and what was not.** The LINE was never the gap. `App\Models\Builders\AuditedBuilder` catches the settings
 * writes that raise no model event -- `BusinessSetting::where('type', 'mail_config')->update([...])` instantiates no model, so an observer
 * would record nothing while appearing to work -- and `App\Services\AuditTrail` keeps every value a credential out of the line while
 * keeping the KEY, so "who changed the secret key of this gateway and when" has been answerable, and `TheAuditTrailStoresNoCredentialTest`
 * pins that it carries no copy of the secret. What was missing is the criterion's SECOND half: `AuditLogger::record()` swallows a failure
 * on purpose, so a credential change whose line could not be written went through anyway and left the platform's merchant account or its
 * mail password changed with nothing at all to say by whom.
 *
 * **What this slice changes.** Every statement of that builder is now carried out through `SensitiveAdminAction::perform()`: one
 * transaction around the write and its line, with the trail marked fail-closed, so a line that cannot be written throws and the write is
 * taken back. It is done in the builder and not in the eight credential screens, because that is where the recording already is -- a
 * credential screen written next year is covered without being remembered -- and because the three models the builder serves
 * (`Setting`, `BusinessSetting`, `AdminRole`) are every subject it has.
 *
 * **It ships off.** `gcc.staff.sensitive_actions.recorded` is false, and with it off `perform()` opens no transaction and marks nothing:
 * the write runs exactly as it does today and a line that fails is still swallowed. Both states are driven here on the real screens, with
 * `audit_logs` dropped, which is the shape of every failure the trail can have.
 */
class ACredentialChangeCannotHappenUntraceablyTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const GATEWAY = 'ssl_commerz';

    private const STORED_SECRET = 'the-stored-store-password';

    private const NEW_SECRET = 'the-new-store-password';

    private const STORED_MAIL_PASSWORD = 'the-stored-mail-password';

    private const NEW_MAIL_PASSWORD = 'the-new-mail-password';

    private const CREDENTIALS_DESK = 4;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        $this->buildGatewaySettings();
        $this->buildMailSettings();
        $this->buildTheTrail();
        $this->signInAsTheCredentialsDesk();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    private function buildGatewaySettings(): void
    {
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('live');
            $table->boolean('is_active')->default(false);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        DB::table('addon_settings')->insert([
            'id' => 'a0000000-0000-4000-8000-000000000001',
            'key_name' => self::GATEWAY,
            'settings_type' => 'payment_config',
            'mode' => 'live',
            'is_active' => 0,
            'live_values' => json_encode(['store_id' => 'the-stored-store-id', 'store_password' => self::STORED_SECRET]),
            'test_values' => json_encode(['store_id' => 'the-stored-store-id', 'store_password' => self::STORED_SECRET]),
            'additional_data' => null,
        ]);
    }

    private function buildMailSettings(): void
    {
        DB::table('business_settings')->insert(['type' => 'mail_config', 'value' => json_encode([
            'status' => 1,
            'name' => 'Lavkoo',
            'host' => 'smtp.example.test',
            'driver' => 'smtp',
            'port' => '587',
            'username' => 'postmaster@example.test',
            'email_id' => 'postmaster@example.test',
            'encryption' => 'tls',
            'password' => self::STORED_MAIL_PASSWORD,
        ])]);
    }

    /** The trail in the shape the platform has it, and then the migration that teaches it which market a line concerns. */
    private function buildTheTrail(): void
    {
        $this->buildAuditLogTable();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        DB::table('audit_logs')->delete();
        AuditLogger::forget();
    }

    /**
     * A credential screen is an administrator's screen, and the REFUSAL is an administrator's: these tables are also written by the
     * installer and by console commands, where there is nobody for the trail to answer for and an installation refused for want of a note
     * would be a logging problem turned into an outage. The line itself is written whoever writes the row.
     */
    private function signInAsTheCredentialsDesk(): void
    {
        if (!Schema::hasTable('admins')) {
            Schema::create('admins', static function ($table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->timestamps();
            });
        }

        DB::table('admins')->updateOrInsert(['id' => self::CREDENTIALS_DESK], ['name' => 'The credentials desk', 'email' => 'keys@example.test']);

        $this->actingAs(Admin::query()->findOrFail(self::CREDENTIALS_DESK), 'admin');
    }

    private function theLineIsRequired(): void
    {
        config()->set('gcc.staff.sensitive_actions.recorded', true);
    }

    /** Every failure the trail can have, in the shape they all end in: the line cannot be written. */
    private function theTrailIsGone(): void
    {
        Schema::drop('audit_logs');
        AuditLogger::forget();
    }

    /** @param array<string, mixed> $fields */
    private function saveTheGatewayCredentials(array $fields = []): \Illuminate\Testing\TestResponse
    {
        return $this->withoutMiddleware()->call('PUT', '/admin/third-party/payment-method/addon-payment-set', $fields + [
            'gateway' => self::GATEWAY,
            'mode' => 'live',
            'status' => 0,
            'gateway_title' => 'Card',
            'store_id' => 'the-stored-store-id',
            'store_password' => self::NEW_SECRET,
        ]);
    }

    /** @param array<string, mixed> $fields */
    private function saveTheMailCredentials(array $fields = []): \Illuminate\Testing\TestResponse
    {
        return $this->withoutMiddleware()->post('/admin/third-party/mail/update', $fields + [
            'status' => 0,
            'name' => 'Lavkoo',
            'host' => 'smtp.example.test',
            'driver' => 'smtp',
            'port' => '587',
            'username' => 'postmaster@example.test',
            'email' => 'postmaster@example.test',
            'encryption' => 'tls',
            'password' => self::NEW_MAIL_PASSWORD,
        ]);
    }

    private function storedGatewaySecret(): ?string
    {
        $row = DB::table('addon_settings')->where('key_name', self::GATEWAY)->value('live_values');

        return json_decode((string) $row, true)['store_password'] ?? null;
    }

    private function storedMailPassword(): ?string
    {
        $value = DB::table('business_settings')->where('type', 'mail_config')->value('value');

        return json_decode((string) $value, true)['password'] ?? null;
    }

    /** @return array<string, mixed> */
    private function theLineFor(string $action): array
    {
        return (array) DB::table('audit_logs')->where('action', $action)->latest('id')->firstOrFail();
    }

    public function test_a_gateway_credential_change_leaves_a_line_that_names_the_gateway_and_carries_no_secret(): void
    {
        $this->saveTheGatewayCredentials()->assertRedirect();

        $this->assertSame(self::NEW_SECRET, $this->storedGatewaySecret(), 'the credential was changed');

        $line = $this->theLineFor('settings.integration_updated');
        $this->assertStringContainsString(self::GATEWAY, (string) $line['context'], 'the line says which gateway');
        $whole = implode(' ', array_map('strval', $line));
        $this->assertStringNotContainsString(self::NEW_SECRET, $whole, 'and no copy of the new secret');
        $this->assertStringNotContainsString(self::STORED_SECRET, $whole, 'nor of the one it replaced');
    }

    public function test_a_mail_credential_change_leaves_a_line_that_names_the_setting_and_carries_no_password(): void
    {
        $this->saveTheMailCredentials()->assertRedirect();

        $this->assertSame(self::NEW_MAIL_PASSWORD, $this->storedMailPassword());

        $line = $this->theLineFor('settings.business_updated');
        $this->assertStringContainsString('mail_config', (string) $line['context']);
        $whole = implode(' ', array_map('strval', $line));
        $this->assertStringNotContainsString(self::NEW_MAIL_PASSWORD, $whole);
        $this->assertStringNotContainsString(self::STORED_MAIL_PASSWORD, $whole);
    }

    /** As it ships: the trail is a note, and a credential change whose note could not be taken still happens. */
    public function test_with_the_switch_off_a_change_whose_line_cannot_be_written_still_happens(): void
    {
        $this->theTrailIsGone();

        try {
            $this->saveTheGatewayCredentials()->assertRedirect();
            $this->saveTheMailCredentials()->assertRedirect();

            $this->assertSame(self::NEW_SECRET, $this->storedGatewaySecret());
            $this->assertSame(self::NEW_MAIL_PASSWORD, $this->storedMailPassword());
        } finally {
            $this->buildTheTrail();
        }
    }

    public function test_the_switch_ships_off(): void
    {
        $this->assertFalse(app(SensitiveAdminAction::class)->isRecorded());
        $this->assertMatchesRegularExpression(
            '/^GCC_ADMIN_SENSITIVE_ACTION_AUDIT=false$/m',
            (string) file_get_contents(base_path('.env.example')),
        );
    }

    /** With the switch on, the gateway's credentials are refused rather than changed untraceably, and the stored secret is the old one. */
    public function test_with_the_switch_on_a_gateway_credential_change_is_taken_back_when_its_line_cannot_be_written(): void
    {
        $this->theLineIsRequired();
        $this->withoutExceptionHandling();
        $this->theTrailIsGone();

        try {
            $refused = null;

            try {
                $this->saveTheGatewayCredentials();
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused, 'the change is refused rather than made untraceably');
            $this->assertStringContainsString('settings.integration_updated', $refused->getMessage(), 'and names the action it could not record');
            $this->assertSame(self::STORED_SECRET, $this->storedGatewaySecret(), 'the merchant account is untouched');
        } finally {
            $this->buildTheTrail();
        }
    }

    /** The other audited settings model, written by its own screen through a mass update, and taken back the same way. */
    public function test_with_the_switch_on_the_mail_password_is_not_changed_when_the_line_cannot_be_written(): void
    {
        $this->theLineIsRequired();
        $this->withoutExceptionHandling();
        $this->theTrailIsGone();

        try {
            $refused = null;

            try {
                $this->saveTheMailCredentials();
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused);
            $this->assertStringContainsString('settings.business_updated', $refused->getMessage());
            $this->assertSame(self::STORED_MAIL_PASSWORD, $this->storedMailPassword(), 'the mail account is untouched');
        } finally {
            $this->buildTheTrail();
        }
    }

    /**
     * A credential stored for the FIRST time is the insert half of the same statement.
     *
     * The map API key is written by its screen with `updateOrInsert` into a row that is not there on an installation that has never set
     * one, and a row created with nothing to say who created it is taken back too. (The gateway screen cannot be driven for a gateway
     * with no row at all: `PaymentMethodUpdateRequest::getAdditionalDataRules()` reads `$settings['additional_data']` off the row it just
     * failed to find and dies with "Trying to access array offset on null" before any rule runs. That is a defect of that screen and not
     * of this, it predates this slice, and on a real installation the installer seeds a row for every gateway it offers.)
     */
    public function test_with_the_switch_on_a_credential_stored_for_the_first_time_is_not_created_when_its_line_cannot_be_written(): void
    {
        $this->theLineIsRequired();
        $this->withoutExceptionHandling();
        $this->theTrailIsGone();

        try {
            $refused = null;

            try {
                $this->withoutMiddleware()->post('/admin/third-party/map-api', ['map_api_key' => 'the-new-map-key', 'map_api_key_server' => 'the-new-server-key', 'status' => 1]);
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused);
            $this->assertStringContainsString('settings.business_created', $refused->getMessage());
            $this->assertSame(0, DB::table('business_settings')->whereIn('type', ['map_api_key', 'map_api_key_server'])->count(), 'no key was stored');
        } finally {
            $this->buildTheTrail();
        }
    }

    /**
     * The DELETE half, through the repository method every screen that removes a setting calls.
     *
     * Removing a settings row is how a gateway is taken out of service -- `App\Traits\UpdateClass` deletes the gateway rows outright when
     * an add-on is switched off -- and a credential removed with nothing to say who removed it is the same blind spot as one changed. No
     * panel screen reaches that path with a request this test could post, so the repository is driven instead: it is the production method,
     * not a fixture, and the statement it issues is the one the builder audits.
     */
    public function test_with_the_switch_on_a_setting_is_not_deleted_when_its_line_cannot_be_written(): void
    {
        $this->theLineIsRequired();
        $this->theTrailIsGone();

        try {
            $refused = null;

            try {
                app(BusinessSettingRepositoryInterface::class)->delete(params: ['type' => 'mail_config']);
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused);
            $this->assertStringContainsString('settings.business_deleted', $refused->getMessage());
            $this->assertSame(self::STORED_MAIL_PASSWORD, $this->storedMailPassword(), 'the configuration is still there');
        } finally {
            $this->buildTheTrail();
        }
    }

    /** With the switch on and a trail that works, the screens behave exactly as they do with it off: the mark is not a refusal of its own. */
    public function test_with_the_switch_on_and_a_trail_that_works_the_credentials_are_saved_and_recorded(): void
    {
        $this->theLineIsRequired();

        $this->saveTheGatewayCredentials()->assertRedirect();
        $this->saveTheMailCredentials()->assertRedirect();

        $this->assertSame(self::NEW_SECRET, $this->storedGatewaySecret());
        $this->assertSame(self::NEW_MAIL_PASSWORD, $this->storedMailPassword());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'settings.integration_updated')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'settings.business_updated')->count());
    }
}
