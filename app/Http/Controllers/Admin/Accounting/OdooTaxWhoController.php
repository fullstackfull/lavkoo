<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\Odoo\TaxRegistrationState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OdooTaxAnswerRequest;
use App\Models\LegalEntity;
use App\Models\OdooTaxPartyRegistration;
use App\Models\OdooTaxPartySeat;
use App\Models\OdooTaxSellingCompany;
use App\Models\Seller;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Taxes\Who\PartySeats;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use App\Services\Odoo\Taxes\Who\TaxShops;
use App\Services\Odoo\Taxes\Who\WhoSellsAndOwes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Who sells in each shop, who pays the tax of each channel and of the goods of sellers, and which side works it out: every option open, and the owner's to choose. */
class OdooTaxWhoController extends Controller
{
    public function __construct(private readonly TaxShops $shops, private readonly WhoSellsAndOwes $who, private readonly TaxAnswers $answers)
    {
    }

    public function index(Request $request): View
    {
        if (!WhoSellsAndOwes::isReady()) {
            return view('admin-views.accounting.odoo.taxes.nothing-yet', ['isReady' => false]);
        }
        $country = $this->shops->country($request->input('country'));

        return view('admin-views.accounting.odoo.taxes.who', $this->who->pageOf(country: $country, day: now()->toDateString()) + [
            'countries' => $this->shops->countries(),
            'entity' => LegalEntity::query()->where('country', $country)->first(),
        ]);
    }

    /** Adds a company that could sell in a shop. It sells nothing until it is chosen. */
    public function company(Request $request): RedirectResponse
    {
        $country = $this->country($request);
        $said = $request->validate([
            'storefront' => ['required', Rule::in($this->shops->shopsOf($country))],
            'legal_name' => ['required', 'string', 'max:190'],
            'registered_in' => ['nullable', 'alpha', 'size:2', 'uppercase'],
            'books_company' => ['nullable', 'integer', Rule::exists('legal_entities', 'id')->where('country', $country)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->who->addCompany(
            country: $country,
            values: [
                'storefront' => $said['storefront'],
                'legal_name' => $said['legal_name'],
                'registered_in' => $said['registered_in'] ?? null,
                'legal_entity_id' => $said['books_company'] ?? null,
                'note' => $said['note'] ?? null,
            ],
            by: $request->user('admin'),
        );

        return $this->saved();
    }

    public function choose(Request $request): RedirectResponse
    {
        $country = $this->country($request);
        $said = $request->validate([
            'storefront' => ['required', Rule::in($this->shops->shopsOf($country))],
            'company' => ['nullable', 'integer', Rule::exists('odoo_tax_selling_companies', 'id')->where('country', $country)->where('storefront', $request->input('storefront'))],
            'begins_on' => ['required', 'date_format:Y-m-d'],
        ]);

        return $this->said($this->answers->write(
            about: TaxAnswers::SELLING_COMPANY,
            country: $country,
            answer: (string) ($said['company'] ?? TaxAnswers::NOT_DECIDED),
            day: $said['begins_on'],
            by: $request->user('admin'),
            of: ['storefront' => $said['storefront']],
        ));
    }

    /** The registration of a seller, or of a company that is not in the books; a company of the books has its own file. */
    public function register(Request $request): RedirectResponse
    {
        $country = $this->country($request);
        $isSeller = $request->input('party') === OdooTaxPartyRegistration::SELLER;
        $said = $request->validate([
            'party' => ['required', Rule::in([OdooTaxPartyRegistration::SELLER, OdooTaxPartyRegistration::COMPANY])],
            'party_id' => ['required', 'integer', $isSeller ? Rule::exists('sellers', 'id') : Rule::exists('odoo_tax_selling_companies', 'id')->where('country', $country)],
            'registered_for' => ['nullable', 'alpha', 'size:2', 'uppercase'],
            'state' => ['required', Rule::enum(TaxRegistrationState::class)],
            'number' => ['nullable', 'required_if:state,' . TaxRegistrationState::Registered->value, 'string', 'max:64'],
            'begins_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:begins_on'],
            'evidence' => ['nullable', 'string', 'max:500'],
        ]);
        $this->who->register(
            country: $isSeller ? $country : ($said['registered_for'] ?? $country),
            values: array_diff_key($said, ['registered_for' => null]),
            by: $request->user('admin'),
        );

        return $this->saved();
    }

    public function channel(OdooTaxAnswerRequest $request): RedirectResponse
    {
        $country = $this->country($request);
        $said = $request->validated();
        $isSplit = $said['answer'] === TaxAnswers::SPLIT;
        $isChanged = $this->who->answerForAChannel(
            country: $country,
            channel: $said['channel'],
            answer: $said['answer'],
            parts: $isSplit ? ($said['parts'] ?? []) : [],
            day: $said['begins_on'],
            reason: $said['because'] ?? null,
            by: $request->user('admin'),
        );

        return $this->said($isChanged);
    }

    public function sellers(OdooTaxAnswerRequest $request): RedirectResponse
    {
        $country = $this->country($request);
        $said = $request->validated();

        return $this->said($this->answers->write(
            about: TaxAnswers::SELLER_GOODS,
            country: $country,
            answer: $said['answer'],
            day: $said['begins_on'],
            by: $request->user('admin'),
            of: ['storefront' => $said['storefront'] ?? '', 'seller_id' => (int) ($said['seller_id'] ?? 0)],
            reason: $said['because'] ?? null,
        ));
    }

    /** Where a seller is, from the page of the shop. A supplier has the same field in its own form. */
    public function seat(Request $request, int $seller, PartySeats $seats): RedirectResponse
    {
        $said = $request->validate([PartySeats::FIELD => PartySeats::CHECK]);
        $seats->write(party: OdooTaxPartySeat::SELLER, partyId: Seller::query()->findOrFail($seller)->id, country: $said[PartySeats::FIELD] ?? null, by: $request->user('admin'));

        return $this->saved();
    }

    public function side(Request $request): RedirectResponse
    {
        $country = $this->country($request);
        $said = $request->validate(['side' => ['required', Rule::in(TaxAnswers::SIDES)], 'begins_on' => ['required', 'date_format:Y-m-d']]);

        return $this->said($this->answers->write(about: TaxAnswers::SIDE, country: $country, answer: $said['side'], day: $said['begins_on'], by: $request->user('admin')));
    }

    /** What changes something has to name its country. */
    private function country(Request $request): string
    {
        abort_if(blank($request->input('country')), 404);

        return $this->shops->country($request->input('country'));
    }

    private function said(bool $isChanged): RedirectResponse
    {
        if ($isChanged) {
            return $this->saved();
        }
        SafeToast::info(translate('tax_answer_stands_already'));

        return back();
    }

    private function saved(): RedirectResponse
    {
        SafeToast::success(translate('tax_saved'));

        return back();
    }
}
