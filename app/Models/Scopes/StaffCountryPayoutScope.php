<?php

namespace App\Models\Scopes;

use App\Models\LegalEntity;
use App\Services\Marketplace\LedgerChain;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A ledger payout, or a shop's own withdrawal request, narrowed to the markets of the signed-in employee (GCC-14c; G-14, second criterion).
 *
 * A payout names a SELLER and no product and no order, so neither `StaffCountryProductRowScope` nor `StaffCountryOrderScope` can reach it:
 * the market of a payout is the market of the shop whose money it moves, which is `SellerMarketScope::soleMarketOfShop()`'s rule and is read
 * through `StaffCountryScope::sellerIdsOfPayoutsOfTheRequest()` rather than restated here.
 *
 * It narrows only a request the payouts SCREEN narrowed (`SUBJECT_PAYOUTS`), and that is deliberate rather than cautious: the five actions
 * of that screen move money, so each of them has to run on the real row -- `PayoutService` releases a reservation, writes a ledger entry and
 * marks a transfer failed -- and whether an employee may act at all is the guard's answer and not the model's. A payout outside the
 * employee's markets is refused by `StaffMarketplaceRoutes`; it is not quietly turned into a row that cannot be found.
 *
 * A withdrawal request of a shop (`SUBJECT_SELLER_WITHDRAWS`) is the same question about the same shop, so it is this scope asked for that subject.
 *
 * While the balances of a shop are told apart by company, a payout that names one belongs to that company's country and not to the shop's
 * (E-17.2): a shop that sells in two markets has no market of its own, and its payouts were nobody's.
 *
 * So it does nothing for the seller API that requests and cancels a payout, nothing for the queue, and nothing for a master admin or an
 * unrestricted employee -- no country is bound in any of those.
 */
final class StaffCountryPayoutScope implements Scope
{
    public function __construct(
        private readonly string $sellerIdColumn = 'seller_id',
        private readonly string $subject = StaffCountryScope::SUBJECT_PAYOUTS,
    ) {
    }

    public function apply(Builder $builder, Model $model): void
    {
        $scope = app(StaffCountryScope::class);
        $countries = $this->subject === StaffCountryScope::SUBJECT_PAYOUTS ? $scope->narrowedCountries(subject: $this->subject) : null;

        if ($countries === null || !StaffCountryScope::payoutsNameTheirCompany()) {
            $this->narrowToShops(builder: $builder, model: $model, sellerIds: $scope->sellerIdsOfPayoutsOfTheRequest(subject: $this->subject));

            return;
        }

        $company = $model->qualifyColumn(LedgerChain::ENTITY_COLUMN);

        $builder->where(fn (Builder $payout): Builder => $payout
            ->whereIn($company, LegalEntity::query()->whereIn('country', $countries)->select('id'))
            ->orWhere(function (Builder $ofNoCompany) use ($company, $model, $scope): void {
                $this->narrowToShops(builder: $ofNoCompany->whereNull($company), model: $model, sellerIds: $scope->sellerIdsOfPayoutsOfTheRequest(subject: $this->subject));
            }));
    }

    /** @param list<int>|null $sellerIds null is every shop */
    private function narrowToShops(Builder $builder, Model $model, ?array $sellerIds): void
    {
        if ($sellerIds === null) {
            return;
        }

        $sellerIds === []
            ? $builder->whereRaw('1 = 0')
            : $builder->whereIn($model->qualifyColumn($this->sellerIdColumn), $sellerIds);
    }
}
