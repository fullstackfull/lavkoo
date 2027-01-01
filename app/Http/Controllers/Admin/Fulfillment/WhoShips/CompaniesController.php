<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Services\Fulfillment\Centre\CompaniesOfTheShop;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\ProductCountry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The companies of the shop with their accounts. A new account has no work, no road and no open operation. */
class CompaniesController extends WhoShipsController
{
    public function index(CompaniesOfTheShop $companies, LogisticsRights $rights, StaffCountryScope $scope): View
    {
        return view('admin-views.fulfillment.who-ships.index', [
            'companies' => $companies->all(), 'mayOpen' => $rights->may(right: LogisticsRight::Accounts), 'mayReadRules' => !$scope->restricts(),
        ]);
    }

    public function store(Request $request, ProviderRegistry $registry): RedirectResponse
    {
        $asked = $request->validate([
            'branch' => ['required', 'string', 'regex:/^[a-z0-9_]+:[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['required', Rule::enum(CarrierEnvironment::class)],
            'storefront_country' => ['nullable', Rule::in(ProductCountry::offered())],
        ]);
        [$carrier, $branch] = explode(':', $asked['branch'], 2);
        if ($registry->describe($carrier)?->branch($branch) === null) {
            throw ValidationException::withMessages(['branch' => translate('this_company_has_no_such_branch')]);
        }
        $account = CarrierAccountBook::of($carrier)->open(
            name: $asked['name'], branch: $branch, environment: CarrierEnvironment::from($asked['environment']), facts: ['storefront_country' => $asked['storefront_country'] ?? null],
        );

        return redirect()->route('admin.fulfillment-providers.who-ships.account', [$carrier, $account->id]);
    }
}
