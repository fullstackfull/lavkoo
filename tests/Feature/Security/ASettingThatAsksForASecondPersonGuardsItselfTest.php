<?php

namespace Tests\Feature\Security;

use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\SecondApprover;
use App\Services\Approvals\SecondApproverRelease;
use App\Services\Approvals\SecondApproverSettings;
use App\Services\Platform\Policy;
use App\Services\Platform\PolicyRegistry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * A setting that asks for a second person is changed like what it guards: with the password, a typed reason and, while it is on, a second
 * person (g:297). A control that the one person it holds can switch off is not a control.
 *
 * The storyline is told on the policy page, where the amount of a refund in riyals is moved from a hundred to five thousand. The three doors of
 * these settings are the policy page, the payment terms and the switch of the settlements page.
 */
class ASettingThatAsksForASecondPersonGuardsItselfTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;
    use TellsHowACriticalChangeWaits;

    private const AMOUNT_IN_RIYALS = 'second_approver_refund_amount_sar';

    private const PAYOUT_AMOUNT = 'payout_dual_control_amount';

    private const MAKER_CHECKER = 'settlement_maker_checker';

    /** One role that holds both the policy page and the settlements page, and two employees who hold it. */
    private const SETTINGS_ROLE = 8;

    private const THE_ONE_WHO_ASKS = 80;

    private const THEIR_COLLEAGUE = 81;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openThePanel();
        DB::table('admin_roles')->insert([
            'id' => self::SETTINGS_ROLE, 'name' => 'Settings', 'module_access' => json_encode(['system_settings', 'marketplace']), 'status' => 1,
        ]);
        foreach ([self::THE_ONE_WHO_ASKS => 'Settings admin', self::THEIR_COLLEAGUE => 'Another settings admin'] as $id => $name) {
            DB::table('admins')->insert([
                'id' => $id, 'name' => $name, 'email' => "settings-{$id}@example.test", 'admin_role_id' => self::SETTINGS_ROLE, 'status' => 1,
                'password' => bcrypt(self::PANEL_PASSWORD),
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the change the storyline is told of ------------------------------------------------------------------------------

    protected function makeTheChange(array $typed): string
    {
        return $this->thePolicyPageSaves(changes: [self::AMOUNT_IN_RIYALS => 5000], typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->thePolicyPageSaves(changes: [self::AMOUNT_IN_RIYALS => 9000], typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->storedAs(self::AMOUNT_IN_RIYALS) === 5000.0;
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->storedAs(self::AMOUNT_IN_RIYALS) === 9000.0;
    }

    protected function undoTheChange(): void
    {
        $this->theShopSets(self::AMOUNT_IN_RIYALS, 100);
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::AMOUNT_IN_RIYALS, 100);
    }

    protected function theOneWhoAsks(): int
    {
        return self::THE_ONE_WHO_ASKS;
    }

    protected function theSecondPerson(): int
    {
        return self::THEIR_COLLEAGUE;
    }

    /** The page is told apart from the setting: every other policy is saved as it always was, and nothing of the approvals is read for it. */
    public function test_with_everything_off_it_is_made_as_it_always_was_and_no_approval_is_read(): void
    {
        $statements = $this->statementsOf(fn (): string => $this->thePolicyPageSaves(changes: [], typed: [], group: 'platform'));

        $this->assertNoApprovalWasRead(statements: $statements);
        $this->assertSame(0, $this->howManyRequests());

        $this->makeTheChange([]);
        $this->assertTrue($this->theChangeIsMade(), 'and a shop where another administrator could agree sets the first amount by itself');
        $this->assertSame(0, $this->howManyRequests());
    }

    // ---- what can be set, and that nothing is -----------------------------------------------------------------------------

    /** What is large is asked in the money of each market, so a market that joins with a currency of its own needs an amount of its own. */
    public function test_every_currency_a_market_sells_in_has_an_amount_of_its_own_and_none_is_set(): void
    {
        $currencies = array_unique(array_column((array) config('gcc.storefronts.countries'), 'currency'));
        $this->assertCount(6, $currencies);

        foreach ($currencies as $currency) {
            $this->theShopSets('second_approver_refund_amount_' . strtolower($currency), 12.345);

            foreach ($currencies as $other) {
                $this->assertSame($other === $currency ? 12.345 : 0.0, app(SecondApprover::class)->refundAmount(currency: $other), "{$currency} is set, {$other} is read");
            }
            $this->theShopSets('second_approver_refund_amount_' . strtolower($currency), '');
        }
    }

    public function test_as_shipped_nothing_asks_for_a_second_person(): void
    {
        $shipped = array_map(static fn (string $setting): float => (float) PolicyRegistry::definition($setting)['default'], array_keys(self::everySettingThatAsks()));

        $this->assertSame([0.0], array_values(array_unique($shipped)));
        $this->assertFalse(app(SecondApproverSettings::class)->anyIsOn());
        foreach (GuardedAction::cases() as $action) {
            $this->assertFalse(app(SecondApprover::class)->mayAskFor(action: $action), "{$action->value} asks for nobody until the shop says so");
        }
    }

    // ---- each of them, at each of its doors --------------------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function everySettingThatAsks(): array
    {
        $settings = [...PolicyRegistry::keysIn('second_approver'), self::PAYOUT_AMOUNT];

        return array_combine($settings, array_map(static fn (string $setting): array => [$setting], $settings));
    }

    #[DataProvider('everySettingThatAsks')]
    public function test_each_setting_that_is_on_is_switched_off_by_two_people(string $setting): void
    {
        $this->askForThePasswordAgain();
        $this->theShopSets($setting, 1);
        $group = PolicyRegistry::definition($setting)['group'];
        $switchItOff = fn (array $typed): string => $this->thePolicyPageSaves(changes: [$setting => 0], typed: $typed, group: $group);

        $switchItOff([]);
        $this->assertSame(1.0, $this->storedAs($setting), 'not without the password');

        $switchItOff($this->theirPassword());
        $this->assertSame([1.0, 0], [$this->storedAs($setting), $this->howManyRequests()], 'not without a reason either');

        $switchItOff($this->theirPassword() + $this->theirReason());
        $this->assertSame([1.0, 1], [$this->storedAs($setting), $this->howManyRequests()], 'and with both it waits for a second person');

        $this->approvedBy($this->theSecondPerson());
        $switchItOff($this->theirPassword());
        $this->assertSame(0.0, $this->storedAs($setting));
    }

    /** The payment terms stand on the settlements page as well, and that door asks what the policy page asks. */
    public function test_the_payout_amount_waits_on_the_settlements_page_too_and_the_other_terms_do_not(): void
    {
        $this->theShopSets(self::PAYOUT_AMOUNT, 1000);

        $this->theTermsAre(changes: ['payout_holding_days' => 7], typed: []);
        $this->assertSame(7.0, $this->storedAs('payout_holding_days'), 'a term that asks nobody is saved as it always was');

        $this->theTermsAre(changes: ['payout_holding_days' => 9, self::PAYOUT_AMOUNT => 0], typed: $this->theirReason());
        $this->assertSame([7.0, 1000.0], [$this->storedAs('payout_holding_days'), $this->storedAs(self::PAYOUT_AMOUNT)], 'nothing on the form is saved while one line of it waits');

        $this->approvedBy($this->theSecondPerson());
        $this->theTermsAre(changes: ['payout_holding_days' => 9, self::PAYOUT_AMOUNT => 0], typed: []);
        $this->assertSame([9.0, 0.0], [$this->storedAs('payout_holding_days'), $this->storedAs(self::PAYOUT_AMOUNT)], 'and what was approved is the whole form');
    }

    public function test_the_separation_of_duties_is_switched_on_by_one_person_and_off_by_two(): void
    {
        $this->askForThePasswordAgain();

        $this->theSeparationOfDutiesBecomes(on: true, typed: []);
        $this->assertSame(0.0, $this->storedAs(self::MAKER_CHECKER), 'the password first');
        $this->theSeparationOfDutiesBecomes(on: true, typed: $this->theirPassword());
        $this->assertSame([1.0, 0], [$this->storedAs(self::MAKER_CHECKER), $this->howManyRequests()]);

        $this->theSeparationOfDutiesBecomes(on: false, typed: $this->theirPassword() + $this->theirReason());
        $this->assertSame([1.0, 1], [$this->storedAs(self::MAKER_CHECKER), $this->howManyRequests()]);

        $this->approvedBy($this->theOneWhoAsks());
        $this->theSeparationOfDutiesBecomes(on: false, typed: $this->theirPassword());
        $this->assertSame(1.0, $this->storedAs(self::MAKER_CHECKER), 'one person is not two');

        $this->approvedBy($this->theSecondPerson());
        $this->theSeparationOfDutiesBecomes(on: false, typed: $this->theirPassword());
        $this->assertSame(0.0, $this->storedAs(self::MAKER_CHECKER));
    }

    // ---- which way it is moved, and where it cannot be switched on ----------------------------------------------------------

    /** Lower or higher, which of the two is the weaker setting is a question for a person: any change of one that is on waits. */
    public function test_an_amount_that_is_lowered_waits_like_one_that_is_raised(): void
    {
        $this->theShopAsksASecondPerson();

        $this->thePolicyPageSaves(changes: [self::AMOUNT_IN_RIYALS => 50], typed: $this->theirReason());

        $this->assertSame(100.0, $this->storedAs(self::AMOUNT_IN_RIYALS));
        $this->assertSame(1, $this->howManyRequests());
    }

    /** Saving the page as it stands changes nothing, and nobody is asked about nothing. */
    public function test_a_page_saved_as_it_stands_asks_nobody(): void
    {
        $this->theShopAsksASecondPerson();

        $this->thePolicyPageSaves(changes: [], typed: []);

        $this->assertSame(0, $this->howManyRequests());
        $this->assertSame(100.0, $this->storedAs(self::AMOUNT_IN_RIYALS));
    }

    /** A shop with one administrator would have locked itself out of its own settings, so it is told so and the setting stays off. */
    public function test_a_shop_with_nobody_else_to_ask_cannot_switch_one_on(): void
    {
        DB::table('admins')->where('id', '!=', self::THE_ONE_WHO_ASKS)->delete();
        $sentence = translate('no_other_administrator_could_approve_so_this_setting_stays_off');

        $this->assertStringContainsString($sentence, $this->makeTheChange([]));
        $this->assertStringContainsString($sentence, $this->theSeparationOfDutiesBecomes(on: true, typed: []));

        $this->assertSame([0.0, 0.0], [$this->storedAs(self::AMOUNT_IN_RIYALS), $this->storedAs(self::MAKER_CHECKER)]);
    }

    /** Somebody who could open the page and was switched off cannot answer, and neither can an employee without its module. */
    public function test_a_closed_account_and_another_module_are_nobody_to_ask(): void
    {
        DB::table('admins')->whereNotIn('id', [2, self::THE_ONE_WHO_ASKS, self::THEIR_COLLEAGUE])->delete();
        DB::table('admins')->where('id', self::THEIR_COLLEAGUE)->update(['status' => 0]);

        $this->makeTheChange([]);

        $this->assertSame(0.0, $this->storedAs(self::AMOUNT_IN_RIYALS));
    }

    public function test_where_the_approval_tables_are_missing_none_is_switched_on(): void
    {
        $this->dropTheApprovalTables();

        $told = $this->makeTheChange([]);

        $this->assertSame(0.0, $this->storedAs(self::AMOUNT_IN_RIYALS), 'it would promise what this shop cannot keep');
        $this->assertStringContainsString(translate('a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations'), $told);
    }

    // ---- where one administrator is left ------------------------------------------------------------------------------------

    /**
     * A setting may be on in a shop that has nobody left to agree: the others are gone, or it was stored before it asked anybody. No request is
     * opened that nobody could answer. The panel names the command, and the command it names switches the setting off.
     */
    #[DataProvider('everySettingThatAsks')]
    public function test_a_lone_administrator_is_told_the_command_and_the_command_switches_it_off(string $setting): void
    {
        $this->buildAuditLogTable();
        $this->theShopSets($setting, 1);
        $this->theOthersLeave();

        $told = $this->thePolicyPageSaves(changes: [$setting => 0], typed: $this->theirReason(), group: PolicyRegistry::definition($setting)['group']);

        $command = SecondApproverRelease::COMMAND . " {$setting} --asked-by=" . self::THE_ONE_WHO_ASKS . ' --reason=';
        $this->assertStringContainsString('php artisan ' . $command, $told);
        $this->assertSame([1.0, 0], [$this->storedAs($setting), $this->howManyRequests()], 'nothing is changed and nobody is asked for an answer nobody can give');

        $this->assertSame(0, Artisan::call($command . 'nobody-is-left'));
        $this->assertSame(0.0, $this->storedAs($setting));
        $this->assertTrue($this->aFreshReadSaysItIsOff($setting), 'and the shop reads it as off from then on');
    }

    /** The migrations would help nobody who is alone, and the way out needs none of their tables. */
    public function test_where_the_approval_tables_are_missing_as_well_the_way_out_is_the_same(): void
    {
        $this->buildAuditLogTable();
        $this->theShopAsksASecondPerson();
        $this->theOthersLeave();
        $this->dropTheApprovalTables();

        $told = $this->thePolicyPageSaves(changes: [self::AMOUNT_IN_RIYALS => 0], typed: $this->theirReason());

        $this->assertStringContainsString(SecondApproverRelease::COMMAND . ' ' . self::AMOUNT_IN_RIYALS, $told);
        $this->assertSame(0, $this->theServerSwitchesOff(self::AMOUNT_IN_RIYALS));
        $this->assertSame(0.0, $this->storedAs(self::AMOUNT_IN_RIYALS));
    }

    public function test_the_separation_of_duties_has_the_same_way_out(): void
    {
        $this->buildAuditLogTable();
        $this->theShopSets(self::MAKER_CHECKER, 1);
        $this->theOthersLeave();

        $told = $this->theSeparationOfDutiesBecomes(on: false, typed: $this->theirReason());
        $this->assertStringContainsString(SecondApproverRelease::COMMAND . ' ' . self::MAKER_CHECKER, $told);
        $this->assertSame([1.0, 0], [$this->storedAs(self::MAKER_CHECKER), $this->howManyRequests()]);

        $this->assertSame(0, $this->theServerSwitchesOff(self::MAKER_CHECKER));
        $this->assertSame(0.0, $this->storedAs(self::MAKER_CHECKER));
    }

    public function test_who_asked_for_it_and_why_is_on_the_trail_and_without_that_line_it_stays_on(): void
    {
        $this->theShopAsksASecondPerson();
        $this->theOthersLeave();

        $this->assertSame(1, $this->theServerSwitchesOff(self::AMOUNT_IN_RIYALS), 'a shop whose trail cannot be written keeps the setting');
        $this->assertSame(100.0, $this->storedAs(self::AMOUNT_IN_RIYALS));

        $this->buildAuditLogTable();
        $this->assertSame(0, $this->theServerSwitchesOff(self::AMOUNT_IN_RIYALS));

        $line = DB::table('audit_logs')->where('action', 'second_approver.switched_off_on_the_server')->sole();
        $said = json_decode($line->context, true);
        $this->assertSame([self::THE_ONE_WHO_ASKS, 'Settings admin', self::WHY], [$said['asked_by'], $said['asked_by_name'], $said['reason']]);
        $this->assertEquals([[self::AMOUNT_IN_RIYALS => 100], [self::AMOUNT_IN_RIYALS => 0]], [json_decode($line->before, true), json_decode($line->after, true)]);
    }

    /** The server is the way out of a shop with nobody to ask, and never a way past somebody who could be asked. */
    public function test_while_somebody_could_approve_it_in_the_panel_the_server_does_not_switch_it_off(): void
    {
        $this->buildAuditLogTable();
        $this->theShopAsksASecondPerson();
        $this->theShopSets(self::PAYOUT_AMOUNT, 1000);

        $this->assertSame(1, $this->theServerSwitchesOff(self::AMOUNT_IN_RIYALS));
        $this->assertStringContainsString('admin/settings/policies/{group}', Artisan::output());

        // Somebody who may answer on one of the two pages of the payment terms is somebody who can be asked.
        DB::table('admins')->whereNotIn('id', [self::THE_ONE_WHO_ASKS, self::THEIR_COLLEAGUE])->delete();
        DB::table('admin_roles')->insert(['id' => 9, 'name' => 'Marketplace', 'module_access' => json_encode(['marketplace']), 'status' => 1]);
        DB::table('admins')->where('id', self::THEIR_COLLEAGUE)->update(['admin_role_id' => 9]);
        $this->assertSame(1, $this->theServerSwitchesOff(self::PAYOUT_AMOUNT));
        $this->assertStringContainsString('admin/marketplace/settlements/terms', Artisan::output());

        $this->assertSame([100.0, 1000.0], [$this->storedAs(self::AMOUNT_IN_RIYALS), $this->storedAs(self::PAYOUT_AMOUNT)]);
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    /** @param array<string, string> $said */
    #[DataProvider('commandsThatSwitchNothingOff')]
    public function test_the_command_says_why_it_switches_nothing_off(array $said, string $why): void
    {
        $this->buildAuditLogTable();
        $this->theShopAsksASecondPerson();
        $this->theOthersLeave();
        DB::table('admin_roles')->insert(['id' => 9, 'name' => 'Orders', 'module_access' => json_encode(['orders']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => 82, 'name' => 'Orders admin', 'email' => 'orders@example.test', 'admin_role_id' => 9, 'status' => 1],
            ['id' => 83, 'name' => 'Closed', 'email' => 'closed@example.test', 'admin_role_id' => self::SETTINGS_ROLE, 'status' => 0],
        ]);

        $complete = ['setting' => self::AMOUNT_IN_RIYALS, '--asked-by' => (string) self::THE_ONE_WHO_ASKS, '--reason' => self::WHY];
        $this->assertSame(1, Artisan::call(SecondApproverRelease::COMMAND, $said + $complete));

        $this->assertStringContainsString($why, Artisan::output());
        $this->assertSame(100.0, $this->storedAs(self::AMOUNT_IN_RIYALS));
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> */
    public static function commandsThatSwitchNothingOff(): array
    {
        return [
            'nobody asked' => [['--asked-by' => ''], '--asked-by must be the id of an administrator'],
            'somebody who is no administrator' => [['--asked-by' => '999'], '--asked-by must be the id of an administrator'],
            'an account that is closed' => [['--asked-by' => '83'], '--asked-by must be the id of an administrator'],
            'somebody who does not manage the setting' => [['--asked-by' => '82'], 'does not manage this setting'],
            'no reason' => [['--reason' => '  '], '--reason is kept on the audit trail'],
            'a setting that is off' => [['setting' => 'second_approver_for_credentials'], 'is off already'],
            'a setting that asks for nobody' => [['setting' => 'payout_holding_days'], 'does not ask for a second person'],
        ];
    }

    /** An answer that was given is an answer: it lets its one change through though whoever gave it has left since. */
    public function test_a_change_that_was_approved_goes_through_though_the_second_person_has_left_since(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());
        $this->approvedBy($this->theSecondPerson());
        $this->theOthersLeave();

        $this->makeTheChange([]);

        $this->assertTrue($this->theChangeIsMade());
    }

    // ---- what the second person is told ------------------------------------------------------------------------------------

    public function test_the_second_person_is_told_which_setting_and_from_what_to_what(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());

        $page = $this->signedInAs($this->theSecondPerson())->get(route('admin.marketplace.approvals.index'))->assertOk()->getContent();

        foreach ([translate('refund_amount_from_which_a_second_person_approves_sar'), '100', '5000', self::WHY] as $said) {
            $this->assertStringContainsString($said, $page);
        }
        $this->assertSame('system_settings', $this->theLastRequest()->permission);
    }

    /**
     * A form is approved as a whole, so the second person reads every line of it that would change: also the ones that ask nobody by themselves.
     *
     * @param array{0: string, 1?: array<string, string>} $door
     */
    #[DataProvider('theTwoDoorsOfThePaymentTerms')]
    public function test_the_second_person_is_told_every_line_the_form_would_change(array $door): void
    {
        $this->theShopSets(self::PAYOUT_AMOUNT, 5000);
        $changes = [self::PAYOUT_AMOUNT => 4000, 'payout_bank_change_freeze_hours' => 0];
        $theFormSaves = fn (array $typed): string => $this->saves(route: route(...$door), group: 'finance', changes: $changes, typed: $typed);

        $theFormSaves($this->theirReason());

        $markup = $this->signedInAs($this->theSecondPerson())->get(route('admin.marketplace.approvals.index'))->assertOk()->getContent();
        $page = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $markup))));
        $this->assertStringContainsString(translate('payout_amount_above_which_a_second_approver_is_required') . ' 5000 4000', $page, 'what it is, then what it would be');
        $this->assertStringContainsString(translate('hours_payouts_are_frozen_after_a_seller_changes_their_bank_details') . ' 24 0', $page);
        $this->assertStringNotContainsString(translate('days_an_earning_is_held_before_it_becomes_available'), $page, 'a line that stays as it is, is no part of it');

        $this->approvedBy($this->theSecondPerson());
        $theFormSaves([]);
        $this->assertSame([4000.0, '0'], [$this->storedAs(self::PAYOUT_AMOUNT), DB::table('business_settings')->where('type', 'payout_bank_change_freeze_hours')->value('value')]);
    }

    /** @return array<string, array{0: array{0: string, 1?: array<string, string>}}> */
    public static function theTwoDoorsOfThePaymentTerms(): array
    {
        return [
            'the policy page' => [['admin.settings.policies.update', ['group' => 'finance']]],
            'the settlements page' => [['admin.marketplace.settlements.terms']],
        ];
    }

    // ---- what the tests send and read --------------------------------------------------------------------------------------

    /**
     * The page sends the whole group, each value as the screen shows it, so what is saved here is what an operator who changed one line saves.
     *
     * @param array<string, int> $changes
     */
    private function thePolicyPageSaves(array $changes, array $typed, string $group = 'second_approver'): string
    {
        return $this->saves(route: route('admin.settings.policies.update', ['group' => $group]), group: $group, changes: $changes, typed: $typed);
    }

    private function theTermsAre(array $changes, array $typed): string
    {
        return $this->saves(route: route('admin.marketplace.settlements.terms'), group: 'finance', changes: $changes, typed: $typed);
    }

    private function saves(string $route, string $group, array $changes, array $typed): string
    {
        $shown = array_map(static fn (mixed $value): mixed => is_bool($value) ? (int) $value : $value, app()->make(Policy::class)->all($group));

        return $this->toldBy($this->signedInAs($this->theOneWhoAsks())->post($route, $changes + $shown + $typed));
    }

    private function theSeparationOfDutiesBecomes(bool $on, array $typed): string
    {
        return $this->toldBy($this->signedInAs($this->theOneWhoAsks())->post(route('admin.marketplace.settlements.toggle-maker-checker'), ($on ? ['status' => 1] : []) + $typed));
    }

    private function theOthersLeave(): void
    {
        DB::table('admins')->where('id', '!=', self::THE_ONE_WHO_ASKS)->update(['status' => 0]);
    }

    private function theServerSwitchesOff(string $setting): int
    {
        return Artisan::call(SecondApproverRelease::COMMAND, ['setting' => $setting, '--asked-by' => (string) self::THE_ONE_WHO_ASKS, '--reason' => self::WHY]);
    }

    /** Through the settings as every page reads them, cache and all. */
    private function aFreshReadSaysItIsOff(string $setting): bool
    {
        return app()->make(Policy::class)->float($setting) === 0.0;
    }

    private function storedAs(string $setting): float
    {
        return (float) DB::table('business_settings')->where('type', $setting)->value('value');
    }
}
