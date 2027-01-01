<?php

namespace App\Services\Fulfillment\Decision\Rules;

use App\Enums\Fulfillment\RuleFact;
use App\Enums\Fulfillment\RuleKind;
use App\Services\Fulfillment\Decision\Data\LineAsked;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;

/**
 * Whether a rule speaks of a parcel: yes, no, or not known because something about the parcel is missing.
 *
 * A rule that gives a parcel away speaks of it where every line agrees. A ban speaks of it as soon as one line agrees, and one that cannot be told is held as
 * if it did: what is not known is never let past a ban.
 */
final class ConditionsOfARule
{
    /** Goods that lie in a place of the shop itself and with no company. */
    public const OF_THE_SHOP = 'shop';

    /** @return array{0: bool|null, 1: list<RuleFact>} the answer, and what was missing where it is null */
    public static function speaksOf(OwnersRule $rule, ParcelAsked $parcel): array
    {
        if (!in_array($parcel->job, $rule->jobs, true)) {
            return [false, []];
        }

        $missing = [];
        $ofTheParcel = true;
        $ofTheLines = [];
        foreach ($rule->conditions as $condition) {
            if ($condition->fact->isOfALine()) {
                $ofTheLines[] = $condition;
                continue;
            }
            $answer = self::judge($condition, self::valueOf($condition->fact, $parcel), self::isOfThisCurrency($condition, $parcel));
            $ofTheParcel = self::both($ofTheParcel, $answer);
            if ($answer === null) {
                $missing[] = $condition->fact;
            }
        }
        if ($ofTheParcel === false) {
            return [false, []];
        }
        if ($ofTheLines === []) {
            return [$ofTheParcel, $missing];
        }

        $lines = [];
        $missingOnLines = [];
        foreach ($parcel->lines as $line) {
            $ofThisLine = true;
            $missingHere = [];
            foreach ($ofTheLines as $condition) {
                $answer = self::judge($condition, self::valueOnLine($condition->fact, $line));
                $ofThisLine = self::both($ofThisLine, $answer);
                if ($answer === null) {
                    $missingHere[] = $condition->fact;
                }
            }
            $lines[] = $ofThisLine;
            $missingOnLines = $ofThisLine === null ? [...$missingOnLines, ...$missingHere] : $missingOnLines;
        }
        $together = $rule->kind === RuleKind::Ban ? self::any($lines) : self::all($lines);
        $answer = self::both($ofTheParcel, $together);

        return [$answer, $answer === null ? array_values(array_unique([...$missing, ...$missingOnLines], SORT_REGULAR)) : []];
    }

    private static function judge(Condition $condition, string|int|float|array|null $value, bool $isComparable = true): ?bool
    {
        if ($value === null || !$isComparable) {
            return null;
        }
        if ($condition->fact->isAFigure()) {
            $figure = (float) $value;
            $isAbove = $condition->min === null || $figure >= $condition->min;
            $isBelow = $condition->max === null || $figure <= $condition->max;

            // From ten in the evening until six is one night and no empty range.
            return $condition->min !== null && $condition->max !== null && $condition->min > $condition->max ? $isAbove || $isBelow : $isAbove && $isBelow;
        }

        $values = array_map(strval(...), (array) $value);
        $isNamed = static fn (array $choices): bool => array_filter($values, static fn (string $one): bool => self::isAmong($condition->fact, $one, $choices)) !== [];

        return ($condition->in === [] || $isNamed($condition->in)) && !$isNamed($condition->notIn);
    }

    /** @param list<string> $choices */
    private static function isAmong(RuleFact $fact, string $value, array $choices): bool
    {
        $value = mb_strtolower($value);
        foreach ($choices as $choice) {
            $choice = mb_strtolower($choice);
            if ($choice === $value || ($fact === RuleFact::Postcode && str_ends_with($choice, '*') && str_starts_with($value, rtrim($choice, '*')))) {
                return true;
            }
        }

        return false;
    }

    private static function valueOf(RuleFact $fact, ParcelAsked $parcel): string|int|float|array|null
    {
        $when = static fn () => ($parcel->at ?? now())->copy()->setTimezone($parcel->clock ?? config('app.timezone'));

        return match ($fact) {
            RuleFact::Market => $parcel->seller->market,
            RuleFact::LegalEntity => $parcel->seller->legalEntityId,
            RuleFact::Branch => $parcel->seller->branch,
            RuleFact::Channel => $parcel->seller->channel,
            RuleFact::Seller => $parcel->seller->sellerId,
            RuleFact::Supplier => $parcel->seller->supplier,
            RuleFact::InfluencerShop => $parcel->seller->influencerShopId,
            RuleFact::Customer => $parcel->seller->customerId,
            RuleFact::CustomerGroup => $parcel->seller->customerGroups,
            RuleFact::Warehouse => $parcel->warehouseId,
            RuleFact::HeldBy => $parcel->heldBy === null ? self::OF_THE_SHOP : [$parcel->heldBy->key(), $parcel->heldBy->provider],
            RuleFact::FromCountry => $parcel->from,
            RuleFact::ToCountry => $parcel->to->country,
            RuleFact::Governorate => $parcel->to->governorateId,
            RuleFact::City => $parcel->to->cityId,
            RuleFact::Centre => $parcel->to->centreId,
            RuleFact::District => $parcel->to->districtId,
            RuleFact::Village => $parcel->to->villageId,
            RuleFact::Postcode => $parcel->to->postcode,
            RuleFact::Area => $parcel->to->areas,
            RuleFact::Quantity => array_sum(array_map(static fn (LineAsked $line): int => $line->quantity, $parcel->lines)),
            RuleFact::Weight => $parcel->weightGrams(),
            RuleFact::LongestSide => self::longestSide($parcel),
            RuleFact::Value => self::valueOfTheGoods($parcel),
            RuleFact::IsMixed => $parcel->isMixed === null ? null : (int) $parcel->isMixed,
            RuleFact::IsAbroad => $parcel->from === null || $parcel->to->country === null ? null : (int) ($parcel->from !== $parcel->to->country),
            RuleFact::Speed => $parcel->speed,
            RuleFact::Weekday => $when()->isoWeekday(),
            RuleFact::TimeOfDay => $when()->hour * 60 + $when()->minute,
            RuleFact::DeliveryPolicy => $parcel->deliveryPolicy,
            RuleFact::Payment => $parcel->payment->how->value,
            RuleFact::Cash => $parcel->payment->cash,
            RuleFact::Currency => $parcel->currency,
            RuleFact::CashCurrency => $parcel->payment->collectsCash() ? $parcel->payment->cashCurrency : '',
            default => null,
        };
    }

    private static function valueOnLine(RuleFact $fact, LineAsked $line): string|int|array|null
    {
        return match ($fact) {
            RuleFact::Brand => $line->brandId,
            RuleFact::Category => $line->categoryIds,
            RuleFact::Product => $line->productId,
            RuleFact::Sku => $line->sku,
            RuleFact::StockKind => $line->stockKind,
            RuleFact::GoodsKind => $line->goodsKinds,
            RuleFact::SuppliedFrom => $line->suppliedFrom,
            default => null,
        };
    }

    /** Sums of two currencies are never held against each other. Where there is no cash, no currency is needed to say so. */
    private static function isOfThisCurrency(Condition $condition, ParcelAsked $parcel): bool
    {
        return match ($condition->fact) {
            RuleFact::Value => $parcel->currency === $condition->currency,
            RuleFact::Cash => !$parcel->payment->collectsCash() || $parcel->payment->cashCurrency === $condition->currency,
            default => true,
        };
    }

    private static function longestSide(ParcelAsked $parcel): ?int
    {
        $longest = 0;
        foreach ($parcel->lines as $line) {
            if ($line->sizeMillimetres === null || $line->sizeMillimetres === []) {
                return null;
            }
            $longest = max($longest, ...$line->sizeMillimetres);
        }

        return $longest;
    }

    private static function valueOfTheGoods(ParcelAsked $parcel): ?float
    {
        $sum = 0.0;
        foreach ($parcel->lines as $line) {
            if ($line->value === null) {
                return null;
            }
            $sum += (float) $line->value;
        }

        return round($sum, 3);
    }

    private static function both(?bool $one, ?bool $other): ?bool
    {
        return $one === false || $other === false ? false : ($one === null || $other === null ? null : true);
    }

    /** @param list<bool|null> $lines */
    private static function all(array $lines): ?bool
    {
        return match (true) {
            $lines === [], in_array(false, $lines, true) => false,
            in_array(null, $lines, true) => null,
            default => true,
        };
    }

    /** @param list<bool|null> $lines */
    private static function any(array $lines): ?bool
    {
        return in_array(true, $lines, true) ? true : (in_array(null, $lines, true) ? null : false);
    }
}
