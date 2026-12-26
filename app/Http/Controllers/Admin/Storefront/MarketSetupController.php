<?php

namespace App\Http\Controllers\Admin\Storefront;

use App\Http\Requests\Admin\Storefront\MarketCompanyRequest;
use App\Http\Requests\Admin\Storefront\MarketConfirmationRequest;
use App\Http\Requests\Admin\Storefront\MarketTaxRequest;
use App\Models\InventoryLocation;
use App\Services\Markets\MarketConfirmations;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\NewMarketBalances;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\Storefront\LifecycleActor;
use App\Services\Storefront\SellingCompanyWriter;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontLegalReview;
use App\Services\Storefront\StorefrontTaxApproval;
use App\Services\Storefront\StorefrontTaxWriter;
use Closure;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

/**
 * The parts of the setup of a market that had no screen: its company and its tax, what was confirmed for it, its first shelf and its balances. They are taken
 * for a market that was added from the panel; one the configuration describes goes on being prepared the way it always was.
 */
class MarketSetupController extends StorefrontAdminController
{
    public function writeCompany(MarketCompanyRequest $request, SellingCompanyWriter $companies, string $country): RedirectResponse
    {
        return $this->attemptForItsCountry(
            storefront: $country,
            step: fn (string $sellsIn) => $companies->write(country: $sellsIn, values: $request->validated(), isActive: true, by: $request->person()),
            done: 'the_company_was_saved',
        );
    }

    public function writeTax(MarketTaxRequest $request, StorefrontTaxWriter $taxes, string $country): RedirectResponse
    {
        return $this->attemptForItsCountry(
            storefront: $country,
            step: fn (string $sellsIn) => $taxes->write(country: $sellsIn, type: $request->validated('type'), rates: $request->rates(), isIncluded: $request->boolean('is_included'), by: $request->person()),
            done: 'the_tax_was_saved_and_waits_for_its_approval',
        );
    }

    public function approveTax(MarketConfirmationRequest $request, StorefrontTaxApproval $approval, string $country): RedirectResponse
    {
        return $this->attemptForItsCountry(
            storefront: $country,
            step: fn (string $sellsIn) => $approval->approve(country: $sellsIn, decision: (string) $request->validated('decision'), approvedBy: $request->validated('confirmed_by'), reference: $request->validated('reference')),
            done: 'the_approval_of_the_tax_is_on_record',
        );
    }

    public function recordLegalReview(MarketConfirmationRequest $request, StorefrontLegalReview $review, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn () => MarketRegister::added($country) ? $review->record(
                country: $country,
                reviewedBy: $request->validated('confirmed_by'),
                reference: $request->validated('reference'),
                reviewedOn: $request->validated('confirmed_on'),
                textHashes: $request->textHashes(),
            ) : throw new InvalidArgumentException('This market was not added from the panel: the review of its texts is recorded where it always was.'),
            done: 'the_review_of_the_legal_texts_is_on_record',
        );
    }

    public function confirm(MarketConfirmationRequest $request, MarketConfirmations $confirmations, string $country, string $kind): RedirectResponse
    {
        return $this->attempt(
            step: fn () => $confirmations->record(
                kind: $kind,
                storefront: $country,
                confirmedBy: $request->validated('confirmed_by'),
                reference: $request->validated('reference'),
                confirmedOn: $request->validated('confirmed_on'),
                by: $request->person(),
                shippingMethodId: $request->integer('shipping_method_id') ?: null,
            ),
            done: 'the_confirmation_is_on_record',
        );
    }

    public function withdrawConfirmation(MarketConfirmations $confirmations, string $country, string $kind): RedirectResponse
    {
        return $this->attempt(
            step: fn (): bool => $confirmations->withdraw(kind: $kind, storefront: $country, by: $this->person()),
            done: static fn (bool $wasThere): string => $wasThere ? 'the_confirmation_was_withdrawn' : 'there_was_no_confirmation_so_nothing_changed',
        );
    }

    public function makeShelf(InventoryLocationService $locations, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn (): InventoryLocation => MarketRegister::added($country) ? $locations->ensureOwnWarehouseFor($country) ?? throw new InvalidArgumentException('A warehouse cannot name its market yet: storefronts are off, or the migrations have not run.')
                : throw new InvalidArgumentException('This market was not added from the panel: its warehouse is made where it always was.'),
            done: 'the_market_has_a_warehouse_of_its_own',
        );
    }

    public function openBalances(NewMarketBalances $balances, string $country): RedirectResponse
    {
        return $this->attempt(
            step: fn () => $balances->open(storefront: $country, by: $this->person()),
            done: 'the_wallets_and_the_points_of_the_market_are_open',
        );
    }

    /**
     * A company and its tax are of the country, for every shop in it, so a second shop that was added in a country of the configuration changes neither.
     *
     * @param Closure(string): mixed $step takes the country the market stands in
     */
    private function attemptForItsCountry(string $storefront, Closure $step, string $done): RedirectResponse
    {
        $sellsIn = StorefrontCountry::of($storefront);

        return $this->attempt(
            step: static fn (): mixed => MarketRegister::added($sellsIn)
                ? $step($sellsIn)
                : throw new InvalidArgumentException("{$sellsIn} was not added from the panel: its company and its tax are prepared the way it always was."),
            done: $done,
        );
    }

    private function person(): string
    {
        return LifecycleActor::nameOf(auth('admin')->user());
    }
}
