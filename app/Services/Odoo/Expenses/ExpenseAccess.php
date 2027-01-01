<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseCategory;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may do what with the expenses of which company. It is asked again at every act, not only when a page is drawn, and the phone asks the same questions.
 *
 * The module alone lets an employee write down their own expenses and see those. Every other ability belongs to the roles named for it in the settings, and to the
 * master admin.
 */
final readonly class ExpenseAccess
{
    public const MODULE = 'operational_costs';
    private const MASTER_ADMIN_ROLE_ID = 1;

    public function __construct(
        private ExpenseSettings $settings,
        private StaffModuleAccess $modules,
        private StaffCountryScope $countries,
    ) {
    }

    public function may(?Admin $admin, ExpenseAbility $ability): bool
    {
        if ($admin === null || !$this->modules->somewhere(admin: $admin, permissions: [self::MODULE])) {
            return false;
        }
        if ((int) $admin->admin_role_id === self::MASTER_ADMIN_ROLE_ID) {
            return true;
        }
        $roles = $this->settings->rolesOf(ability: $ability);

        return $roles === null ? $ability->isGivenWithTheModule() : in_array((int) $admin->admin_role_id, $roles, true);
    }

    public function mayIn(?Admin $admin, ExpenseAbility $ability, string $country): bool
    {
        return $this->may(admin: $admin, ability: $ability) && in_array($country, $this->countriesOf(admin: $admin), true);
    }

    /** @throws ExpenseRefusedException */
    public function mustBeAllowed(Admin $admin, ExpenseAbility $ability, string $country): void
    {
        if (!$this->mayIn(admin: $admin, ability: $ability, country: $country)) {
            throw new ExpenseRefusedException(reason: 'expense_you_may_not_do_this');
        }
    }

    /** @return list<string> the companies this employee works for, by their country */
    public function countriesOf(Admin $admin): array
    {
        $all = self::companies();
        $held = $this->countries->countriesHeldBy(admin: $admin);
        $mine = $held === null ? $all : array_values(array_intersect($all, $held));

        return $this->modules->countriesHolding(admin: $admin, countries: $mine, permissions: [self::MODULE]);
    }

    /** @return list<string> every company of this shop, by its country */
    public static function companies(): array
    {
        return config('gcc.storefronts.enabled') ? StorefrontCountry::served() : [HomeCountry::code()];
    }

    /** @return Builder<ShopExpense> what this employee may see: all of their companies', or only what they wrote or are to be repaid. What was paid to employees only the roles named for it see. */
    public function visibleTo(Admin $admin): Builder
    {
        $expenses = ShopExpense::query()->whereIn('country', $this->countriesOf(admin: $admin));
        if (!$this->may(admin: $admin, ability: ExpenseAbility::Payroll)) {
            $expenses->where('category', '!=', ExpenseCategory::Payroll->value);
        }
        if ($this->seesAll(admin: $admin)) {
            return $expenses;
        }

        return $expenses->where(static fn (Builder $mine): Builder => $mine->where('created_by', $admin->id)->orWhere('employee_id', $admin->id));
    }

    /** Whoever approves, pays or sends has to see what they do it to. */
    public function seesAll(Admin $admin): bool
    {
        foreach ([ExpenseAbility::ReadAll, ExpenseAbility::Approve, ExpenseAbility::Pay, ExpenseAbility::Send, ExpenseAbility::Post] as $ability) {
            if ($this->may(admin: $admin, ability: $ability)) {
                return true;
            }
        }

        return false;
    }

    public function find(Admin $admin, int $id): ShopExpense
    {
        return $this->visibleTo(admin: $admin)->findOrFail($id);
    }
}
