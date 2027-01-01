<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoChoiceRule;
use App\Models\OtoGoodsKind;
use App\Models\OtoGoodsLimit;
use Illuminate\Support\Collection;

/**
 * Which of the offers a parcel may be sent with, best first.
 *
 * First what cannot be: a carrier the owner did not allow for this shop, market, warehouse and destination; one that is not known to take such goods; one
 * that takes less cash or value than this parcel has; one whose price is in other money. Only then are the rest ranked. Without a rule nothing is
 * allowed, and a shop that sends perfume learns from an empty list and not from a carrier's refusal at the door.
 */
class OtoChoice
{
    /**
     * @param Collection<int, OtoOffer> $offers
     * @param array{account_id: int, shop_id: int|null, market: string|null, pickup_code: string, destination_country: string, category_ids: list<int>, cash: float, value: float, currency: string} $parcel
     * @return array{allowed: list<OtoOffer>, left_out: list<array{offer: OtoOffer, reason: string}>, rule: OtoChoiceRule|null}
     */
    public function among(Collection $offers, array $parcel): array
    {
        $rule = $this->ruleFor($parcel);
        $kinds = $parcel['category_ids'] === [] ? [] : OtoGoodsKind::whereIn('category_id', $parcel['category_ids'])->distinct()->pluck('kind')->all();
        $taken = $kinds === [] ? collect() : OtoGoodsLimit::where('oto_account_id', $parcel['account_id'])->whereIn('kind', $kinds)->where('is_taken', true)->get(['carrier_code', 'kind']);
        $own = $offers->filter(static fn (OtoOffer $offer): bool => $offer->contract === OtoOffer::OWN)->map(self::sameService(...))->all();

        $allowed = [];
        $leftOut = [];
        foreach ($offers as $offer) {
            $takes = $taken->where('carrier_code', $offer->carrier)->pluck('kind')->all();
            $reason = match (true) {
                $rule === null => 'oto_no_rule_allows_a_carrier',
                in_array($offer->carrier, (array) $rule->direct_carriers, true) => 'oto_this_carrier_is_used_directly',
                !in_array($offer->carrier, $rule->carriers, true) => 'oto_this_carrier_is_not_allowed',
                array_diff($kinds, $takes) !== [] => 'oto_this_carrier_is_not_known_to_take_these_goods',
                $offer->currency !== $parcel['currency'] => 'oto_this_price_is_in_other_money',
                $parcel['cash'] > 0 && ($offer->mostCash === null || $offer->mostCash < $parcel['cash']) => 'oto_this_carrier_takes_less_cash',
                $offer->mostValue !== null && $offer->mostValue > 0 && $offer->mostValue < $parcel['value'] => 'oto_this_carrier_takes_less_value',
                $offer->contract === OtoOffer::OF_OTO && in_array(self::sameService($offer), $own, true) => 'oto_the_own_contract_offers_the_same',
                default => null,
            };
            $reason === null ? $allowed[] = $offer : $leftOut[] = ['offer' => $offer, 'reason' => $reason];
        }

        return ['allowed' => $rule === null ? [] : $this->ranked($allowed, $rule, $parcel['cash']), 'left_out' => $leftOut, 'rule' => $rule];
    }

    /** The rule that says the most about this parcel; of two that say as much, the one written first. */
    private function ruleFor(array $parcel): ?OtoChoiceRule
    {
        $facts = ['shop_id' => $parcel['shop_id'], 'market' => $parcel['market'], 'pickup_location_code' => $parcel['pickup_code'], 'destination_country' => $parcel['destination_country']];

        return OtoChoiceRule::where('oto_account_id', $parcel['account_id'])->where('is_used', true)->orderBy('id')->get()
            ->filter(static fn (OtoChoiceRule $rule): bool => collect($facts)->every(static fn (mixed $fact, string $column): bool => $rule->{$column} === null || $rule->{$column} === $fact))
            ->sortByDesc(static fn (OtoChoiceRule $rule): int => collect($facts)->keys()->filter(static fn (string $column): bool => $rule->{$column} !== null)->count())
            ->first();
    }

    /** @param list<OtoOffer> $offers @return list<OtoOffer> */
    private function ranked(array $offers, OtoChoiceRule $rule, float $cash): array
    {
        $order = array_flip(array_values($rule->carriers));
        $cost = static fn (OtoOffer $offer): float => $offer->costs($cash);
        $day = static fn (OtoOffer $offer): string => $offer->promisedOn ?? '9999-12-31';
        $by = match ($rule->rank_by) {
            OtoChoiceRule::FASTEST => static fn (OtoOffer $offer): array => [$day($offer), $cost($offer), $offer->optionId],
            OtoChoiceRule::OWN_ORDER => static fn (OtoOffer $offer): array => [$order[$offer->carrier], $cost($offer), $offer->optionId],
            default => static fn (OtoOffer $offer): array => [$cost($offer), $day($offer), $offer->optionId],
        };
        usort($offers, static fn (OtoOffer $first, OtoOffer $second): int => $by($first) <=> $by($second));

        return $offers;
    }

    private static function sameService(OtoOffer $offer): string
    {
        return implode('|', [$offer->carrier, $offer->service, $offer->delivery]);
    }
}
