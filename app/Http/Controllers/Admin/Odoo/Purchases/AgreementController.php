<?php

namespace App\Http\Controllers\Admin\Odoo\Purchases;

use App\Enums\DirectSupply\SupplyRole;
use App\Enums\SalesChannels\SalesChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Odoo\Purchases\AgreementRequest;
use App\Models\SupplyAgreement;
use App\Repositories\DirectSupply\DirectSupplyRepository;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\DirectSupply\SupplyAgreements;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Under which agreement the goods of a supplier are sold: bought and sold by the shop, or only brought to the customer for a commission. */
class AgreementController extends Controller
{
    use SaysWhyNot;

    public function __construct(
        private readonly SupplyAgreements $agreements,
        private readonly DirectSupplyRepository $supply,
    ) {
    }

    public function index(): View
    {
        return view('admin-views.odoo.purchases.agreements', [
            'agreements' => $this->supply->agreements(),
            'suppliers' => $this->supply->suppliers(),
            'companies' => $this->supply->companies(),
            'roles' => SupplyRole::cases(),
            'channels' => SalesChannel::cases(),
            'providers' => array_keys((array) config('fulfillment.providers', [])),
            'odooMaySend' => SupplySwitches::isOn(switch: SupplySwitches::ODOO_SENDS),
        ]);
    }

    public function store(AgreementRequest $request): RedirectResponse
    {
        return $this->done(fn () => $this->agreements->draft(data: $request->validated(), adminId: $this->adminId()), translate('agreement_was_drafted'));
    }

    public function approve(int $agreement): RedirectResponse
    {
        return $this->done(fn () => $this->agreements->approve(agreement: SupplyAgreement::findOrFail($agreement), adminId: $this->adminId()), translate('agreement_was_approved'));
    }

    public function withdraw(int $agreement): RedirectResponse
    {
        return $this->done(fn () => $this->agreements->withdraw(agreement: SupplyAgreement::findOrFail($agreement), adminId: $this->adminId()), translate('agreement_was_withdrawn'));
    }
}
