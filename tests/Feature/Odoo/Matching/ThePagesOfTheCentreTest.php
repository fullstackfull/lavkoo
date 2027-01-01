<?php

namespace Tests\Feature\Odoo\Matching;

use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\Odoo\Matching\MatchingCase;
use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Models\Odoo\Matching\MatchingRun;
use App\Models\Odoo\Matching\MatchingSetting;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Matching\ClosingDesk;
use App\Services\Odoo\Matching\Contracts\TakesCorrections;
use App\Services\Odoo\Matching\MatchingScopes;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;

class ThePagesOfTheCentreTest extends MatchingTestCase
{
    use BuildsStaffScopeWorld;

    private const PAGES = 'admin.accounting.odoo.matching.';

    public function testTheListShowsEachDifferenceWithItsSides(): void
    {
        $this->twoDifferencesThatAddUpToNothing();
        $page = $this->get($this->address('index'))->assertOk();

        $page->assertSee('Differences wait for an answer')->assertSeeInOrder(['shop of payout:1', 'shop of payout:2'])->assertSee('All differences added up');
        $this->get($this->address('index', ['shown' => 'agrees']))->assertOk()->assertSee('shop of payout:3')->assertDontSee('shop of payout:1');
        $this->get($this->address('index', ['kind' => 'channel_settlements', 'order' => 'amount', 'mine' => 1]))->assertOk()->assertSee('Nothing is in this list');
        $this->get($this->address('index', ['shown' => 'anything']))->assertRedirect();
    }

    public function testAPageOfACompanyThatNothingWasComparedForSaysSo(): void
    {
        $this->get($this->address('index', ['scope' => 2]))->assertOk()->assertSee('Matching is off for this company')->assertSee('Nothing was compared yet')->assertDontSee('100%');
        foreach (['months', 'rules', 'record'] as $page) {
            $this->get($this->address($page, ['scope' => 2]))->assertOk();
        }
    }

    public function testWithoutAConnectedCompanyThePagesSaySo(): void
    {
        $this->app->instance(Scopes::class, new FakeMatchingScopes([]));
        $this->app->forgetInstance(MatchingScopes::class);
        foreach (['index', 'months', 'rules', 'record'] as $page) {
            $this->get($this->address($page))->assertOk();
        }
        $this->get($this->address('index'))->assertSee('No company is connected to Odoo yet');
    }

    public function testAnEventIsFollowedFromItsPage(): void
    {
        $this->twoDifferencesThatAddUpToNothing();
        $event = $this->item('payout:1');
        $this->get($this->address('event', $event->id))->assertOk()->assertSee('odoo of payout:1')->assertSee('Ask a second person');

        $this->post($this->address('describe', $event->id), ['assigned_to' => 2, 'reason' => 'timing', 'due_on' => '2027-04-09', 'note' => 'The transfer of April'])->assertRedirect();
        $this->assertSame([2, 'timing', '2027-04-09'], [$event->case->refresh()->assigned_to, $event->case->reason, $event->case->due_on->toDateString()]);
        $this->post($this->address('describe', $event->id), ['reason' => 'whatever'])->assertSessionHasErrors('reason');

        $this->app->tag([FakeMatchingRows::class], TakesCorrections::TAG);
        $this->post($this->address('ask', $event->id), ['what' => 'correction', 'why' => 'The fee was booked twice'])->assertRedirect();
        $proposal = MatchingProposal::query()->sole();
        $this->get($this->address('event', $event->id))->assertOk()->assertSee('another person answers');
        $this->signInAsStaff(2);
        $this->get($this->address('rules', ['scope' => 1]))->assertOk()->assertSee('The fee was booked twice')->assertSee('Refuse');
        $this->post($this->address('answer', $proposal->id), ['agrees' => 1])->assertRedirect();
        $this->assertSame(['done', 1, 2], [$proposal->refresh()->state->value, count($this->source->corrections), $proposal->answered_by]);
        $this->get($this->address('event', $event->id))->assertOk()->assertSee('The correction was handed over');

        $this->source->rows[1][1] = $this->row('odoo', 'payout:1', '100');
        $this->source->rows[1][0] = $this->row('shop', 'payout:1', '100');
        $this->source->rows[1] = array_values($this->source->rows[1]);
        $this->post($this->address('compare', 1), ['from' => '2027-03-01', 'until' => '2027-03-31'])->assertRedirect();
        $this->assertSame('settled', $event->case->refresh()->state->value);
    }

    public function testARecordIsTiedFromThePage(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'order:5', '100'), $this->row('odoo', 'order:55', '100')];
        $this->compare();
        $there = $this->item('order:55');
        $this->post($this->address('tie', $there->id), ['record' => 0, 'to' => 'order:5', 'amount' => '100', 'why' => 'The number was typed wrong in Odoo'])->assertRedirect();
        $this->assertSame('tie', MatchingProposal::query()->sole()->kind->value);
        $this->get($this->address('event', $there->id))->assertOk()->assertSee('Link a record');
        $this->post($this->address('tie', $there->id), ['record' => 0, 'to' => 'order:5', 'amount' => '1e3', 'why' => 'The number was typed wrong in Odoo'])->assertSessionHasErrors('amount');
    }

    public function testTheWayBackFromADocumentOfOdoo(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'order:5', '100'), $this->row('odoo', 'order:5', '100', id: 731)];
        $this->compare();
        $this->get($this->address('record', ['type' => 'account.move', 'number' => '731']))->assertOk()->assertSee('shop of order:5');
        $this->get($this->address('record', ['type' => 'order', 'number' => '5']))->assertOk()->assertSee('shop of order:5');
        $this->get($this->address('record', ['type' => 'account.move', 'number' => '73']))->assertOk()->assertSee('Nothing that was compared speaks of this record');
    }

    public function testAMonthIsFrozenAskedAndTakenAway(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100.5'), $this->row('odoo', 'payout:1', '100.5')];
        $this->post($this->address('months.freeze', 1), ['month' => '2027-03'])->assertRedirect();
        $closing = MatchingClosing::query()->sole();
        $this->get($this->address('months', ['scope' => 1]))->assertOk()->assertSee('Nothing stands in the way');
        $this->get($this->address('months.show', $closing->id))->assertOk()->assertSee('Frozen, not approved yet')->assertSee('Not connected, so not known')->assertSee('100%');
        $this->post($this->address('months.ask', $closing->id), ['why' => 'All of March was looked at'])->assertRedirect();
        $this->signInAsStaff(2);
        $this->post($this->address('answer', MatchingProposal::query()->sole()->id), ['agrees' => 1]);
        $this->assertSame('approved', $closing->refresh()->state);
        $this->get($this->address('months.show', $closing->id))->assertOk()->assertSee('Approved');

        foreach ([[$this->address('months.file', $closing->id), []], [$this->address('file'), ['scope' => 1, 'from' => '2027-03-10', 'until' => '2027-03-10']]] as [$address, $asked]) {
            $file = $this->post($address, $asked)->assertOk()->streamedContent();
            $this->assertStringContainsString('payout:1', $file);
            $this->assertStringContainsString('100.5', $file);
        }
        $this->assertStringNotContainsString('payout:1', $this->post($this->address('file'), ['scope' => 1, 'from' => '2027-03-11', 'until' => '2027-03-12'])->streamedContent());
    }

    public function testTheSwitchesAndALimitAreSetFromThePage(): void
    {
        $this->post($this->address('switches', 2), ['is_on' => 1, 'runs_daily' => 1])->assertRedirect();
        $this->assertSame(['is_on' => true, 'runs_daily' => true, 'shows_on_records' => false], MatchingSetting::query()->where('odoo_scope_id', 2)->sole()->only(MatchingScopes::SWITCHES));
        $this->get($this->address('rules', ['scope' => 2]))->assertOk()->assertSee('A switch was changed');

        $this->post($this->address('limit', 1), ['kind' => 'channel_settlements', 'currency' => 'SAR', 'amount' => '0.05', 'why' => 'The channel rounds each line'])->assertRedirect();
        $this->signInAsStaff(2)->post($this->address('answer', MatchingProposal::query()->sole()->id), ['agrees' => 1]);
        $this->get($this->address('rules', ['scope' => 1]))->assertOk()->assertSee('The channel rounds each line')->assertSee('0.05');
        $this->post($this->address('limit', 1), ['kind' => 'nobody', 'currency' => 'SAR', 'amount' => '0.05', 'why' => 'The channel rounds'])->assertSessionHasErrors('kind');
    }

    public function testAnEmployeeOfOneCountryReachesNothingOfAnother(): void
    {
        $this->turnOn($this->kuwait, ['is_on' => true, 'shows_on_records' => true]);
        $this->source->rows = [
            1 => [$this->row('shop', 'order:1', '100'), $this->row('odoo', 'order:1', '90')],
            2 => [$this->row('shop', 'order:2', '9.125', currency: 'KWD'), $this->row('odoo', 'order:2', '9.120', currency: 'KWD')],
        ];
        $this->compare();
        $this->compare($this->kuwait);
        $closing = app(ClosingDesk::class)->freeze($this->riyadh, '2027-03', 1);
        $case = MatchingCase::query()->where('odoo_scope_id', 1)->firstOrFail();
        $theirs = $this->item('order:1')->id;
        $this->anAccountantOf('KW');

        $this->get($this->address('index'))->assertOk()->assertSee('shop of order:2')->assertSee('9.125')->assertDontSee('order:1');
        $this->get($this->address('record', ['type' => 'order', 'number' => '1']))->assertOk()->assertSee('Nothing that was compared speaks of this record');
        foreach ([$this->address('index', ['scope' => 1]), $this->address('months', ['scope' => 1]), $this->address('rules', ['scope' => 1]), $this->address('event', $theirs), $this->address('months.show', $closing->id)] as $address) {
            $this->get($address)->assertNotFound();
        }
        $runs = MatchingRun::query()->count();
        foreach ([
            [$this->address('compare', 1), ['from' => '2027-03-01', 'until' => '2027-03-31']], [$this->address('describe', $theirs), ['note' => 'mine']], [$this->address('again', $theirs), []],
            [$this->address('ask', $theirs), ['what' => 'correction', 'why' => 'whatever it is']], [$this->address('tie', $theirs), ['record' => 0, 'to' => 'order:2', 'amount' => '1', 'why' => 'whatever']],
            [$this->address('switches', 1), []], [$this->address('limit', 1), ['kind' => 'channel_settlements', 'currency' => 'SAR', 'amount' => '1', 'why' => 'whatever']], [$this->address('months.freeze', 1), ['month' => '2027-03']],
            [$this->address('months.ask', $closing->id), ['why' => 'whatever']], [$this->address('months.file', $closing->id), []], [$this->address('file'), ['scope' => 1, 'from' => '2027-03-01', 'until' => '2027-03-31']],
        ] as [$address, $asked]) {
            $this->post($address, $asked)->assertNotFound();
        }
        $this->assertSame([$runs, 0, null, true], [MatchingRun::query()->count(), MatchingProposal::query()->count(), DB::table('odoo_matching_cases')->find($case->id)->note, (bool) DB::table('odoo_matching_settings')->where('odoo_scope_id', 1)->value('is_on')]);
    }

    public function testWithoutThePermissionNothingOpens(): void
    {
        $this->twoDifferencesThatAddUpToNothing();
        $this->turnOn($this->riyadh, ['is_on' => true, 'shows_on_records' => true]);
        $this->app->forgetInstance(ModulePermissionMiddleware::class);
        DB::table('admin_roles')->updateOrInsert(['id' => 90], ['name' => 'Orders only', 'module_access' => json_encode(['order_management']), 'status' => 1]);
        DB::table('admins')->updateOrInsert(['id' => 90], ['name' => 'Orders', 'email' => 'orders@example.test', 'admin_role_id' => 90, 'status' => 1]);
        $this->signInAsStaff(90);

        $this->get($this->address('index'))->assertRedirect();
        $this->post($this->address('file'), ['scope' => 1, 'from' => '2027-03-01', 'until' => '2027-03-31'])->assertRedirect();
        $this->assertSame('', $this->papersOf('payout', 1));
    }

    public function testThePartOnAPageOfARecord(): void
    {
        $this->twoDifferencesThatAddUpToNothing();
        $this->assertSame('', $this->papersOf('payout', 1), 'it is off until it is switched on');
        $this->turnOn($this->riyadh, ['is_on' => true, 'shows_on_records' => true]);
        $this->assertStringContainsString('shop of payout:1', $this->papersOf('payout', 1));
        $this->assertStringNotContainsString('payout:2', $this->papersOf('payout', 1));
        $this->assertStringContainsString('It may not have been compared yet', $this->papersOf('payout', 77));
        $this->anAccountantOf('KW');
        $this->assertSame('', $this->papersOf('payout', 1), 'the page of a record may narrow nothing, and the company is still not theirs');
    }

    public function testWhileEveryCompanyIsOffAPageOfARecordAsksOneQuestionAndNobodyElse(): void
    {
        MatchingSetting::query()->delete();
        $scopes = app(Scopes::class);
        $scopes->asked = 0;
        $questions = [];
        DB::listen(static function ($query) use (&$questions): void {
            $questions[] = $query->sql;
        });
        $this->assertSame('', $this->papersOf('order', 1));
        $this->assertSame([0, 0], [$scopes->asked, $this->source->asked]);
        $this->assertCount(1, array_filter($questions, static fn (string $sql): bool => str_contains($sql, 'odoo_matching_settings')));

        (require database_path(self::MIGRATION))->down();
        $this->assertFalse(Schema::hasTable('odoo_matching_items'));
        $this->assertSame('', $this->papersOf('order', 1), 'before the migration has run');
        $this->get($this->address('index'))->assertNotFound();
    }

    public function testThePagesOfTheRecordsAreThere(): void
    {
        foreach (['admin.orders.details', 'admin.marketplace.purchase-orders.show', 'admin.marketplace.settlements.show'] as $name) {
            $this->assertTrue(Route::has($name), $name);
        }
        foreach (['order/order-details' => 'order', 'marketplace/purchase-order-show' => 'purchase_order', 'marketplace/settlements/show' => 'vendor_settlement'] as $page => $type) {
            $this->assertStringContainsString("_papers', ['type' => '$type'", file_get_contents(resource_path("views/admin-views/$page.blade.php")));
        }
    }

    private function twoDifferencesThatAddUpToNothing(): void
    {
        $this->source->rows[1] = [
            $this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '105'), $this->row('shop', 'payout:2', '100'), $this->row('odoo', 'payout:2', '95'), $this->row('shop', 'payout:3', '7'), $this->row('odoo', 'payout:3', '7'),
        ];
        $this->compare();
    }

    private function papersOf(string $type, int $record): string
    {
        return trim(view('admin-views.odoo.matching._papers', ['type' => $type, 'record' => $record])->render());
    }

    private function anAccountantOf(string $country): void
    {
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        foreach ([1 => 'SA', 2 => 'KW'] as $company => $country) {
            DB::table('legal_entities')->updateOrInsert(['id' => $company], ['country' => $country, 'legal_name' => "Company of $country"]);
        }
        $this->runStaffScopeMigration();
        DB::table('admin_roles')->updateOrInsert(['id' => 91], ['name' => 'Accountant', 'module_access' => json_encode(['operational_costs']), 'status' => 1]);
        DB::table('admins')->updateOrInsert(['id' => 91], ['name' => 'Accountant', 'email' => 'accountant@example.test', 'admin_role_id' => 91, 'status' => 1]);
        $this->giveCountries(91, [$country]);
        $this->switchStaffScopesOn();
        StaffCountryScope::forgetTheSchema();
        $this->assertSame([$country], app(StaffCountryScope::class)->countriesHeldBy(Admin::query()->findOrFail(91)));
        $this->signInAsStaff(91);
    }

    /** @param array<string, mixed>|int $of */
    private function address(string $page, array|int $of = []): string
    {
        return route(self::PAGES . $page, $of);
    }
}
