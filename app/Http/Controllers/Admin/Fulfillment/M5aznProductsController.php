<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Providers\M5azn\M5aznProductImporter;
use App\Services\Fulfillment\Providers\M5azn\SuppliedProducts;
use App\Services\Fulfillment\Support\ImportInWords;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M5AZN: the products it supplies to one of its accounts, their cost against our selling price, and price history. */
class M5aznProductsController extends Controller
{
    public function __construct(
        private readonly M5aznProductImporter $importer,
        private readonly SuppliedProducts $supplied,
        private readonly StaffCountryScope $staffScope,
    ) {
        // Slice 6 of the staff country scopes (GCC-14c): what an account supplies becomes a product of the country the account is of, so its
        // catalogue belongs to that country, and the platform-wide account's to nobody who works with some countries only. Inert while the switch
        // is off.
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $page = $this->pageOf($request);
        $supplied = $this->supplied->of(account: $page->configOf(ProviderCode::M5azn), status: $request->string('status')->toString(), asked: $request->string('q')->trim()->toString());

        return view('admin-views.fulfillment.m5azn-products', $supplied + [
            'page' => $page,
            'accountChoices' => AccountOfThePage::choices(withThePlatformWideOne: !$this->staffScope->restricts()),
        ]);
    }

    public function import(Request $request, int $item): RedirectResponse
    {
        $this->supplied->itemsOf($this->pageOf($request)->configOf(ProviderCode::M5azn))->findOrFail($item);
        ImportInWords::one($this->importer->import($item, auth('admin')->id(), force: $request->boolean('force')));

        return back();
    }

    public function importAll(Request $request): RedirectResponse
    {
        ImportInWords::many($this->importer->importPending(actorId: auth('admin')->id(), account: $this->pageOf($request)->of(ProviderCode::M5azn)));

        return back();
    }

    private function pageOf(Request $request): AccountOfThePage
    {
        return AccountOfThePage::in($request) ?? abort(404);
    }
}
