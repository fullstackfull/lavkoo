<?php

namespace App\Services\Approvals;

use App\Http\Middleware\EnsureStorefrontPermission;
use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * Who may decide a request: another administrator, who holds the module and the country of the action itself (G-14).
 *
 * Two questions, and both are the action's own. The MODULE is the one the route of the action asks for, so nobody decides about a part of
 * the panel they do not manage. The COUNTRY is the market the action belongs to, read by the rule every other screen reads it by: an
 * employee restricted to some countries decides what belongs to one of them, and what belongs to the whole platform waits for somebody who
 * is not restricted. The person who asked is never the one who decides, whatever they hold.
 *
 * Staff management asks for the master role beside its module. That is asked of whoever MAKES the change; to agree to it the module is
 * enough, or a shop whose owner holds the only master account could never ask a second person about its roles.
 */
final class ApprovalAccess
{
    /** The modules an action that waits can belong to, and so the modules whose holders may have something to decide. */
    public const MODULES_OF_THE_INBOX = [
        'marketplace', 'people', 'orders', '3rd_party_setup', 'system_settings', 'business_settings', 'sales_channels', 'operational_costs',
        'storefront_lifecycle', 'storefront_default',
    ];

    /** A request that names no module is a shop's payout, which the marketplace module has always decided. */
    public const MODULE_OF_A_PAYOUT = 'marketplace';

    /** What `requested_by_type` says of a request an administrator, or a shop, asked for. */
    public const ASKED_BY_AN_ADMIN = 'admin';

    private const ASKED_BY_A_SELLER = 'seller';

    private const MASTER_ROLE_ID = 1;

    private const ACTIVE = 1;

    public function __construct(
        private readonly StaffCountryScope $scope,
        private readonly SellerMarketScope $sellerMarkets,
        private readonly StorefrontMarketRows $markets,
    ) {
    }

    /**
     * The modules a route asks for, any one of which lets an administrator through it.
     *
     * @return list<string>
     */
    public static function modulesOf(Route $route): array
    {
        foreach (array_reverse($route->middleware()) as $middleware) {
            [$name, $modules] = array_pad(explode(':', is_string($middleware) ? $middleware : '', 2), 2, '');

            if (in_array($name, ['module', EnsureStorefrontPermission::class], true) && $modules !== '') {
                return explode(',', $modules);
            }
        }

        throw new LogicException('The route ' . $route->uri() . ' asks a second person and names no module, so nobody could be the one who decides.');
    }

    /** Whether the table can hold what a change needs: who decides it, what it is, when it stops counting and that it was used. */
    public static function rowsNameTheirChange(): bool
    {
        return Schema::hasColumns('approval_requests', ['permission', 'country', 'live_key', 'expires_at', 'used_at']);
    }

    /** Why this administrator may not decide the request, as the key of a sentence, or null when they may. */
    public function refusal(ApprovalRequest $request, Admin $admin): ?string
    {
        return match (true) {
            $this->isTheirOwn(request: $request, admin: $admin) => 'the_person_who_requested_cannot_approve',
            !$this->holdsAny(admin: $admin, modules: $this->modulesThatDecide(permission: $request->permission)) => 'this_request_belongs_to_a_module_you_do_not_manage',
            !$this->covers(admin: $admin, country: $this->countryOf(request: $request)) => 'this_request_belongs_to_a_market_you_do_not_manage',
            default => null,
        };
    }

    /**
     * The requests an administrator is shown: the ones they may decide, and the ones they asked for themselves.
     *
     * @return Builder<ApprovalRequest>
     */
    public function visibleTo(Admin $admin): Builder
    {
        return ApprovalRequest::query()->where(fn (Builder $visible): Builder => $visible
            ->where(fn (Builder $own): Builder => $own->where('requested_by_type', self::ASKED_BY_AN_ADMIN)->where('requested_by', $admin->getKey()))
            ->orWhere(fn (Builder $payouts): Builder => $this->narrowToThePayoutsTheyDecide(requests: $payouts, admin: $admin))
            ->orWhere(fn (Builder $changes): Builder => $this->narrowToTheChangesTheyDecide(requests: $changes, admin: $admin)));
    }

    /**
     * Whether somebody other than this administrator could decide what one of these modules decides for the whole platform.
     *
     * @param list<string> $modules
     */
    public function somebodyElseMayDecide(Admin $admin, array $modules): bool
    {
        return $this->activeAdministrators()->whereKeyNot($admin->getKey())->with('role')->get()
            ->contains(fn (Admin $other): bool => $this->holdsAny(admin: $other, modules: $modules) && $this->covers(admin: $other, country: null));
    }

    /** @return Builder<Admin> whoever can sign in, and so can ask or answer */
    public function activeAdministrators(): Builder
    {
        return Admin::query()->where('status', self::ACTIVE);
    }

    /**
     * The rule of the module middleware (`Helpers::module_permission_check`), asked of an administrator who need not be the one signed in.
     *
     * @param list<string> $modules
     */
    public function holdsAny(Admin $admin, array $modules): bool
    {
        if ((int) $admin->admin_role_id === self::MASTER_ROLE_ID) {
            return true;
        }

        $role = $admin->role;

        return (int) ($role->status ?? 0) === self::ACTIVE
            && array_intersect($modules, (array) json_decode((string) ($role->module_access ?? ''), true)) !== [];
    }

    private function isTheirOwn(ApprovalRequest $request, Admin $admin): bool
    {
        return $request->requested_by_type === self::ASKED_BY_AN_ADMIN && (int) $request->requested_by === (int) $admin->getKey();
    }

    private function covers(Admin $admin, ?string $country): bool
    {
        $countries = $this->scope->countriesOf(admin: $admin);

        return $countries === null || ($country !== null && in_array($country, $countries, true));
    }

    /** @return list<string> */
    private function modulesThatDecide(?string $permission): array
    {
        return $permission === null || $permission === '' ? [self::MODULE_OF_A_PAYOUT] : explode(',', $permission);
    }

    /** The market a request belongs to: the one it names, or the market of the shop that asked for its money. */
    private function countryOf(ApprovalRequest $request): ?string
    {
        return $request->requested_by_type === self::ASKED_BY_A_SELLER && $request->requested_by !== null
            ? $this->marketOfAShopsMoney(sellerId: $request->requested_by)
            : $request->country;
    }

    /**
     * `StaffCountryScope::coversEverySeller()`'s rule, asked of an administrator who need not be the one signed in: while no shop is granted
     * markets its money is the default storefront's, and once they are it is the one market the shop is granted, or nobody's in particular.
     */
    private function marketOfAShopsMoney(int|string $sellerId): ?string
    {
        return $this->sellerMarkets->enabled() ? $this->sellerMarkets->soleMarketOfShop(sellerId: $sellerId) : $this->markets->defaultCountry();
    }

    private function narrowToThePayoutsTheyDecide(Builder $requests, Admin $admin): Builder
    {
        if (!$this->holdsAny(admin: $admin, modules: [self::MODULE_OF_A_PAYOUT])) {
            return $requests->whereRaw('1 = 0');
        }

        $countries = $this->scope->countriesOf(admin: $admin);

        return $requests->whereNotNull('workflow')
            ->when(self::rowsNameTheirChange(), static fn (Builder $payouts): Builder => $payouts->whereNull('permission'))
            ->when($countries !== null, fn (Builder $scoped): Builder => $scoped->where('requested_by_type', self::ASKED_BY_A_SELLER)
                ->whereIn('requested_by', $this->shopsOfTheMarkets(countries: $countries)));
    }

    private function narrowToTheChangesTheyDecide(Builder $requests, Admin $admin): Builder
    {
        if (!self::rowsNameTheirChange()) {
            return $requests->whereRaw('1 = 0');
        }

        $countries = $this->scope->countriesOf(admin: $admin);
        $theirs = ApprovalRequest::query()->whereNotNull('permission')->distinct()->pluck('permission')
            ->filter(fn (string $permission): bool => $this->holdsAny(admin: $admin, modules: explode(',', $permission)));

        return $requests->whereIn('permission', $theirs->values()->all())
            ->when($countries !== null, static fn (Builder $scoped): Builder => $scoped->whereIn('country', $countries));
    }

    /**
     * @param list<string> $countries
     * @return list<int>
     */
    private function shopsOfTheMarkets(array $countries): array
    {
        return ApprovalRequest::query()->where('requested_by_type', self::ASKED_BY_A_SELLER)->whereNotNull('requested_by')->distinct()->pluck('requested_by')
            ->filter(fn ($sellerId): bool => in_array($this->marketOfAShopsMoney(sellerId: $sellerId), $countries, true))
            ->map(static fn ($sellerId): int => (int) $sellerId)->values()->all();
    }
}
