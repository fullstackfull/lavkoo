<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\OdooTaxRule;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Taxes\TaxCompanies;
use App\Services\Odoo\Taxes\TaxFile;
use App\Services\Odoo\Taxes\TaxProposals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What was found in the sources for the country of a company: proposals that decide nothing until a person takes them over, reads them and approves them. */
class OdooTaxSourcesController extends Controller
{
    public function __construct(private readonly TaxCompanies $companies, private readonly TaxProposals $proposals)
    {
    }

    public function index(Request $request): View
    {
        $entity = TaxFile::isReady() ? $this->companies->toShow($request->input(TaxCompanies::COMPANY)) : null;
        if ($entity === null) {
            return view('admin-views.accounting.odoo.taxes.nothing-yet', ['isReady' => TaxFile::isReady()]);
        }

        $leads = collect($this->proposals->leadsOf($entity->country));

        return view('admin-views.accounting.odoo.taxes.sources', [
            'companies' => $this->companies->all(),
            'entity' => $entity,
            'mayBringIn' => $this->companies->worksWithAll(),
            'proposals' => OdooTaxRule::query()->withoutGlobalScope(StaffCountryCompanyRowScope::class)
                ->where('legal_entity_id', OdooTaxRule::REGISTER)->where('country', $entity->country)->orderBy('id')->get(),
            'taken' => OdooTaxRule::query()->where('legal_entity_id', $entity->id)->pluck('code')->flip(),
            'leads' => $leads->groupBy('topic'),
            'readings' => $leads->countBy('reading'),
        ]);
    }

    public function bringIn(Request $request): RedirectResponse
    {
        $this->companies->toChange($request->input(TaxCompanies::COMPANY));
        $this->proposals->bringIn();
        SafeToast::success(translate('tax_saved'));

        return back();
    }
}
