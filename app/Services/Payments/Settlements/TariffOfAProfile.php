<?php

namespace App\Services\Payments\Settlements;

use App\Enums\OperationalCosts\CalcMethod;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\OperationalCostRule;
use App\Models\PaymentSettlementProfile;
use App\Models\PaymentSettlementTariff;
use App\Services\OperationalCosts\Calculation\RuleCalculator;
use App\Services\OperationalCosts\Data\ServiceContext;
use App\Services\OperationalCosts\Exceptions\CostInputMissing;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Data\Charge;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use Carbon\CarbonInterface;

/**
 * What a provider is expected to charge for one movement, by the tariff of a profile.
 *
 * The narrowest charge answers: one for this bank or lender before one for a way of paying, then one for this origin of the card. A charge for a lender, a
 * way or an origin nobody told us is not applied, and that it exists is said in `workedOutBy`. The figures are counted by the calculator of the running costs.
 */
final class TariffOfAProfile
{
    public function __construct(private readonly RuleCalculator $calculator, private readonly Rounded $rounded)
    {
    }

    public function charge(PaymentSettlementProfile $profile, ChargedFor $for, Money $on, CarbonInterface $at, ?string $way = null, ?string $origin = null, ?string $programme = null): Charge
    {
        $charges = $profile->tariffs->where('charged_for', $for);
        $tariff = $charges
            ->filter(static fn (PaymentSettlementTariff $tariff): bool => in_array($tariff->way, [null, $way], true) && in_array($tariff->origin, [null, $origin], true) && in_array($tariff->programme, [null, $programme], true))
            ->sortByDesc(static fn (PaymentSettlementTariff $tariff): int => ($tariff->programme === null ? 0 : 4) + ($tariff->way === null ? 0 : 2) + ($tariff->origin === null ? 0 : 1))
            ->first();
        // The provider's own page holds many ways. Until the provider says which was used, a charge for one of them may have held.
        $isWayKnown = !in_array($way, [null, PaymentMethodKind::HOSTED_PAGE->value], true);
        $unsure = array_keys(array_filter([
            'way' => !$isWayKnown && $charges->whereNotIn('way', [null, $way])->isNotEmpty(),
            'programme' => $programme === null && $charges->whereNotNull('programme')->isNotEmpty(),
            'origin' => $origin === null && $charges->whereNotNull('origin')->isNotEmpty(),
        ]));

        if ($tariff === null) {
            return new Charge(fee: null, tax: null, workedOutBy: ['no_charge_is_known_for' => $for->value, 'unsure' => $unsure]);
        }

        try {
            $result = $this->calculator->calculate(rule: $this->ruleOf($tariff), context: new ServiceContext(serviceDate: $at, currency: $tariff->currency, value: $on->abs()));
        } catch (CostInputMissing $missing) {
            return new Charge(fee: null, tax: null, workedOutBy: ['tariff' => $tariff->id, 'missing' => $missing->getMessage(), 'unsure' => $unsure]);
        }

        $fee = $this->rounded->in($result->amount, $tariff->currency);

        return new Charge(
            fee: $fee,
            tax: $tariff->tax_percent === null ? null : $this->rounded->in($fee->percent($tariff->tax_percent), $tariff->currency),
            workedOutBy: ['tariff' => $tariff->id, 'is_given_back' => $tariff->is_given_back, 'names_the_way' => $tariff->way !== null || $tariff->programme !== null, 'unsure' => $unsure] + $result->inputs,
        );
    }

    private function ruleOf(PaymentSettlementTariff $tariff): OperationalCostRule
    {
        $between = array_filter(['min' => $tariff->least, 'max' => $tariff->most], static fn (?string $limit): bool => $limit !== null);

        return new OperationalCostRule([
            'is_active' => true,
            'currency' => $tariff->currency,
            'calc_method' => match ($tariff->method) {
                ChargedHow::Percent => CalcMethod::Percent->value,
                ChargedHow::Fixed => CalcMethod::Fixed->value,
                ChargedHow::PercentAndFixed => CalcMethod::PercentPlusFixed->value,
                ChargedHow::Steps => CalcMethod::TieredValue->value,
            },
            'params' => match ($tariff->method) {
                ChargedHow::Percent => ['percent' => $tariff->percent] + $between,
                ChargedHow::Fixed => ['amount' => $tariff->fixed],
                ChargedHow::PercentAndFixed => ['percent' => $tariff->percent, 'amount' => $tariff->fixed] + $between,
                ChargedHow::Steps => ['tiers' => $tariff->steps],
            },
        ]);
    }
}
