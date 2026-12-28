<?php

namespace Tests\Feature\Security;

use AddVacationStartAndVacationEndAndVacationNotColumnToShopsTable;
use App\Events\MaintenanceModeNotificationEvent;
use App\Services\Approvals\GuardedAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * G-14, "a critical admin action (... store switch ...) asks for step-up or a typed reason and, by policy, a second approver": what opens and
 * closes the shop as a whole.
 *
 * The change of the storyline is the maintenance mode, saved by its own form. Closing the shop of the platform itself and its vacation are driven
 * below, and the steps of one country's storefront in `Tests\Feature\Storefront\AStorefrontStepWaitsForASecondPersonTest`.
 */
class AStoreSwitchWaitsForASecondPersonTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use TellsHowACriticalChangeWaits;

    private const FIRST_ADMIN = 1;

    private const POLICY = 'second_approver_for_store_switches';

    private const MAINTENANCE = '/admin/business-settings/maintenance-mode';

    private int $asker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openThePanel();
        $this->buildAuditLogTable();
        $this->giveAShopItsClosingAndItsVacation();
        DB::table('business_settings')->insert(['type' => 'business_mode', 'value' => 'multi']);
        Event::fake([MaintenanceModeNotificationEvent::class]);
        $this->asker = $this->anotherMaster();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->theMaintenanceFormSaves(sent: ['maintenance_mode' => 1, 'user_website' => 1, 'maintenance_duration' => 'until_change'], typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->theMaintenanceFormSaves(
            sent: ['maintenance_mode' => 1, 'user_website' => 1, 'vendor_panel' => 1, 'maintenance_duration' => 'until_change'],
            typed: $typed,
        );
    }

    protected function theChangeIsMade(): bool
    {
        return $this->closed(what: 'user_website') && !$this->closed(what: 'vendor_panel');
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->closed(what: 'vendor_panel');
    }

    protected function undoTheChange(): void
    {
        DB::table('business_settings')->where('type', 'like', 'maintenance_%')->delete();
        cache()->flush();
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

    /** @return array<string, array{0: string, 1: array<string, mixed>}> the address of each switch, and what its form sends to throw it */
    public static function everySwitchOfTheShop(): array
    {
        return [
            'closing for maintenance' => [self::MAINTENANCE, ['maintenance_mode' => 1, 'user_app' => 1, 'maintenance_duration' => 'until_change', 'maintenance_message' => 'Back soon']],
            'closing the shop of the platform' => ['/admin/business-settings/inhouse-shop-temporary-close', []],
            'its vacation' => ['/admin/business-settings/vacation-update', ['status' => 1, 'vacation_duration_type' => 'until_change', 'vacation_note' => 'Back on Sunday']],
        ];
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('everySwitchOfTheShop')]
    public function test_every_switch_asks_who_is_asking_and_waits_when_the_shop_says_so(string $address, array $sent): void
    {
        $this->askForThePasswordAgain();
        $throw = fn (array $typed) => $this->signedInAs($this->asker)->post($address, $sent + $typed, ['X-Requested-With' => 'XMLHttpRequest']);
        $open = $this->everythingThatClosesTheShop();

        $throw([])->assertForbidden()->assertJsonPath('code', 'step_up_required');
        $this->assertSame($open, $this->everythingThatClosesTheShop(), 'without the password the shop is as it was');

        $this->theShopAsksASecondPerson();
        $throw($this->theProofAndTheReason())->assertForbidden()->assertJsonPath('code', 'second_approver_required');
        $this->assertSame($open, $this->everythingThatClosesTheShop(), 'nor does the first attempt close it');

        $this->approvedBy(self::FIRST_ADMIN);
        $throw($this->theirPassword());
        $this->assertNotSame($open, $this->everythingThatClosesTheShop(), 'the switch that was approved is thrown when it is asked for again');
        $this->assertNotNull($this->theLastRequest()->used_at);
    }

    /** With nothing but the password asked, which is what a shop that has no second person can still switch on. */
    #[DataProvider('everySwitchOfTheShop')]
    public function test_with_the_password_alone_every_switch_is_thrown(string $address, array $sent): void
    {
        $this->askForThePasswordAgain();
        $open = $this->everythingThatClosesTheShop();

        $this->signedInAs($this->asker)->post($address, $sent + $this->theirPassword());

        $this->assertNotSame($open, $this->everythingThatClosesTheShop());
        $this->assertSame(0, $this->howManyRequests());
    }

    /**
     * "For a day" is a length and not two dates: the page writes the dates itself, counted from the moment it is opened, so the attempt after an
     * approval carries later ones than the attempt before it. Dates somebody chose are the change.
     */
    public function test_for_a_day_is_the_same_change_an_hour_later_and_a_chosen_period_is_not(): void
    {
        $this->theShopAsksASecondPerson();
        $forADay = fn (): array => [
            'maintenance_mode' => 1, 'user_website' => 1, 'maintenance_duration' => 'one_day',
            'start_date' => now()->format('Y-m-d\TH:i:s'), 'end_date' => now()->addDay()->format('Y-m-d\TH:i:s'),
        ];

        $this->theMaintenanceFormSaves(sent: $forADay(), typed: $this->theirReason());
        $this->approvedBy(self::FIRST_ADMIN);
        $this->travel(1)->hours();
        $this->theMaintenanceFormSaves(sent: $forADay(), typed: []);
        $this->assertTrue($this->closed(what: 'user_website'), 'it is still "for a day"');
        $this->undoTheChange();

        $chosen = ['maintenance_duration' => 'customize'] + $forADay();
        $this->theMaintenanceFormSaves(sent: $chosen, typed: $this->theirReason());
        $this->approvedBy(self::FIRST_ADMIN);
        $this->theMaintenanceFormSaves(sent: ['end_date' => now()->addDays(9)->format('Y-m-d\TH:i:s')] + $chosen, typed: $this->theirReason());
        $this->assertFalse($this->closed(what: 'user_website'), 'a period of nine days is not the period that was approved');
    }

    public function test_the_request_says_which_way_the_switch_was_thrown_and_what_it_closes(): void
    {
        $this->theShopAsksASecondPerson();

        $this->makeTheChange($this->theirReason());
        $closing = $this->theLastRequest();
        $this->assertSame(GuardedAction::StoreSwitch->workflow(), $closing->workflow);
        $this->assertTrue($closing->payload['shown']['maintenance_mode']);
        $this->assertSame('1', $closing->payload['shown']['user_website']);
        $this->assertNull($closing->country, 'the maintenance mode closes the whole platform, so it belongs to no one market');

        // The switch that is off sends nothing: that it is off is what the person who decides has to read.
        $this->theMaintenanceFormSaves(sent: ['maintenance_duration' => 'until_change'], typed: $this->theirReason());
        $opening = $this->theLastRequest();
        $this->assertNotSame($closing->id, $opening->id);
        $this->assertFalse($opening->payload['shown']['maintenance_mode']);
    }

    /** A switch says what it does to the shop: "off" on a screen that closes it could be read as either. */
    public function test_the_switches_of_the_platforms_own_shop_say_what_becomes_of_it(): void
    {
        $this->theShopAsksASecondPerson();
        $sends = fn (string $address, array $sent) => $this->signedInAs($this->asker)->post($address, $sent + $this->theirReason());

        $sends('/admin/business-settings/inhouse-shop-temporary-close', []);
        $this->assertSame(['the_in_house_shop_is_open' => false], $this->theLastRequest()->payload['shown'], 'the box that is not ticked closes the shop');
        $this->assertStringContainsString(
            '<dt>' . translate('the_in_house_shop_is_open') . '</dt><dd><bdi>' . translate('off') . '</bdi></dd>',
            $this->signedInAs(self::FIRST_ADMIN)->get(route('admin.marketplace.approvals.index'))->assertOk()->getContent(),
        );

        $sends('/admin/business-settings/inhouse-shop-temporary-close', ['status' => 1]);
        $this->assertSame(['the_in_house_shop_is_open' => true], $this->theLastRequest()->payload['shown']);

        $sends('/admin/business-settings/vacation-update', ['status' => 1, 'vacation_duration_type' => 'until_change']);
        $this->assertSame(['vacation_mode' => true, 'vacation_duration_type' => 'until_change'], $this->theLastRequest()->payload['shown']);
    }

    /** A switch is on or off. A word that a controller could take for one and the inbox for the other is a change nobody could be asked about. */
    #[DataProvider('everySwitchAndItsField')]
    public function test_a_switch_that_is_neither_on_nor_off_goes_no_further(string $address, string $field): void
    {
        $this->theShopAsksASecondPerson();
        $this->theShopSets('second_approver_for_role_changes', 1);
        $before = [$this->everythingThatClosesTheShop(), DB::table('admins')->pluck('status', 'id')->all(), DB::table('admin_roles')->pluck('status', 'id')->all()];

        foreach (['2', 'on', '00', ['1']] as $neither) {
            $this->signedInAs($this->asker)->post($address, ['id' => 3, 'user_website' => 1, $field => $neither] + $this->theirReason())->assertUnprocessable();
        }

        $this->assertSame(0, $this->howManyRequests());
        $this->assertSame($before, [$this->everythingThatClosesTheShop(), DB::table('admins')->pluck('status', 'id')->all(), DB::table('admin_roles')->pluck('status', 'id')->all()]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function everySwitchAndItsField(): array
    {
        return [
            'maintenance' => [self::MAINTENANCE, 'maintenance_mode'],
            'the shop of the platform' => ['/admin/business-settings/inhouse-shop-temporary-close', 'status'],
            'its vacation' => ['/admin/business-settings/vacation-update', 'status'],
            'the account of an employee' => ['/admin/employee/status', 'status'],
            'a role' => ['/admin/custom-role/employee-role-status', 'status'],
        ];
    }

    /**
     * By the two migrations that shipped them, which put them beside the picture every installation's shop has. The first is a named class of the
     * global namespace, so its file is read once.
     */
    private function giveAShopItsClosingAndItsVacation(): void
    {
        Schema::table('shops', static fn (Blueprint $shops) => $shops->string('image')->nullable());
        require_once database_path('migrations/2023_02_08_143314_add_vacation_start_and_vacation_end_and_vacation_not_column_to_shops_table.php');
        (new AddVacationStartAndVacationEndAndVacationNotColumnToShopsTable())->up();
        (require database_path('migrations/2025_05_25_143452_modify_vacation_column_in_shops_table.php'))->up();
    }

    /** @param array<string, mixed> $sent */
    private function theMaintenanceFormSaves(array $sent, array $typed): string
    {
        return $this->toldBy($this->signedInAs($this->asker)->post(self::MAINTENANCE, $sent + $typed));
    }

    private function closed(string $what): bool
    {
        $settings = DB::table('business_settings')->whereIn('type', ['maintenance_mode', 'maintenance_system_setup'])->pluck('value', 'type');

        return (int) ($settings['maintenance_mode'] ?? 0) === 1 && (int) (json_decode($settings['maintenance_system_setup'] ?? '[]', true)[$what] ?? 0) === 1;
    }

    /** @return array<string, mixed> */
    private function everythingThatClosesTheShop(): array
    {
        $settings = DB::table('business_settings')
            ->where(static fn ($query) => $query->where('type', 'like', 'maintenance_%')->orWhereIn('type', ['temporary_close', 'vacation_add']))
            ->orderBy('type')->pluck('value', 'type')->all();

        return ['settings' => $settings, 'shop' => (array) DB::table('shops')->where('author_type', 'admin')->first(['temporary_close', 'vacation_status', 'vacation_note'])];
    }
}
