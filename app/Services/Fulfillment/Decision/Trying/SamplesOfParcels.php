<?php

namespace App\Services\Fulfillment\Decision\Trying;

use App\Enums\Fulfillment\HowItIsPaid;
use App\Enums\Fulfillment\RuleFact;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Rules\Condition;
use App\Services\Fulfillment\Decision\Rules\ConditionsOfARule;
use App\Services\Fulfillment\Decision\Rules\OwnersRule;
use App\Services\Storefront\StorefrontResolver;

/** Parcels nobody ordered, one for each rule and made to be what it speaks of, and a plain one. So a rule is seen at work where it matters. */
final class SamplesOfParcels
{
    private const NO_COMPANY = 0;

    /**
     * @param list<OwnersRule> $rules
     * @return list<ParcelAsked> each once
     */
    public function of(array $rules): array
    {
        $samples = [json_encode($this->plain()) => DraftOfAnOrder::parcel($this->plain())];
        foreach ($rules as $rule) {
            foreach ($rule->jobs as $job) {
                $draft = ['job' => $job->value] + $this->plain();
                foreach ($rule->conditions as $condition) {
                    $draft = $this->with($draft, $condition);
                }
                $samples[json_encode($draft)] ??= DraftOfAnOrder::parcel($draft);
            }
        }

        return array_values($samples);
    }

    /** @return array<string, mixed> a paid parcel inside the country of the shop, with everything about it known */
    private function plain(): array
    {
        $home = StorefrontResolver::fromConfig()->defaultCountry();

        return [
            'seller' => ['market' => $home, 'legal_entity_id' => self::NO_COMPANY, 'branch' => '-', 'channel' => 'web', 'seller_id' => 0, 'supplier' => '-', 'influencer_shop_id' => 0, 'customer_id' => 0, 'customer_groups' => []],
            'from' => $home,
            'to' => ['country' => $home, 'governorate_id' => 0, 'city_id' => 0, 'centre_id' => 0, 'district_id' => 0, 'village_id' => 0, 'postcode' => '-', 'areas' => []],
            'lines' => [[
                'product_id' => 0, 'quantity' => 1, 'sku' => '-', 'brand_id' => 0, 'category_ids' => [], 'weight_grams' => 500, 'size_millimetres' => [200, 150, 100], 'value' => '100',
                'stock_kind' => '-', 'goods_kinds' => [], 'supplied_from' => $home,
            ]],
            'payment' => ['how' => HowItIsPaid::Paid->value, 'cash' => '0'],
            'warehouse_id' => 0, 'currency' => '-', 'speed' => 'normal', 'delivery_policy' => '-', 'is_mixed' => false,
        ];
    }

    /** @param array<string, mixed> $draft @return array<string, mixed> */
    private function with(array $draft, Condition $condition): array
    {
        $choice = $condition->in[0] ?? null;
        $figure = $condition->min ?? $condition->max;
        $path = match ($condition->fact) {
            RuleFact::Market => 'seller.market',
            RuleFact::LegalEntity => 'seller.legal_entity_id',
            RuleFact::Branch => 'seller.branch',
            RuleFact::Channel => 'seller.channel',
            RuleFact::Seller => 'seller.seller_id',
            RuleFact::Supplier => 'seller.supplier',
            RuleFact::InfluencerShop => 'seller.influencer_shop_id',
            RuleFact::Customer => 'seller.customer_id',
            RuleFact::CustomerGroup => 'seller.customer_groups',
            RuleFact::Warehouse => 'warehouse_id',
            RuleFact::HeldBy => 'held_by',
            RuleFact::FromCountry => 'from',
            RuleFact::ToCountry => 'to.country',
            RuleFact::Governorate => 'to.governorate_id',
            RuleFact::City => 'to.city_id',
            RuleFact::Centre => 'to.centre_id',
            RuleFact::District => 'to.district_id',
            RuleFact::Village => 'to.village_id',
            RuleFact::Postcode => 'to.postcode',
            RuleFact::Area => 'to.areas',
            RuleFact::Brand => 'lines.0.brand_id',
            RuleFact::Category => 'lines.0.category_ids',
            RuleFact::Product => 'lines.0.product_id',
            RuleFact::Sku => 'lines.0.sku',
            RuleFact::StockKind => 'lines.0.stock_kind',
            RuleFact::GoodsKind => 'lines.0.goods_kinds',
            RuleFact::SuppliedFrom => 'lines.0.supplied_from',
            RuleFact::Quantity => 'lines.0.quantity',
            RuleFact::Weight => 'lines.0.weight_grams',
            RuleFact::LongestSide => 'lines.0.size_millimetres',
            RuleFact::Value => 'lines.0.value',
            RuleFact::IsMixed => 'is_mixed',
            RuleFact::Speed => 'speed',
            RuleFact::DeliveryPolicy => 'delivery_policy',
            RuleFact::Payment => 'payment.how',
            RuleFact::Cash => 'payment.cash',
            RuleFact::Currency => 'currency',
            RuleFact::CashCurrency => 'payment.cash_currency',
            RuleFact::Weekday, RuleFact::TimeOfDay, RuleFact::IsAbroad => null,
        };

        if ($condition->fact->isAFigure() && $path !== null) {
            data_set($draft, $path, $condition->fact === RuleFact::LongestSide ? [(int) $figure, (int) $figure, (int) $figure] : (string) $figure);
            // A parcel weighs its pieces, and a sum is one of its own currency.
            if ($condition->fact === RuleFact::Value) {
                $draft['currency'] = $condition->currency;
            }
            if ($condition->fact === RuleFact::Cash) {
                $draft['payment']['how'] = HowItIsPaid::AtTheDoor->value;
                $draft['payment']['cash_currency'] = $condition->currency;
            }

            return $draft;
        }
        if ($condition->fact === RuleFact::Weekday && $choice !== null) {
            $draft['at'] = now()->startOfWeek()->addDays((int) $choice - 1)->setTime(12, 0)->toDateTimeString();
        }
        if ($condition->fact === RuleFact::TimeOfDay) {
            $draft['at'] = now()->startOfDay()->addMinutes((int) $figure)->toDateTimeString();
        }
        if ($path === null || $choice === null) {
            return $draft;
        }

        $isOfMany = in_array($condition->fact, [RuleFact::CustomerGroup, RuleFact::Area, RuleFact::Category, RuleFact::GoodsKind], true);
        data_set($draft, $path, match (true) {
            $isOfMany => [$choice],
            $condition->fact === RuleFact::HeldBy && $choice === ConditionsOfARule::OF_THE_SHOP => null,
            $condition->fact === RuleFact::IsMixed => $choice === '1',
            $condition->fact === RuleFact::Postcode => str_replace('*', '0', $choice),
            default => $choice,
        });
        if ($condition->fact === RuleFact::Payment && $choice === HowItIsPaid::AtTheDoor->value && ($draft['payment']['cash'] ?? '0') === '0') {
            $draft['payment']['cash'] = '100';
        }

        return $draft;
    }
}
