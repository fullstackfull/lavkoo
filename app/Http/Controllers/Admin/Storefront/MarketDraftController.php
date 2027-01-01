<?php

namespace App\Http\Controllers\Admin\Storefront;

use App\Http\Requests\Admin\Storefront\MarketAmountsRequest;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\Drafts\MarketDrafts;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\NewMarketAmounts;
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

    private function authorizeTheDrafts(): void
    {
        abort_unless($this->file->exists(), 404);
        abort_unless(StorefrontPermissionService::canAddAMarket(), 403);
    }
}
