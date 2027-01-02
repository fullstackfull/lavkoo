<?php

namespace App\Services\Fulfillment\Decision\Trying;

use App\Services\Fulfillment\Decision\Data\Candidate;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\Prices\ContractTariff;
use App\Services\Fulfillment\Decision\Rules\OwnersRule;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\Rules\VersionOfTheRules;
use App\Services\Fulfillment\Decision\WhoMayCarry;
use App\Services\Fulfillment\Decision\WhoShipsByTheOwnersRules;
use Brick\Math\BigDecimal;

/** Shows what rules would do, saved or not and whether or not they are switched on. It keeps nothing, books nothing and asks no company. */
final readonly class TryingTheRules
{
    public function __construct(private OwnersRules $rules, private WhoShipsByTheOwnersRules $decision, private WhoMayCarry $who, private SamplesOfParcels $samples)
    {
    }

    /** @param int|null $version an older one; the newest where nobody says */
    public function tryOrder(ParcelAsked $parcel, ?int $version = null): TriedOrder
    {
        $answer = $this->decision->decideBy($version === null ? $this->rules->current() : $this->rules->version($version), $parcel);
        $lookedUp = $answer->chosen === null ? null : $this->who->lookUpPrice($answer->chosen, $parcel);
        $price = $lookedUp?->price;
        [$cash, $currency] = [$parcel->payment->cash, $parcel->payment->cashCurrency];
        $isComparable = $price !== null && $price->currency === $currency;

        return new TriedOrder(
            parcel: $parcel,
            answer: $this->priced($answer, $parcel),
            customerPays: $parcel->customerPays,
            carrierCost: $price,
            netCash: match (true) {
                !$parcel->payment->collectsCash() => '0',
                $isComparable => (string) BigDecimal::of($cash)->minus($price->amount)->minus($price->tax ?? 0),
                default => null,
            },
            open: array_values(array_filter([
                $parcel->customerPays === null ? new Reason(key: 'what_the_customer_pays_for_the_delivery_is_not_known', repairKey: 'write_what_the_customer_pays') : null,
                $answer->chosen !== null && $price === null ? new Reason(key: 'the_price_of_a_company_is_not_known', with: ['account' => $answer->chosen->name], repairKey: 'enter_the_prices_of_the_account') : null,
                $lookedUp?->why?->key === ContractTariff::NO_CONTRACT ? null : $lookedUp?->why,
                $price?->contractId !== null && $price->tax === null ? new Reason(key: 'the_contract_does_not_say_its_tax', repairKey: 'write_the_tax_of_the_contract') : null,
                $answer->chosen?->preparedBy !== null && $price !== null && $price->preparing === null ? new Reason(key: 'what_preparing_the_goods_costs_is_not_known', repairKey: 'enter_the_prices_of_the_account') : null,
                $parcel->payment->collectsCash() && $price !== null && !$isComparable ? new Reason(key: 'the_cash_and_the_price_are_in_different_currencies') : null,
            ])),
        );
    }

    /**
     * What rules that are not saved yet would change, on made-up parcels and never on those of customers.
     *
     * @param list<array<string, mixed>> $rules all of them, as they would be saved
     * @param list<ParcelAsked>|null $samples made up from the rules themselves where nobody brings any
     * @return list<EffectOnASample>
     * @throws NotAllowed where a rule is not whole
     */
    public function effectOf(array $rules, ?array $samples = null): array
    {
        $now = $this->rules->current();
        // A new rule has no number yet, and two of them are still two.
        $next = -1;
        $drafted = [];
        foreach (array_values($rules) as $said) {
            $rule = OwnersRule::fromArray($said);
            $drafted[] = $rule->id === 0 ? $rule->numbered($next--) : $rule;
        }
        $then = new VersionOfTheRules(number: 0, rules: $drafted);
        $samples ??= $this->samples->of([...$drafted, ...($now?->rules ?? [])]);

        return array_map(fn (ParcelAsked $sample): EffectOnASample => new EffectOnASample(
            sample: $sample, before: $this->decision->decideBy($now, $sample), after: $this->decision->decideBy($then, $sample),
        ), $samples);
    }

    private function priced(WhoShips $answer, ParcelAsked $parcel): WhoShips
    {
        $price = fn (Candidate $one): Candidate => $one->price === null ? $one->priced($this->who->priceOf($one, $parcel)) : $one;

        return new WhoShips(
            outcome: $answer->outcome, chosen: $answer->chosen === null ? null : $price($answer->chosen), reasons: $answer->reasons,
            candidates: array_map($price, $answer->candidates), leftOut: $answer->leftOut, version: $answer->version,
        );
    }
}
