<?php

namespace App\Services\Payments\Panel;

use App\Models\Admin;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use App\Utils\Helpers;

/**
 * Who may do what with the gateways of paying. The keys live in the `module_access` of a role as every permission of the panel does, the master admin holds
 * them all, and no role holds one until it is given in the form of roles.
 *
 * A change is asked about in every market it is felt in: an employee of one market changes nothing that another market shares.
 */
final class PaymentPanelPermissionService
{
    /** Sees whose merchant account takes the money, and why one is left out. */
    public const SEE_ACCOUNTS = 'payments_see_accounts';

    /** Opens a merchant account and writes or changes its keys. */
    public const CHANGE_KEYS = 'payments_change_keys';

    /** Ties an account to a company, a market and a currency, and the bank its money goes to. */
    public const APPROVE_LINKS = 'payments_approve_links';

    /** Order, names, and what is on or off. */
    public const ORDER_AND_SWITCH = 'payments_order_and_switch';

    public const REFUND = 'payments_refund';

    /** Ends a payment the gateway gave no clear answer to, so that the same basket can be paid again. */
    public const END_ATTEMPTS = 'payments_end_attempts';

    public const APPROVE_SETTLEMENTS = 'payments_approve_settlements';

    public const EXPORT = 'payments_export';

    /** @return array<string, string> the permissions a role may hold, each with the translation key of its label */
    public static function all(): array
    {
        return [
            self::SEE_ACCOUNTS => 'may_see_the_merchant_accounts',
            self::CHANGE_KEYS => 'may_change_the_keys_of_a_merchant_account',
            self::APPROVE_LINKS => 'may_tie_an_account_to_a_market_a_company_or_a_bank',
            self::ORDER_AND_SWITCH => 'may_order_the_gateways_and_switch_them_on_and_off',
            self::REFUND => 'may_give_money_back',
            self::END_ATTEMPTS => 'may_end_a_payment_the_gateway_gave_no_clear_answer_to',
            self::APPROVE_SETTLEMENTS => 'may_approve_settlements_of_the_gateways',
            self::EXPORT => 'may_download_payments_and_settlements',
        ];
    }

    /** Somewhere: what a menu and the door of a page ask. */
    public static function can(string $permission): bool
    {
        return Helpers::module_permission_check(mod_name: $permission);
    }

    public static function canOpenThePages(): bool
    {
        return collect(array_keys(self::all()))->contains(static fn (string $permission): bool => self::can(permission: $permission));
    }

    /** Whose account takes the money is told to whoever works with accounts, and to nobody who only puts the ways in order. */
    public static function seesAccounts(): bool
    {
        return self::can(permission: self::SEE_ACCOUNTS) || self::can(permission: self::CHANGE_KEYS) || self::can(permission: self::APPROVE_LINKS);
    }

    public static function canWriteADraft(): bool
    {
        return self::can(permission: self::ORDER_AND_SWITCH) || self::can(permission: self::APPROVE_LINKS);
    }

    /**
     * In every one of these markets, and with null in every market of the shop, which nobody can who is kept to some of them.
     *
     * @param list<string>|null $markets
     */
    public static function canIn(string $permission, ?array $markets): bool
    {
        return self::adminCanIn(admin: auth('admin')->user(), permission: $permission, markets: $markets);
    }

    /**
     * Whether anybody but this one could do it, among those who can sign in.
     *
     * @param list<string>|null $markets
     */
    public static function somebodyElseCanIn(int $adminId, string $permission, ?array $markets): bool
    {
        return Admin::query()->whereKeyNot($adminId)->where('status', true)->get()
            ->contains(static fn (Admin $admin): bool => self::adminCanIn(admin: $admin, permission: $permission, markets: $markets));
    }

    /** @param list<string>|null $markets */
    private static function adminCanIn(mixed $admin, string $permission, ?array $markets): bool
    {
        $held = app(StaffCountryScope::class)->countriesHeldBy(admin: $admin);
        $access = app(StaffModuleAccess::class);

        return match (true) {
            $markets === null => $held === null && $access->everywhere(admin: $admin, permissions: [$permission]),
            $held !== null && array_diff($markets, $held) !== [] => false,
            default => $access->inEveryOneOf(admin: $admin, countries: $markets, permissions: [$permission]),
        };
    }

    /** @return list<string>|null the markets the signed-in admin is kept to, null when they are kept to none */
    public static function marketsHeld(): ?array
    {
        return app(StaffCountryScope::class)->countriesHeldBy(admin: auth('admin')->user());
    }
}
