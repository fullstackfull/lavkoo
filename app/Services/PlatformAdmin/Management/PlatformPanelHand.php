<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\Admin;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Theme\ThemeBannerLink;
use App\Services\Theme\ThemeStorefrontSelection;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;

/**
 * Lets the services of the panel work for an admin of the platform app as they work for that same employee in the panel (F-036, F-037).
 *
 * Those services ask who the employee is, which modules their role holds and which markets they work with, and all three questions are asked of the
 * panel's own guard. So the employee is named to that guard for the length of one piece of work and taken off it again, whatever became of the work:
 * no session is opened, and no route of the panel accepts the token that led here. What the phone may do is then the NARROWER of two answers -- the
 * capability of the grant, which the route asked for, and the module of the employee's own role, which is asked for here.
 */
final class PlatformPanelHand
{
    public const CATALOG = 'catalog';

    public const ORDERS = 'orders';

    public const MARKETING = 'marketing';

    public const SUPPORT = 'people';

    public const THEMES = 'themes_and_addons';

    public const COSTS = 'operational_costs';

    public function __construct(
        private readonly AuthFactory $guards,
        private readonly StaffModuleAccess $access,
        private readonly StaffCountryScope $scope,
    ) {
    }

    /**
     * @template TResult
     *
     * @param Closure(): TResult $work
     * @param bool $isPublishing the one kind of work that may change what a theme shows customers; every other is held to its draft
     *
     * @return TResult
     *
     * @throws PlatformAdminApiException when the employee's own role does not hold the module in this market
     */
    public function carry(Request $request, string $market, string $module, Closure $work, bool $isPublishing = false): mixed
    {
        $admin = $this->employee(request: $request);
        $guard = $this->guards->guard('admin');

        if (!$this->access->inCountry(admin: $admin, country: $market, permissions: [$module])) {
            throw PlatformAdminApiException::panelPermissionMissing(module: $module);
        }

        $before = $guard->hasUser() ? $guard->user() : null;
        $guard->setUser($admin);
        $this->scope->bind(request: $request, admin: $admin);
        $request->merge([ThemeStorefrontSelection::REQUEST_KEY => $market]);
        $request->attributes->set(ThemeBannerLink::DRAFT_ONLY, !$isPublishing);

        try {
            return $work();
        } finally {
            $request->attributes->remove(ThemeBannerLink::DRAFT_ONLY);
            $before === null ? $guard->forgetUser() : $guard->setUser($before);
        }
    }

    /** @return list<string> the markets of this operator in which the employee's own role holds the module */
    public function marketsHolding(Request $request, string $module): array
    {
        $admin = $this->employee(request: $request);

        return array_values(array_filter(
            PlatformAdminPrincipal::fromRequest(request: $request)->markets,
            fn (string $market): bool => $this->access->inCountry(admin: $admin, country: $market, permissions: [$module]),
        ));
    }

    /** The whole row and its role: the token was judged on a few columns of it, and the panel asks for the others. */
    private function employee(Request $request): Admin
    {
        return Admin::query()->with('role')->findOrFail(PlatformAdminPrincipal::fromRequest(request: $request)->adminId());
    }
}
