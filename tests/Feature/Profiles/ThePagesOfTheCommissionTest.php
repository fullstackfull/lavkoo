<?php

namespace Tests\Feature\Profiles;

use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\ProfileMember;
use App\Models\Profile\ProfileStatement;
use App\Services\Profiles\Commission\CommissionRound;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\Members\MemberAccounts;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** What the administration does with what people earn, by whom, and what the person is shown of it. */
class ThePagesOfTheCommissionTest extends CommissionTestCase
{
    public function test_while_it_is_off_nobody_but_the_master_role_finds_a_page_of_it(): void
    {
        $this->as(self::ASKS)->get(route('admin.creator-commissions.index'))->assertOk();
        foreach (['rules.index', 'lines.index', 'statements.index'] as $page) {
            $this->as(self::ASKS)->get(route("admin.creator-commissions.$page"))->assertNotFound();
        }
        $this->as(self::ASKS)->get(route('admin.profiles.index'))->assertOk()->assertDontSee(route('admin.creator-commissions.index'));
        $employee = $this->employee(['marketing', 'creator_commissions']);
        $this->as($employee)->get(route('admin.creator-commissions.index'))->assertNotFound();

        $this->stage(CommissionStage::TRIAL);
        $this->as($employee)->get(route('admin.creator-commissions.index'))->assertOk();
        $this->as($employee)->post(route('admin.creator-commissions.turn'), ['to' => 'off'])->assertForbidden();
        $this->as($employee)->post(route('admin.creator-commissions.agree'), ['settings' => ['commission.hold' => 0]])->assertForbidden();
        $this->assertSame(CommissionStage::TRIAL, app(CommissionStage::class)->now());
        $without = $this->as($this->employee(['marketing', 'orders', 'people', 'reports']))->get(route('admin.creator-commissions.index'));
        $this->assertNotSame(200, $without->status());
    }

    public function test_the_whole_way_from_the_switch_to_a_payment_made_outside(): void
    {
        $this->as(self::ASKS)->post(route('admin.creator-commissions.turn'), ['to' => 'trial'])->assertRedirect();
        $this->as(self::ASKS)->post(route('admin.creator-commissions.rules.propose'), ['scope' => 'profile', 'profile_id' => $this->noor->id, 'kind' => 'percent', 'percent' => 10, 'base' => 'paid_goods', 'note' => 'As we said'])->assertSessionHasNoErrors();
        $rule = ProfileCommissionRule::query()->sole();
        $this->assertTrue($rule->isWaiting());
        $asked = ApprovalRequest::query()->sole();
        $this->as(self::ASKS)->post(route('admin.creator-commissions.answer', $asked), ['agrees' => 1]);
        $this->assertTrue($rule->fresh()->isWaiting(), 'nobody agrees to what they asked for');
        $this->as(self::ASKS)->get(route('admin.creator-commissions.rules.index'))->assertOk()->assertSee('10%')->assertDontSee('name="agrees"', false);
        $this->as(self::ANSWERS)->get(route('admin.creator-commissions.rules.index'))->assertOk()->assertSee('name="agrees"', false);
        $this->as(self::ANSWERS)->post(route('admin.creator-commissions.answer', $asked), ['agrees' => 1]);
        $this->assertNotNull($rule->fresh()->approved_at);
        $this->as(self::ASKS)->post(route('admin.creator-commissions.turn'), ['to' => 'real']);
        $this->assertSame(CommissionStage::REAL, app(CommissionStage::class)->now());

        [$order] = $this->theExample();
        $this->delivered($order);
        app(CommissionRound::class)->run();
        $lines = ProfileCommissionLine::query()->pluck('id')->all();
        $this->as(self::ASKS)->get(route('admin.creator-commissions.lines.index'))->assertOk()->assertSee('name="lines[]"', false);
        $this->as(self::ASKS)->post(route('admin.creator-commissions.lines.one', $lines[1]), ['do' => 'hold'])->assertSessionHasErrors('reason');
        $this->as(self::ASKS)->post(route('admin.creator-commissions.lines.approve'), ['lines' => $lines])->assertSessionHasNoErrors();
        $this->assertSame(13.5, $this->owed());

        $this->as(self::ASKS)->get(route('admin.creator-commissions.statements.index'))->assertOk();
        $this->as(self::ASKS)->post(route('admin.creator-commissions.statements.draw'), ['profile_id' => $this->noor->id, 'currency' => 'SAR', 'company' => 0]);
        $statement = ProfileStatement::query()->sole();
        $page = route('admin.creator-commissions.statements.show', $statement);
        $this->as(self::ANSWERS)->get($page)->assertOk()->assertSee('name="agrees"', false);
        $this->as(self::ANSWERS)->post(route('admin.creator-commissions.answer', ApprovalRequest::query()->latest('id')->first()), ['agrees' => 1]);
        $this->as(self::ASKS)->get($page)->assertOk()->assertSee('name="paid_note"', false);
        $this->as(self::ASKS)->post(route('admin.creator-commissions.statements.paid', $statement), ['paid_on' => now()->addDays(3)->toDateString(), 'paid_note' => 'x'])->assertSessionHasErrors('paid_on');
        $this->as(self::ASKS)->post(route('admin.creator-commissions.statements.paid', $statement), ['paid_on' => now()->toDateString(), 'paid_note' => 'Transfer 7'])->assertSessionHasNoErrors();
        $this->as(self::ANSWERS)->post(route('admin.creator-commissions.answer', ApprovalRequest::query()->latest('id')->first()), ['agrees' => 1]);
        $this->assertSame(['paid', 0.0], [$statement->fresh()->status, $this->owed()]);
        $this->as(self::ASKS)->get($page)->assertOk()->assertSee('Transfer 7');
        $this->as(self::ASKS)->get(route('admin.creator-commissions.index'))->assertOk();
    }

    public function test_the_approvals_of_the_platform_answer_the_same_request(): void
    {
        $this->stage(CommissionStage::TRIAL);
        $this->as(self::ASKS)->post(route('admin.creator-commissions.rules.propose'), self::tenPercent());
        $asked = ApprovalRequest::query()->sole();
        $this->as(self::ANSWERS)->get(route('admin.marketplace.approvals.index'))->assertOk();
        $this->as(self::ANSWERS)->post(route('admin.marketplace.approvals.approve', $asked->id));
        $this->assertNotNull(ProfileCommissionRule::query()->sole()->approved_at);
    }

    public function test_an_agreement_that_says_nothing_clear_is_sent_back(): void
    {
        $this->stage(CommissionStage::TRIAL);
        foreach ([
            'percent' => ['percent' => ''], 'currency' => ['kind' => 'each', 'fixed_amount' => 5], 'fixed_amount' => ['kind' => 'order', 'currency' => 'SAR'], 'steps' => ['kind' => 'steps', 'currency' => 'SAR'],
            'profile_id' => ['scope' => 'profile'], 'product_id' => ['scope' => 'product', 'product_id' => 999999], 'scope' => ['scope' => 'moon'], 'max_amount' => ['min_amount' => 9, 'max_amount' => 2, 'currency' => 'SAR'],
            'ends_at' => ['ends_at' => '2020-01-01'],
        ] as $field => $sent) {
            $this->as(self::ASKS)->post(route('admin.creator-commissions.rules.propose'), $sent + self::tenPercent())->assertSessionHasErrors($field);
        }
        $this->assertSame(0, ProfileCommissionRule::query()->count());
    }

    public function test_the_files_hold_the_lines_and_the_statement_and_no_customer(): void
    {
        $this->real();
        [$order] = $this->theExample();
        $this->delivered($order);
        $this->approvedOf($order);
        $file = $this->as(self::ASKS)->post(route('admin.creator-commissions.lines.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("$order", $file);
        $this->assertStringContainsString('8.10', $file);
        $this->as(self::ASKS)->post(route('admin.creator-commissions.statements.draw'), ['profile_id' => $this->noor->id, 'currency' => 'SAR', 'company' => 0]);
        $statement = $this->as(self::ASKS)->post(route('admin.creator-commissions.statements.export', ProfileStatement::query()->sole()))->assertOk()->streamedContent();
        $this->assertStringContainsString('13.50', $statement);
        $this->assertNoCustomerIn($file . $statement);
        $this->assertSame(2, DB::table('audit_logs')->whereIn('action', ['creator_commission.lines_exported', 'creator_statement.exported'])->count());
    }

    public function test_the_person_sees_what_is_expected_approved_and_paid_and_never_a_customer(): void
    {
        $this->turnOn(['door.on' => true]);
        $accounts = app(MemberAccounts::class);
        $accounts->accept($accounts->invite($this->noor, ['f_name' => 'Noor', 'l_name' => 'S', 'email' => 'noor@example.com'], ['words']), 'Quiet-Scents-1!');
        $this->agreed();
        $this->stage(CommissionStage::TRIAL);
        $this->asTheMember()->get('/my-page/earnings')->assertNotFound();
        $this->asTheMember()->get('/my-page')->assertOk()->assertDontSee('/my-page/earnings');

        app(CommissionStage::class)->agree(['commission.seen' => true]);
        $this->app->forgetScopedInstances();
        [$order] = $this->theExample();
        $trial = $this->asTheMember()->get('/my-page/earnings')->assertOk()->assertSee('k-trial', false)->getContent();
        $this->assertStringContainsString('13.50', $trial);
        $this->assertStringNotContainsString((string) $order, $trial);
        $this->assertNoCustomerIn($trial);

        $this->stage(CommissionStage::REAL);
        $real = $this->asTheMember()->get('/my-page/earnings')->assertOk()->assertDontSee('k-trial', false)->getContent();
        $this->assertStringNotContainsString('13.50', $real, 'a trial is never shown as money');
        $this->fresh()->get('/my-page/earnings')->assertRedirect();
    }

    private function assertNoCustomerIn(string $said): void
    {
        $order = DB::table('orders')->latest('id')->first();
        foreach (json_decode((string) $order->shipping_address_data, true) as $field => $word) {
            $this->assertStringNotContainsString($word, $said, $field);
        }
        $customer = DB::table('users')->find(WholeShop::CUSTOMER_ID);
        foreach (['f_name', 'email', 'phone'] as $field) {
            $this->assertStringNotContainsString($customer->{$field}, $said);
        }
    }

    private function employee(array $modules): int
    {
        $role = (int) DB::table('admin_roles')->max('id') + 1;
        $this->shop->row('admin_roles', WholeShop::PLATFORM, ['id' => $role, 'name' => "Role $role", 'module_access' => $modules, 'status' => 1]);
        $id = (int) DB::table('admins')->max('id') + 1;
        DB::table('admins')->insert(['id' => $id, 'admin_role_id' => $role, 'email' => "employee$id@example.com"] + (array) DB::table('admins')->find(1));

        return $id;
    }

    private function as(int $admin): static
    {
        return $this->fresh()->asTheOwner()->actingAs(Admin::query()->findOrFail($admin), 'admin');
    }

    private function asTheMember(): static
    {
        return $this->fresh()->actingAs(ProfileMember::query()->with('account')->firstOrFail()->account, 'member');
    }

    private function fresh(): static
    {
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->app->forgetScopedInstances();
        // A controller of the page before would still hold the settings it was made with.
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }

        return $this;
    }
}
