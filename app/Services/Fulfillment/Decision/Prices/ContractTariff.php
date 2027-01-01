<?php

namespace App\Services\Fulfillment\Decision\Prices;

use App\Enums\Fulfillment\ParcelJob;
use App\Enums\OperationalCosts\CostComponent;
use App\Models\AddressCity;
use App\Models\OperationalCostContract;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\LineAsked;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\OperationalCosts\Calculation\ServiceCostCalculator;
use App\Services\OperationalCosts\Data\ComputedCost;
use App\Services\OperationalCosts\Data\ServiceContext;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\StorefrontCurrency;
use Carbon\CarbonImmutable;

/**
 * What a parcel costs by the contract the shop wrote down with the company, read by the calculator that estimates the costs of shipments, before anything is
 * booked. One fact or one figure that is missing leaves the whole price unknown.
 */
final readonly class ContractTariff
{
    public const NO_CONTRACT = 'no_contract_with_this_company_is_written';

    private const PREPARING = [
        CostComponent::OrderProcessing, CostComponent::Picking, CostComponent::Packing, CostComponent::PackagingMaterial, CostComponent::Stickers, CostComponent::Printing,
    ];

    private const CARRYING = [CostComponent::Shipping, CostComponent::ExtraWeight, CostComponent::ZoneSurcharge, CostComponent::SpecialFee];

    private const KILOGRAM = 1000;

    private const CUBIC_METRE = 1000000000;

    private const CASH_ON_DELIVERY = 'cod';

    private const PAID_BEFORE = 'prepaid';

    public function __construct(private ServiceCostCalculator $calculator, private StorefrontCurrency $currencies, private TablesOfTheShop $tables)
    {
    }

    /** @param bool $isPreparedByAnother what somebody else packs is not charged here a second time */
    public function ofCarrying(AccountOfACompany $account, ?string $service, ParcelAsked $parcel, bool $isPreparedByAnother): PriceLookedUp
    {
        $sent = [...self::CARRYING, ...($isPreparedByAnother ? [] : self::PREPARING), ...($parcel->payment->collectsCash() ? [CostComponent::CodCollection] : [])];

        return match ($parcel->job) {
            ParcelJob::Deliver => $this->priced($account, $service, $parcel, $sent, [CostComponent::Shipping]),
            ParcelJob::BringBack => $this->priced($account, $service, $parcel, [CostComponent::ReturnFee], [CostComponent::ReturnFee]),
            ParcelJob::Exchange => $this->priced($account, $service, $parcel, [...$sent, CostComponent::ReturnFee], [CostComponent::Shipping, CostComponent::ReturnFee]),
        };
    }

    public function ofPreparing(AccountOfACompany $account, ?string $service, ParcelAsked $parcel): PriceLookedUp
    {
        return $this->priced($account, $service, $parcel, self::PREPARING, []);
    }

    /**
     * @param list<CostComponent> $asked
     * @param list<CostComponent> $needed without a price of these there is no price at all
     */
    private function priced(AccountOfACompany $account, ?string $service, ParcelAsked $parcel, array $asked, array $needed): PriceLookedUp
    {
        $context = $this->context($service, $parcel);
        $contract = $this->tables->has('operational_cost_contracts') ? $this->contractOf($account, $context) : null;
        if ($contract === null) {
            return $this->unknown(self::NO_CONTRACT, 'write_the_contract_and_its_prices');
        }
        $withoutCash = array_values(array_filter($asked, static fn (CostComponent $one): bool => $one !== CostComponent::CodCollection));
        $costs = $this->calculator->priceUnder($contract, $withoutCash, $context);
        if (count($withoutCash) !== count($asked)) {
            $cash = new ServiceContext(...['value' => Money::of($parcel->payment->cash), 'currency' => (string) ($parcel->payment->cashCurrency ?? $parcel->currency)] + get_object_vars($context));
            array_push($costs, ...$this->calculator->priceUnder($contract, [CostComponent::CodCollection], $cash));
        }
        foreach ($costs as $cost) {
            if ($cost->isMissing()) {
                return $this->unknown('a_price_of_the_contract_cannot_be_worked_out', 'complete_the_contract_or_the_facts', [
                    'part' => translate($cost->component->labelKey()), 'why' => translate('missing_reason_' . $cost->missingReason),
                ]);
            }
        }
        $priced = array_filter($costs, static fn (ComputedCost $cost): bool => $cost->isPriced());
        $found = array_map(static fn (ComputedCost $cost): CostComponent => $cost->component, $priced);
        foreach ($needed as $one) {
            if (!in_array($one, $found, true)) {
                return $this->unknown('the_contract_has_no_price_for_this', 'complete_the_contract_or_the_facts', ['part' => translate($one->labelKey())]);
            }
        }

        return match (true) {
            $priced === [] => $this->unknown('the_contract_has_no_price_for_this', 'complete_the_contract_or_the_facts', ['part' => translate('preparing_the_goods')]),
            count(array_unique(array_map(static fn (ComputedCost $cost): string => $cost->result->currency, $priced))) > 1 => $this->unknown('the_contract_prices_in_several_currencies', 'complete_the_contract_or_the_facts'),
            default => PriceLookedUp::found($this->sum($contract, $priced, $context)),
        };
    }

    /** @param non-empty-array<ComputedCost> $priced */
    private function sum(OperationalCostContract $contract, array $priced, ServiceContext $context): KeptPrice
    {
        $currency = reset($priced)->result->currency;
        $decimals = $this->currencies->decimalsOf($currency);
        $terms = $contract->settings ?? [];
        $exact = Money::sum(array_map(static fn (ComputedCost $cost): Money => $cost->result->amount, $priced));
        $amount = isset($terms['money_step']) ? $exact->upTo($terms['money_step']) : $exact->round($decimals);
        $weight = $this->calculator->chargedWeight($contract, $context);
        $ends = array_filter([$contract->effective_to, ...array_map(static fn (ComputedCost $cost) => $contract->rules->find($cost->result->ruleId)?->valid_to, $priced)]);
        $parts = [];
        foreach ($priced as $cost) {
            $parts[$cost->component->labelKey()] = $cost->result->amount->toScale($decimals);
        }
        if (!$amount->equals($exact)) {
            $parts['rounding_of_the_contract'] = $amount->minus($exact)->toScale($decimals);
        }

        return new KeptPrice(
            amount: $amount->toScale($decimals), currency: $currency, days: isset($terms['delivery_days']) ? (int) $terms['delivery_days'] : null, parts: $parts,
            until: $ends === [] ? null : CarbonImmutable::parse(min(array_map(static fn ($day): string => $day->toDateString(), $ends)))->endOfDay(),
            tax: isset($terms['tax_percent']) ? $amount->percent($terms['tax_percent'])->toScale($decimals) : null,
            chargedGrams: $weight === null ? null : (int) round($weight->toFloat() * self::KILOGRAM), contractId: (int) $contract->id, contractVersion: $contract->version,
        );
    }

    /** The contract in the money of the parcel where there is one, and otherwise the newest. */
    private function contractOf(AccountOfACompany $account, ServiceContext $context): ?OperationalCostContract
    {
        return $this->calculator->contractOf(providerCode: $account->provider, context: $context, currency: $context->currency, accountId: $account->id)
            ?? $this->calculator->contractOf(providerCode: $account->provider, context: $context, accountId: $account->id);
    }

    private function context(?string $service, ParcelAsked $parcel): ServiceContext
    {
        $grams = $parcel->weightGrams();
        $city = $parcel->to->cityId === null || !$this->tables->has('address_cities') ? null : AddressCity::query()->find($parcel->to->cityId, ['id', 'name_ar', 'name_en']);
        $values = array_map(static fn (LineAsked $line): ?string => $line->value, $parcel->lines);

        return new ServiceContext(
            serviceDate: $parcel->at ?? now(), currency: (string) $parcel->currency, units: array_sum(array_map(static fn (LineAsked $line): int => $line->quantity, $parcel->lines)),
            value: in_array(null, $values, true) ? null : Money::sum($values), weightKg: $grams === null ? null : Money::of($grams)->dividedBy(self::KILOGRAM),
            volumeM3: self::volume($parcel), city: $city?->name_ar, country: $parcel->to->country,
            paymentMethod: $parcel->payment->collectsCash() ? self::CASH_ON_DELIVERY : self::PAID_BEFORE, salesChannel: 'storefront', serviceLevel: $service, cityInOtherWords: $city?->name_en,
        );
    }

    /** The pieces beside each other. A box that holds them is larger, and nobody measured it. */
    private static function volume(ParcelAsked $parcel): ?Money
    {
        $sum = 0;
        foreach ($parcel->lines as $line) {
            if ($line->sizeMillimetres === null || count($line->sizeMillimetres) !== 3) {
                return null;
            }
            $sum += array_product($line->sizeMillimetres) * $line->quantity;
        }

        return Money::of($sum)->dividedBy(self::CUBIC_METRE, 9);
    }

    /** @param array<string, string> $with */
    private function unknown(string $key, string $repair, array $with = []): PriceLookedUp
    {
        return PriceLookedUp::unknown(new Reason(key: $key, with: $with, repairKey: $repair));
    }
}
