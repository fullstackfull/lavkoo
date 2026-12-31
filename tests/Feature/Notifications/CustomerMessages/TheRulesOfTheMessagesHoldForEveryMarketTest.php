<?php

namespace Tests\Feature\Notifications\CustomerMessages;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Services\CustomerMessages\MessageKind;
use App\Services\CustomerMessages\MessageRules;
use App\Services\Platform\Policy;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Profiles\ProfilesOfTheWholeShopTestCase;

/** The switches of the messages to customers hold for every market at once, so whoever works for some markets reads them and does not change them. */
final class TheRulesOfTheMessagesHoldForEveryMarketTest extends ProfilesOfTheWholeShopTestCase
{
    protected function tearDown(): void
    {
        DB::table('admin_country_scopes')->delete();
        DB::table('admins')->where('email', 'sara@example.test')->delete();
        parent::tearDown();
    }

    public function test_an_employee_of_some_countries_reads_the_rules_and_does_not_change_them(): void
    {
        config([StaffCountryScope::SWITCH => true]);
        $employee = $this->employee();
        DB::table('admin_country_scopes')->insert(['admin_id' => $employee->id, 'country' => 'SA', 'created_at' => now(), 'updated_at' => now()]);

        $this->as($employee)->get(route('admin.customer-messages.index'))->assertOk()->assertSee('<fieldset class="k-tidings" disabled', false);
        $this->as($employee)->post(route('admin.customer-messages.update'), $this->withPriceDropOn())->assertForbidden();
        $this->assertFalse($this->isPriceDropOn());

        $this->as(Admin::query()->findOrFail(1))->post(route('admin.customer-messages.update'), $this->withPriceDropOn())->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($this->isPriceDropOn());
    }

    public function test_an_employee_of_every_country_changes_them_as_before(): void
    {
        config([StaffCountryScope::SWITCH => true]);
        $employee = $this->employee();

        $this->as($employee)->get(route('admin.customer-messages.index'))->assertOk()->assertDontSee('<fieldset class="k-tidings" disabled', false);
        $this->as($employee)->post(route('admin.customer-messages.update'), $this->withPriceDropOn())->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($this->isPriceDropOn());
    }

    private function employee(): Admin
    {
        $role = DB::table('admin_roles')->insertGetId(['name' => 'Marketing', 'module_access' => json_encode(['marketing']), 'status' => 1]);

        return Admin::query()->findOrFail(DB::table('admins')->insertGetId(['name' => 'Sara', 'email' => 'sara@example.test', 'admin_role_id' => $role, 'status' => 1, 'password' => 'x']));
    }

    private function as(Admin $admin): static
    {
        $this->app->forgetScopedInstances();

        return $this->withoutMiddleware(VerifyCsrfToken::class)->actingAs($admin, 'admin');
    }

    /** @return array<string, mixed> */
    private function withPriceDropOn(): array
    {
        return [MessageRules::switchOf(MessageKind::PriceDrop) => '1'] + app(Policy::class)->all(MessageRules::GROUP);
    }

    private function isPriceDropOn(): bool
    {
        $this->app->forgetInstance(Policy::class);

        return app(MessageRules::class)->isOn(MessageKind::PriceDrop);
    }
}
