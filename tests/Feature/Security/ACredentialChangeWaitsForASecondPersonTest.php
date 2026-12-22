<?php

namespace Tests\Feature\Security;

use App\Models\SalesChannelAccount;
use App\Services\Approvals\GuardedAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * G-14, "a critical admin action (... credential change ...) asks for step-up or a typed reason and, by policy, a second approver": the keys the
 * platform signs in to somebody else with.
 *
 * The change of the storyline is the key of the maps, saved by its own form. Its neighbours that store what they are given are driven through the
 * same three steps below, and every credential write there is stands on the list of {@see EveryCredentialWriteOfThePanelAsksAgainTest}.
 */
class ACredentialChangeWaitsForASecondPersonTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;
    use TellsHowACriticalChangeWaits;

    /** The employee whose role holds the third-party setup and nothing else, and what their form saves. */
    private const INTEGRATIONS_ADMIN = 3;

    private const FIRST_ADMIN = 1;

    private const POLICY = 'second_approver_for_credentials';

    private const NEW_KEY = 'a-new-key-typed-in-the-form';

    private int $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        $this->letTheAdministratorsIn();
        $this->buildAuditLogTable();
        $this->colleague = (int) DB::table('admins')->insertGetId([
            'name' => 'Another integrations admin', 'email' => 'colleague@example.test', 'admin_role_id' => 3, 'status' => 1, 'password' => bcrypt(self::PANEL_PASSWORD),
        ]);
        DB::table('business_settings')->insert(['type' => 'map_api_key', 'value' => 'the-key-before']);
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->theMapFormSaves(key: self::NEW_KEY, typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->theMapFormSaves(key: 'some-other-key', typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->theKeyOfTheMaps() === self::NEW_KEY;
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->theKeyOfTheMaps() === 'some-other-key';
    }

    protected function undoTheChange(): void
    {
        DB::table('business_settings')->where('type', 'map_api_key')->update(['value' => 'the-key-before']);
        cache()->flush();
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::POLICY, 1);
    }

    protected function theOneWhoAsks(): int
    {
        return self::INTEGRATIONS_ADMIN;
    }

    protected function theSecondPerson(): int
    {
        return $this->colleague;
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> the forms that store what they are given: the address, and what the form sends */
    public static function everyFormThatStoresAKey(): array
    {
        $mail = [
            'status' => 0, 'name' => 'Shop', 'host' => 'mail.example.test', 'driver' => 'smtp', 'port' => '587', 'username' => 'shop', 'email' => 'shop@example.test',
            'encryption' => 'tls', 'password' => self::NEW_KEY,
        ];

        return [
            'reCAPTCHA' => ['/admin/settings/authentication', [
                'status' => 1, 'site_key' => 'the-public-half', 'secret_key' => self::NEW_KEY, 'recaptcha_minimum_score' => 0.5, 'forgot_password_verification' => 'email',
            ]],
            'Firebase' => ['/admin/third-party/firebase-configuration/update', ['status' => 1, 'web_api_key' => self::NEW_KEY]],
            'signing in with Google' => ['/admin/third-party/social-login/update/google', ['client_id' => 'shop', 'client_secret' => self::NEW_KEY]],
            'signing in with Apple' => ['/admin/third-party/social-login/update-apple/apple', ['client_id' => 'shop', 'client_secret' => self::NEW_KEY, 'team_id' => 'T', 'key_id' => 'K']],
            'the mail server' => ['/admin/third-party/mail/update', $mail],
            'SendGrid' => ['/admin/third-party/mail/update-sendgrid', $mail],
            'Delivery Syria' => ['/admin/third-party/delivery-syria', ['status' => 0, 'secret_token' => self::NEW_KEY]],
            'a courier' => ['/admin/fulfillment-providers/m5azn', ['email' => 'shop@example.test', 'password' => self::NEW_KEY]],
            'the key a courier signs its calls with' => ['/admin/fulfillment-providers/torod-point/webhook-secret', []],
            'a new account at a marketplace' => ['/admin/sales-channels/accounts', self::anAccountAtAMarketplace(name: 'Another', secret: self::NEW_KEY)],
            'an account at a marketplace' => ['/admin/sales-channels/accounts/1', self::anAccountAtAMarketplace(name: 'Trendyol', secret: self::NEW_KEY)],
        ];
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('everyFormThatStoresAKey')]
    public function test_each_form_stores_a_key_only_for_somebody_who_proved_who_they_are_and_waits_when_the_shop_says_so(string $address, array $sent): void
    {
        $this->whatTheseFormsFindWhenTheyAreOpened();
        $this->askForThePasswordAgain();
        $asker = $this->anotherMaster();
        $before = $this->everythingAKeyIsKeptIn();
        $save = fn (array $typed) => $this->signedInAs($asker)->post($address, $sent + $typed);

        $save([]);
        $this->assertSame($before, $this->everythingAKeyIsKeptIn(), 'without the password nothing is stored');
        $save($this->theirPassword());
        $stored = $this->everythingAKeyIsKeptIn();
        $this->assertNotSame($before, $stored, 'with it the key is stored');

        $this->travel(11)->minutes();
        $this->theShopAsksASecondPerson();
        $sent = $this->withAnotherKey(sent: $sent);
        $waiting = $this->everythingAKeyIsKeptIn();
        $save = fn (array $typed) => $this->signedInAs($asker)->post($address, $sent + $typed);

        $save($this->theProofAndTheReason());
        $this->assertSame($waiting, $this->everythingAKeyIsKeptIn(), 'the first attempt stores nothing');
        $this->approvedBy(self::FIRST_ADMIN);
        $this->assertSame($waiting, $this->everythingAKeyIsKeptIn(), 'nor does the approval');
        $save($this->theirPassword());
        $this->assertNotSame($waiting, $this->everythingAKeyIsKeptIn(), 'the change that was approved is made when it is asked for again');
        $this->assertNotNull($this->theLastRequest()->used_at);
    }

    /** The person who decides reads which form it is and which of its fields were filled in. The key itself is nobody's to read. */
    public function test_what_was_typed_is_written_down_nowhere_a_person_can_read(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());

        $request = $this->theLastRequest();
        $this->assertSame(GuardedAction::CredentialChange->workflow(), $request->workflow);
        $this->assertSame('3rd_party_setup', $request->permission, 'whoever may write the key may agree to it');
        $this->assertContains('map_api_key', $request->payload['fields'], 'that the key changes is said');
        $page = (string) $this->signedInAs($this->colleague)->get(route('admin.marketplace.approvals.index'))->assertOk()->getContent();
        $this->assertStringContainsString($request->reference, $page);

        foreach (['the request' => json_encode($request->getAttributes()), 'the trail' => DB::table('audit_logs')->get()->toJson(), 'the inbox' => $page] as $where => $written) {
            $this->assertStringNotContainsString(self::NEW_KEY, (string) $written, "{$where} says what the key is");
        }
    }

    /** A short key can be guessed by hashing guesses. The fingerprint is made with a key of the application, so a copy of the table is worth nothing. */
    public function test_the_fingerprint_can_be_made_only_by_whoever_holds_the_key_of_the_application(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());
        $made = $this->theLastRequest()->live_key;

        config()->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $this->makeTheChange($this->theirReason());

        $this->assertSame(2, $this->howManyRequests(), 'the same change of the same person, with another application key');
        $this->assertNotSame($made, $this->theLastRequest()->live_key);
    }

    /** What a file holds is part of the change, and so is what it is called: another file under the same name is another change. */
    public function test_a_file_is_what_it_holds(): void
    {
        $this->whatTheseFormsFindWhenTheyAreOpened();
        $this->theShopAsksASecondPerson();
        $sign = fn (string $holds) => $this->signedInAs(self::INTEGRATIONS_ADMIN)->post('/admin/third-party/social-login/update-apple/apple', [
            'client_id' => 'shop', 'service_file' => UploadedFile::fake()->createWithContent('AuthKey.p8', $holds),
        ] + $this->theirReason());

        $sign('one key');
        $sign('one key');
        $this->assertSame(1, $this->howManyRequests(), 'the same file sent again is the same change');

        $sign('another key');
        $this->assertSame(2, $this->howManyRequests());
        $this->assertStringNotContainsString('one key', DB::table('approval_requests')->get()->toJson());
    }

    /** @return array<string, mixed> */
    private static function anAccountAtAMarketplace(string $name, string $secret): array
    {
        return [
            'channel' => 'trendyol', 'name' => $name, 'environment' => 'production', 'external_account_id' => '5550001', 'currency' => 'SAR',
            'settings' => ['storefront_code' => 'SA', 'integration_name' => 'Shop', 'accept_language' => 'ar', 'torod_reference_field' => 'order_number', 'carrier_codes' => ''],
            'secrets' => ['api_key' => 'the-public-half', 'api_secret' => $secret],
        ];
    }

    /**
     * The same form with another key in it.
     *
     * @param array<string, mixed> $sent
     * @return array<string, mixed>
     */
    private function withAnotherKey(array $sent): array
    {
        $other = json_decode(str_replace(self::NEW_KEY, 'the-key-after-that-one', json_encode($sent, JSON_THROW_ON_ERROR)), true);

        return isset($other['external_account_id']) ? ['external_account_id' => '5550002'] + $other : $other;
    }

    private function theMapFormSaves(string $key, array $typed): string
    {
        return $this->toldBy($this->signedInAs(self::INTEGRATIONS_ADMIN)->post('/admin/third-party/map-api', ['map_api_key' => $key, 'status' => 1] + $typed));
    }

    private function theKeyOfTheMaps(): string
    {
        return (string) DB::table('business_settings')->where('type', 'map_api_key')->value('value');
    }

    /** The rows an installation holds before anybody opens these screens, which some of the forms change and never add. */
    private function whatTheseFormsFindWhenTheyAreOpened(): void
    {
        foreach (['social_login' => 'google', 'apple_login' => 'apple'] as $setting => $medium) {
            DB::table('business_settings')->insert([
                'type' => $setting, 'value' => json_encode([['login_medium' => $medium, 'client_id' => '', 'client_secret' => '', 'status' => 1, 'service_file' => '']]),
            ]);
        }
        DB::table('business_settings')->insert([['type' => 'mail_config', 'value' => json_encode(['status' => 0])], ['type' => 'mail_config_sendgrid', 'value' => json_encode(['status' => 0])]]);
        $this->trendyolAccount();
        cache()->flush();
    }

    /** @return array<string, list<array<string, mixed>>> every table these forms keep a key in, without the clock */
    private function everythingAKeyIsKeptIn(): array
    {
        $kept = [];
        foreach (['business_settings', 'integration_settings', (new SalesChannelAccount())->getTable()] as $table) {
            $kept[$table] = DB::table($table)->orderBy('id')->get()
                ->map(static fn (object $row): array => array_diff_key((array) $row, ['created_at' => true, 'updated_at' => true]))
                ->reject(static fn (array $row): bool => ($row['type'] ?? null) === self::POLICY)->values()->all();
        }

        return $kept;
    }
}
