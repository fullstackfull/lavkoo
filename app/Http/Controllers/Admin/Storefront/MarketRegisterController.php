<?php

namespace App\Http\Controllers\Admin\Storefront;

use App\Enums\GlobalConstant;
use App\Http\Requests\Admin\Storefront\MarketRequest;
use App\Http\Requests\Admin\Storefront\NewMarketRequest;
use App\Http\Requests\Admin\Storefront\StorefrontDefaultRequest;
use App\Models\Market;
use App\Services\Address\AddressCountry;
use App\Services\Markets\CustomerEmailRule;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Markets\MarketSetup;
use App\Services\Markets\NewMarketAmounts;
use App\Services\Markets\UnitsOfTheCurrency;
use App\Services\Markets\WhatAMarketNeeds;
use App\Services\Storefront\StorefrontPermissionService;
use App\Services\Storefront\StorefrontResolver;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * The register of markets in the panel: the list, a new market, and the setup of one, step by step. It opens nothing. A market is marked ready and activated on
 * the page every storefront is, by the same people and through the same refusals.
 */
class MarketRegisterController extends StorefrontAdminController
{
    public function __construct(
        private readonly MarketSetup $setup,
        private readonly MarketRegisterWriter $register,
        private readonly MarketDraftFile $drafts,
        private readonly NewMarketAmounts $amounts,
        private readonly WhatAMarketNeeds $needs,
        private readonly CustomerEmailRule $customerEmail,
        private readonly UnitsOfTheCurrency $units,
    ) {
    }

    public function index(): View
    {
        $register = $this->setup->register();
        $mayAddAMarket = StorefrontPermissionService::canAddAMarket();

        return view('admin-views.storefronts.markets.index', [
            'registerIsOn' => $register['is_on'],
            'markets' => array_values(array_filter($register['markets'], static fn (array $market): bool => StorefrontPermissionService::canRead(country: $market['code']))),
            'mayAddAMarket' => $register['is_on'] && $mayAddAMarket,
            'mayLayDrafts' => $mayAddAMarket && $this->drafts->exists(),
        ]);
    }

    public function create(): View
    {
        abort_unless(StorefrontPermissionService::canAddAMarket(), 403);

        return view('admin-views.storefronts.markets.create', [
            ...$this->choices(),
            'countries' => array_column(AddressCountry::inTheLanguageOfThePage(countries: GlobalConstant::COUNTRIES), 'label', 'code'),
            'served' => StorefrontResolver::fromConfig()->countriesServed(),
        ]);
    }

    public function store(NewMarketRequest $request): RedirectResponse
    {
        return $this->attempt(
            step: fn (): Market => $this->register->add(attributes: $request->attributesOfTheNewMarket(codeOfASecondShop: $this->setup->nextCodeOfASecondShop()), by: $request->person()),
            done: 'the_market_was_added_as_a_draft_and_sells_nothing',
            next: static fn (Market $market): RedirectResponse => redirect()->route('admin.storefronts.markets.setup', [$market->code, 'money']),
        );
    }

    public function show(string $country, string $step = MarketSetup::REVIEW): View
    {
        $code = strtoupper($country);
        abort_unless($this->setup->exists(code: $code) && isset(MarketSetup::STEPS[$step]) && StorefrontPermissionService::canRead(country: $code), 404);

        $setup = $this->setup->of(code: $code);

        return view('admin-views.storefronts.markets.setup', [
            'setup' => $setup,
            'notes' => $setup['is_shipped'] ? [] : $this->drafts->notesOf($code),
            'step' => $step,
            'screens' => $this->setup->screensOf(step: $step),
            'mayWriteTheLegalSide' => StorefrontPermissionService::canFor(permission: StorefrontPermissionService::LEGAL_WRITE, country: $code),
            'mayApproveTheLegalSide' => StorefrontPermissionService::canFor(permission: StorefrontPermissionService::LEGAL_APPROVE, country: $code),
            ...$this->choices(),
            ...match ($step) {
                'money' => ['amounts' => $this->amounts->of($code), 'units' => $this->units->areTwoIn($code) ? ['prices' => $this->units->ofThePrices($code), 'partners' => $this->units->ofEachPartner($code), 'agree' => $this->units->agreeIn($code)] : null],
                MarketSetup::REVIEW => ['needs' => $setup['is_shipped'] || $setup['is_retired'] ? [] : $this->needs->besidesTheOpening($code)],
                'company_and_tax' => $this->setup->companyAndTaxOf(code: $code),
                'payment_and_shipping' => $this->setup->paymentAndShippingOf(code: $code),
                'language_and_places' => ['customerEmail' => $this->customerEmail->of($code)],
                'theme' => ['theme' => $this->setup->themeOf(code: $code)],
                'stock_prices_and_products' => $this->setup->stockAndProductsOf(code: $code),
                default => [],
            },
        ]);
    }

    public function update(MarketRequest $request, string $country): RedirectResponse
    {
        $market = $this->setup->of(code: strtoupper($country))['market'];

        return $this->attempt(
            step: fn (): Market => $this->register->change(
                code: $country,
                changes: $request->attributesOfTheMarket(phone: $market['phone'] ?? null, postalCodePattern: $market['postal_code_pattern'] ?? null),
                by: $request->person(),
            ),
            done: 'the_market_was_changed',
        );
    }

    public function retire(StorefrontDefaultRequest $request, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn (): Market => $this->register->retire(code: $country, by: $request->person(), reason: $request->reason()),
            done: 'the_market_was_retired_and_everything_sold_there_can_still_be_read',
        );
    }

    public function restore(StorefrontDefaultRequest $request, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn (): Market => $this->register->restore(code: $country, by: $request->person(), reason: $request->reason()),
            done: 'the_market_was_taken_back_and_is_in_the_state_it_was_left_in',
        );
    }

    public function delete(StorefrontDefaultRequest $request, string $country): RedirectResponse
    {
        return $this->attempt(
            step: function () use ($request, $country): void {
                $this->register->delete(code: $country, by: $request->person(), reason: $request->reason());
            },
            done: 'the_market_was_deleted_because_nothing_named_it',
            next: static fn (): RedirectResponse => redirect()->route('admin.storefronts.markets.index'),
        );
    }

    /** @return array{timezones: list<string>, languages: array<string, string>} */
    private function choices(): array
    {
        return [
            'timezones' => array_values(array_filter(DateTimeZone::listIdentifiers(), static fn (string $zone): bool => str_contains($zone, '/'))),
            'languages' => $this->setup->languages(),
        ];
    }
}
