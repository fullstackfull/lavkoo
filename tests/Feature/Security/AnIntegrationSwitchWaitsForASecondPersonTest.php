<?php

namespace Tests\Feature\Security;

use App\Enums\SalesChannels\ConnectionStatus;
use App\Services\Approvals\GuardedAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * l:333, "integration toggle ... needs dual approval": switching on or off what the shop works through.
 *
 * The change of the storyline forbids a marketplace account to write. Every other switch is driven through the same steps below: the account itself,
 * one of its capabilities, an approval of it, its rehearsal, a payment gateway, the messages and the place files are kept in.
 */
class AnIntegrationSwitchWaitsForASecondPersonTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;
    use TellsHowACriticalChangeWaits;

    private const FIRST_ADMIN = 1;

    private const POLICY = 'second_approver_for_integration_switches';

    private const ACCOUNT = '/admin/sales-channels/accounts/1/';

    private int $asker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        $this->letTheAdministratorsIn();
        $this->buildAuditLogTable();
        $this->theSwitchesAnInstallationHas();
        $this->trendyolAccount()->forceFill(['connection_status' => ConnectionStatus::Ok->value])->save();
        $this->asker = $this->anotherMaster();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->toldBy($this->thrown(address: self::ACCOUNT . 'writes', fields: ['allowed' => 0], typed: $typed));
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->toldBy($this->thrown(address: self::ACCOUNT . 'toggle/disable', fields: [], typed: $typed));
    }

    protected function theChangeIsMade(): bool
    {
        return !(bool) $this->account()->write_enabled;
    }

    protected function theOtherChangeIsMade(): bool
    {
        return !(bool) $this->account()->enabled;
    }

    protected function undoTheChange(): void
    {
        DB::table('sales_channel_accounts')->update(['write_enabled' => 1]);
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::POLICY, 1);
    }

    protected function theOneWhoAsks(): int
    {
        return $this->asker;
    }

    protected function theSecondPerson(): int
    {
        return self::FIRST_ADMIN;
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2?: array<string, mixed>}> the address, what its form sends, and what the second person reads of it */
    public static function everySwitchOfAnIntegration(): array
    {
        $sms = '/admin/zender/toggle';
        $files = '/admin/third-party/storage-connection-settings/update-storage-type';

        return [
            'a marketplace account' => [self::ACCOUNT . 'toggle/disable', []],
            'one thing it may do' => [self::ACCOUNT . 'capabilities/order_import/disable', []],
            'an approval of what it may do' => [self::ACCOUNT . 'approvals/buyer_data_transfer/approve', ['approval_reason' => self::WHY]],
            'its writes' => [self::ACCOUNT . 'writes', ['allowed' => 0], ['writes_on_this_account' => false]],
            'its rehearsal' => [self::ACCOUNT . 'dry-run', ['dry_run' => 1], ['dry_run_mode' => true]],
            'a payment gateway' => ['/admin/third-party/payment-method/payment-status', ['key_name' => 'stripe', 'status' => 1], ['status' => true, 'key_name' => 'stripe']],
            'the messages' => [$sms, ['enabled' => 1], ['enabled' => true]],
            'the place files are kept in' => [$files, ['type' => 's3'], ['files_are_stored_in' => 'public']],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed>|null $read
     */
    #[DataProvider('everySwitchOfAnIntegration')]
    public function test_every_switch_waits(string $address, array $fields, ?array $read = null): void
    {
        $this->askForThePasswordAgain();
        $before = $this->everySwitch();

        $this->thrown(address: $address, fields: $fields, typed: []);
        $this->assertSame($before, $this->everySwitch(), 'without the password nothing is switched');

        $this->theShopAsksASecondPerson();
        $this->thrown(address: $address, fields: $fields, typed: $this->theProofAndTheReason());
        $this->assertSame($before, $this->everySwitch(), 'nor by the first attempt');
        $this->assertSame(GuardedAction::IntegrationSwitch->workflow(), $this->theLastRequest()->workflow);
        $this->assertSame($read, $this->theLastRequest()->payload['shown'] ?? null, 'and the second person reads which way it is switched');

        $this->approvedBy(self::FIRST_ADMIN);
        $this->thrown(address: $address, fields: $fields, typed: $this->theirPassword());
        $this->assertNotSame($before, $this->everySwitch(), 'the switch that was approved is thrown when it is asked for again');
        $this->assertNotNull($this->theLastRequest()->used_at);
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> what the form of a switch refuses, before anybody else is asked */
    public static function whatItsOwnFormRefuses(): array
    {
        return [
            'writes for real that nobody confirmed' => ['dry-run', ['dry_run' => 0]],
            'an approval without a real reason' => ['approvals/buyer_data_transfer/approve', ['approval_reason' => 'ok']],
        ];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('whatItsOwnFormRefuses')]
    public function test_what_its_own_form_refuses_asks_nobody(string $step, array $fields): void
    {
        $this->theShopAsksASecondPerson();

        $this->thrown(address: self::ACCOUNT . $step, fields: $fields, typed: isset($fields['approval_reason']) ? [] : $this->theirReason())->assertSessionHasErrors();

        $this->assertSame(0, $this->howManyRequests());
    }

    public function test_the_request_is_about_the_account_and_belongs_to_its_market(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());

        $request = $this->theLastRequest();
        $this->assertSame('Trendyol KSA', $request->payload['about']);
        $this->assertSame('SA', $request->country);
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, string> $typed
     */
    private function thrown(string $address, array $fields, array $typed): TestResponse
    {
        return $this->signedInAs($this->asker)->post($address, $fields + $typed);
    }

    private function account(): object
    {
        return DB::table('sales_channel_accounts')->sole();
    }

    private function everySwitch(): string
    {
        $account = array_intersect_key((array) $this->account(), array_flip(['enabled', 'write_enabled', 'dry_run', 'capabilities', 'capability_approvals']));

        return json_encode([
            $account, DB::table('addon_settings')->value('is_active'), DB::table('zender_settings')->value('enabled'),
            DB::table('business_settings')->where('type', 'storage_connection_type')->value('value'),
        ], JSON_THROW_ON_ERROR);
    }

    private function theSwitchesAnInstallationHas(): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', static function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('key_name')->nullable();
            $table->longText('live_values')->nullable();
            $table->longText('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('live');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::dropIfExists('zender_settings');
        Schema::create('zender_settings', static function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
        DB::table('addon_settings')->insert([
            'id' => 'stripe-of-the-test', 'key_name' => 'stripe', 'settings_type' => 'payment_config', 'is_active' => 0,
            'live_values' => json_encode(['gateway' => 'stripe', 'mode' => 'live']), 'test_values' => json_encode(['gateway' => 'stripe', 'mode' => 'test']),
        ]);
        DB::table('zender_settings')->insert(['enabled' => 0]);
        DB::table('business_settings')->insert(['type' => 'storage_connection_type', 'value' => 's3']);
        $this->beforeApplicationDestroyed(static function (): void {
            Schema::dropIfExists('addon_settings');
            Schema::dropIfExists('zender_settings');
        });
    }
}
