<?php

namespace App\Http\Controllers\Admin\Storefront;

use App\Http\Requests\Admin\Storefront\CustomerEmailRequest;
use App\Http\Requests\Admin\Storefront\MarketAmountsRequest;
use App\Http\Requests\Admin\Storefront\UnitsOfTheCurrencyRequest;
use App\Services\Markets\CustomerEmailRule;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\Drafts\MarketDrafts;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\NewMarketAmounts;
use App\Services\Markets\UnitsOfTheCurrency;
use App\Services\Storefront\LifecycleActor;
use App\Services\Storefront\StorefrontPermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** The markets this shop prepares: what laying them as drafts would change, and the button that lays them. A shop that prepares none has no such page. */
class MarketDraftController extends StorefrontAdminController
{
    public function __construct(private readonly MarketDraftFile $file, private readonly MarketDrafts $drafts)
    {
    }

    public function index(): View
    {
        $this->authorizeTheDrafts();
        $plan = $this->drafts->plan();

        return view('admin-views.storefronts.markets.drafts', [
            'registerIsOn' => MarketRegister::isEnabled(),
            'plan' => $plan,
            'somethingWouldChange' => collect($plan)->contains(static fn (array $market): bool => $market['what'] !== MarketDrafts::STAYS),
        ]);
    }

    public function lay(): RedirectResponse
    {
        $this->authorizeTheDrafts();

        return $this->attempt(
            step: fn (): array => $this->drafts->lay(by: LifecycleActor::nameOf(auth('admin')->user())),
            done: 'the_drafts_were_laid_and_no_market_was_opened',
        );
    }

    public function giveAmounts(MarketAmountsRequest $request, NewMarketAmounts $amounts, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn () => $amounts->give(storefront: $country, amounts: $request->amounts(), by: $request->person()),
            done: 'the_amounts_of_the_market_were_saved',
        );
    }

    public function decideTheCustomersEmail(CustomerEmailRequest $request, CustomerEmailRule $rule, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn () => $rule->decide(storefront: $country, rule: $request->rule(), by: $request->person()),
            done: 'the_rule_of_the_customers_email_was_saved',
        );
    }

    public function decideTheUnits(UnitsOfTheCurrencyRequest $request, UnitsOfTheCurrency $units, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn () => $units->decide(storefront: $country, ofThePrices: $request->unitOfThePrices(), partners: $request->unitsOfThePartners(), by: $request->person()),
            done: 'the_units_of_the_currency_were_saved_and_no_amount_was_changed',
        );
    }

    private function authorizeTheDrafts(): void
    {
        abort_unless($this->file->exists(), 404);
        abort_unless(StorefrontPermissionService::canAddAMarket(), 403);
    }
}
