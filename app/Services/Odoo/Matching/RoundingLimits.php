<?php

namespace App\Services\Odoo\Matching;

use App\Models\Odoo\Matching\MatchingLimit;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;

/** The roundings that two people let pass. There is none until they do. */
class RoundingLimits
{
    /** A limit is for rounding. More than this many of the smallest coin is a difference, whoever agrees to it. */
    private const MOST_COINS = 100;

    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /** @return array<string, array{id: int, amount: string}> by currency */
    public function of(OdooScope $scope, string $kind): array
    {
        return $this->inForce($scope)->where('kind', $kind)->mapWithKeys(static fn (MatchingLimit $limit): array => [$limit->currency => ['id' => (int) $limit->id, 'amount' => Money::of((string) $limit->amount)->toStorage()]])->all();
    }

    /** @return Collection<int, MatchingLimit> */
    public function inForce(OdooScope $scope): Collection
    {
        return MatchingLimit::query()->where('odoo_scope_id', $scope->id)->whereNull('ended_at')->orderBy('kind')->orderBy('currency')->orderBy('id')->get();
    }

    /** @throws MatchingRefused */
    public function check(string $currency, string $amount): string
    {
        $decimals = $this->currencies->decimalsOf($currency);
        $limit = Money::of($amount);
        $most = Money::of(self::MOST_COINS)->dividedBy(10 ** $decimals);
        if (!$limit->isPositive() || $limit->compareTo($most) > 0 || !$limit->round($decimals)->equals($limit)) {
            throw new MatchingRefused(translate('a_limit_of_rounding_is_more_than_nothing_and_at_most') . ' ' . amountWithCode(amount: $most->toScale($decimals), currencyCode: $currency));
        }

        return $limit->toStorage();
    }

    /** The one before ends, and stays to be read beside whatever it let pass. */
    public function put(MatchingProposal $proposal, int $approvedBy): void
    {
        ['kind' => $kind, 'currency' => $currency, 'amount' => $amount] = $proposal->asked;
        MatchingLimit::query()->where(['odoo_scope_id' => $proposal->odoo_scope_id, 'kind' => $kind, 'currency' => $currency])->whereNull('ended_at')->update(['ended_at' => now()]);
        MatchingLimit::query()->create([
            'odoo_scope_id' => $proposal->odoo_scope_id, 'kind' => $kind, 'currency' => $currency, 'amount' => $amount, 'why' => $proposal->why,
            'proposed_by' => $proposal->proposed_by, 'approved_by' => $approvedBy, 'approved_at' => now(),
        ]);
    }
}
