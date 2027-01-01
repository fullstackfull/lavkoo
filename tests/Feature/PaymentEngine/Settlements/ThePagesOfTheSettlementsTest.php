<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementProfile;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\Enums\ProfileState;
use App\Services\Payments\Settlements\Panel\SettlementsInSight;
use App\Services\Payments\Settlements\SettlementSwitches;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsStaffScopeWorld;

class ThePagesOfTheSettlementsTest extends SettlementTestCase
{
    use BuildsStaffScopeWorld;

    private const EVERYWHERE = 41;

    private const KUWAIT = 42;

    private const ONLY_SEES = 43;

    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        DB::table('admin_roles')->insert([
            ['id' => 40, 'name' => 'Books', 'module_access' => json_encode(['payments_approve_settlements']), 'status' => 1],
            ['id' => 41, 'name' => 'Reader', 'module_access' => json_encode(['payments_see_accounts']), 'status' => 1],
        ]);
        DB::table('admins')->insert([
            ['id' => self::EVERYWHERE, 'name' => 'Second person', 'email' => 'second@example.test', 'admin_role_id' => 40],
            ['id' => self::KUWAIT, 'name' => 'Kuwait hand', 'email' => 'kuwait@example.test', 'admin_role_id' => 40],
            ['id' => self::ONLY_SEES, 'name' => 'Reader', 'email' => 'reader@example.test', 'admin_role_id' => 41],
        ]);
    }

    /** @return array{0: PaymentGatewayAccount, 1: int, 2: int} the account, a payment of the Emirates with a wrong fee, and one of Kuwait */
    private function world(): array
    {
        $account = $this->account();
        $profile = $this->profile($account);
        $own = $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $other = $this->taken($this->attempt($account, 'B', '200', profile: $profile, route: ['market' => 'KW']));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-5', 'ref-A'], [LineKind::Receipt, '200', 'ref-B'], [LineKind::Fee, '-3', 'ref-B']]);
        $this->statements->transfer(self::SOURCE, 'S1', '292', '292');
        $this->look();

        return [$account, $own->id, $other->id];
    }

    public function test_the_list_shows_four_facts_and_leads_to_the_payment_and_back_from_its_statement_and_transfer(): void
    {
        [$account, $own, $other] = $this->world();

        $this->get(route('admin.payment-settlements.index'))->assertOk()->assertSee('The customer paid')->assertSee('The provider transferred')->assertSee('Received at the bank')->assertSee('Odoo has it')
            ->assertSee(route('admin.payment-settlements.show', $own), false)->assertSee(amountWithCode('95', 'AED'));
        $this->get(route('admin.payment-settlements.show', $own))->assertOk()->assertSee('ref-A')->assertSee('S1')->assertSee('PAYOUT-T1')->assertSee('BANK-T1')->assertSee(route('admin.payment-settlements.accounts.show', $account->id), false);
        foreach (['PAYOUT-T1', 'BANK-T1', 'S1'] as $asked) {
            $this->get(route('admin.payment-settlements.index', ['search' => $asked]))->assertOk()->assertSee(route('admin.payment-settlements.show', $own), false)->assertSee(route('admin.payment-settlements.show', $other), false);
        }
        $this->get(route('admin.payment-settlements.index', ['search' => 'ref-A', 'state' => 'differs', 'market' => 'AE', 'gateway' => 'ziina', 'account' => $account->id, 'currency' => 'AED', 'from' => '2026-12-05', 'until' => '2026-12-05', 'company' => 1]))
            ->assertOk()->assertSee(route('admin.payment-settlements.show', $own), false);
        foreach ([['market' => 'KW'], ['gateway' => 'other'], ['account' => 99], ['currency' => 'SAR'], ['from' => '2026-12-06'], ['until' => '2026-12-04'], ['company' => 2], ['state' => 'waiting'], ['of' => 'test']] as $asked) {
            $this->get(route('admin.payment-settlements.index', $asked))->assertOk()->assertDontSee(route('admin.payment-settlements.show', $own), false);
        }
        $this->get(route('admin.payment-settlements.index', ['search' => ['x'], 'from' => 'never', 'state' => 'x']))->assertOk();
    }

    public function test_a_difference_is_explained_by_one_person_and_agreed_to_by_another(): void
    {
        $this->world();
        $row = PaymentSettlementDifference::query()->sole();
        $this->get(route('admin.payment-settlements.differences.index'))->assertOk()->assertSee(amountWithCode('-2', 'AED'));
        $this->post(route('admin.payment-settlements.differences.explain', $row->id), ['reason' => 'tariff_changed', 'note' => 'The new price list'])->assertRedirect();
        $this->post(route('admin.payment-settlements.differences.agree', $row->id))->assertRedirect();
        $this->assertSame(DifferenceState::Explained, $row->fresh()->state);

        $this->actingAs(Admin::findOrFail(self::EVERYWHERE), 'admin');
        $this->get(route('admin.payment-settlements.differences.index'))->assertOk()->assertSee('The new price list');
        $this->post(route('admin.payment-settlements.differences.agree', $row->id))->assertRedirect();
        $this->assertSame([DifferenceState::Agreed, 1, self::EVERYWHERE], [$row->fresh()->state, $row->fresh()->proposed_by, $row->fresh()->approved_by]);
        $this->assertMoney('-2', $row->fresh()->difference);
        $this->get(route('admin.payment-settlements.differences.index', ['show' => 'over']))->assertOk()->assertSee('The new price list');
    }

    public function test_an_employee_of_one_market_meets_nothing_of_another_and_a_reader_decides_nothing(): void
    {
        [$account, $own, $other] = $this->world();
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::KUWAIT, countries: ['KW']);
        $row = PaymentSettlementDifference::query()->sole();
        $profile = PaymentSettlementProfile::query()->sole();

        $this->signInAsStaff(adminId: self::KUWAIT);
        $this->get(route('admin.payment-settlements.index'))->assertOk()->assertSee(route('admin.payment-settlements.show', $other), false)->assertDontSee(route('admin.payment-settlements.show', $own), false)->assertDontSee('ref-A');
        $this->get(route('admin.payment-settlements.show', $own))->assertNotFound();
        $this->get(route('admin.payment-settlements.show', $other))->assertOk();
        $this->get(route('admin.payment-settlements.accounts.show', $account->id))->assertNotFound();
        $this->get(route('admin.payment-settlements.profiles.edit', $profile->id))->assertNotFound();
        $this->post(route('admin.payment-settlements.differences.explain', $row->id), ['reason' => 'other', 'note' => 'x'])->assertNotFound();

        $this->actingAs(Admin::findOrFail(self::ONLY_SEES), 'admin');
        $this->get(route('admin.payment-settlements.differences.index'))->assertOk()->assertDontSee('k-settle__explain');
        $this->post(route('admin.payment-settlements.differences.explain', $row->id), ['reason' => 'other', 'note' => 'x'])->assertForbidden();
        $this->post(route('admin.payment-settlements.profiles.again', $profile->id))->assertForbidden();
        $this->post(route('admin.payment-settlements.profiles.store', $account->id), $this->rules())->assertForbidden();
        $this->assertSame(DifferenceState::Open, $row->fresh()->state);
        $this->assertSame(1, PaymentSettlementProfile::query()->count());
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => 'Rules of January', 'starts_on' => '2027-01-01', 'market' => '', 'settled_currency' => 'aed', 'time_zone' => 'Asia/Dubai', 'cycle' => 'weekly', 'cycle_day' => '1', 'days_to_arrive' => '2', 'tolerance' => '0.05',
            'books' => ['fee' => '6100', 'bank' => ''],
            'charges' => [
                ['charged_for' => 'collection', 'method' => 'percent_and_fixed', 'percent' => '2.9', 'fixed' => '1', 'tax_percent' => '5', 'is_given_back' => '0'],
                ['charged_for' => 'refund', 'method' => 'steps', 'steps' => [['from' => '0', 'to' => '100', 'percent' => '1'], ['from' => '100.01', 'to' => '', 'percent' => '0.5'], ['from' => '', 'to' => '', 'percent' => '']]],
                ['charged_for' => '', 'method' => 'percent'],
            ],
        ];
    }

    public function test_rules_are_written_proposed_and_approved_by_a_second_person_and_then_stand(): void
    {
        $account = $this->account();
        $this->get(route('admin.payment-settlements.profiles.create', $account->id))->assertOk();
        $this->post(route('admin.payment-settlements.profiles.store', $account->id), $this->rules())->assertSessionHasNoErrors()->assertRedirect();
        $profile = PaymentSettlementProfile::query()->sole();
        $this->assertSame(['AED' => '0.05'], $profile->tolerances);
        $this->assertSame(['fee' => '6100'], $profile->books);
        $this->assertSame([false, null], $profile->tariffs->pluck('is_given_back')->all());
        $this->assertCount(2, $profile->tariffs[1]->steps);
        $this->get(route('admin.payment-settlements.profiles.edit', $profile->id))->assertOk()->assertSee('value="2.9"', false)->assertSee('value="100.01"', false);

        $this->post(route('admin.payment-settlements.profiles.propose', $profile->id))->assertRedirect();
        $this->post(route('admin.payment-settlements.profiles.approve', $profile->id))->assertRedirect();
        $this->assertSame(ProfileState::Proposed, $profile->fresh()->state);
        $this->actingAs(Admin::findOrFail(self::EVERYWHERE), 'admin');
        $this->post(route('admin.payment-settlements.profiles.approve', $profile->id))->assertRedirect();
        $this->assertSame(ProfileState::Approved, $profile->fresh()->state);

        $this->post(route('admin.payment-settlements.profiles.update', $profile->id), ['name' => 'Another'] + $this->rules())->assertRedirect();
        $this->assertSame('Rules of January', $profile->fresh()->name);
        $this->post(route('admin.payment-settlements.profiles.end', $profile->id), ['day' => '2027-06-30'])->assertRedirect();
        $this->assertSame('2027-06-30', $profile->fresh()->ends_on->toDateString());
        $this->get(route('admin.payment-settlements.accounts.index'))->assertOk()->assertSee('Rules hold');
        $this->get(route('admin.payment-settlements.accounts.show', $account->id))->assertOk()->assertSee('Rules of January');
        $this->post(route('admin.payment-settlements.profiles.again', $profile->id))->assertRedirect();
        $this->assertSame(2, PaymentSettlementProfile::query()->count());
    }

    public function test_the_account_shows_what_its_statements_come_to_with_held_money_apart(): void
    {
        $account = $this->account();
        $this->profile($account);
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '1000', 'a'], [LineKind::Refund, '-100', 'b'], [LineKind::Fee, '-30', 'a'], [LineKind::Held, '-50', 'a']]);
        $this->statements->transfer(self::SOURCE, 'S1', '820', '810');
        $page = $this->get(route('admin.payment-settlements.accounts.show', $account->id))->assertOk();
        foreach (['820', '810', '10', '50'] as $amount) {
            $page->assertSee(amountWithCode($amount, 'AED'));
        }
    }

    public function test_a_transfer_that_came_short_is_said_beside_what_the_bank_received(): void
    {
        $account = $this->account();
        $profile = $this->profile($account);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3', 'ref-A'], [LineKind::Receipt, '200', 'ref-B']]);
        $this->statements->transfer(self::SOURCE, 'S1', '297', '290');
        $this->look();

        $this->get(route('admin.payment-settlements.index'))->assertOk()->assertSee('In transfers that came short')->assertSee(amountWithCode('97', 'AED'));
    }

    public function test_switched_off_every_address_is_missing_and_the_menu_says_nothing_of_it(): void
    {
        [$account, $own] = $this->world();
        $this->assertTrue(app(SettlementsInSight::class)->isOpen());
        $this->turn(SettlementSwitches::KEPT, false);
        foreach (['index' => [], 'show' => [$own], 'differences.index' => [], 'accounts.index' => [], 'accounts.show' => [$account->id], 'profiles.create' => [$account->id], 'profiles.edit' => [1]] as $name => $with) {
            $this->get(route('admin.payment-settlements.' . $name, $with))->assertNotFound();
        }
        foreach (['differences.explain', 'differences.agree', 'differences.doubt', 'profiles.propose', 'profiles.approve', 'profiles.again', 'profiles.end', 'profiles.close', 'profiles.send-back', 'profiles.update'] as $name) {
            $this->post(route('admin.payment-settlements.' . $name, [1]))->assertNotFound();
        }
        $this->assertFalse(app(SettlementsInSight::class)->isOpen(), 'The menu asks this.');
    }
}
