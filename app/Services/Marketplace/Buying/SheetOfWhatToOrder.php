<?php

namespace App\Services\Marketplace\Buying;

use App\Exports\SellerCenterSheet;
use App\Models\Supplier;
use App\Services\Marketplace\GoodsByNumber;
use Illuminate\Support\Collection;

/** The list of what to order as a sheet, a row for each line of the page and in its order. */
final readonly class SheetOfWhatToOrder
{
    /**
     * @param Collection<int, array{kind: Kind, advice: Advice}> $lines
     * @param array<string, ?string> $facts
     */
    public function of(string $title, array $facts, Collection $lines, bool $withSuppliers): SellerCenterSheet
    {
        $goods = GoodsByNumber::of(productIds: $lines->map(static fn (array $line): int => $line['kind']->productId));
        $suppliers = $withSuppliers ? Supplier::ownedBy(null)->pluck('name', 'id') : collect();
        $columns = [
            translate('product_code') => static fn (Kind $kind): string => $kind->sku,
            translate('product') => static fn (Kind $kind): string => $goods[$kind->productId]['name'] ?? '#' . $kind->productId,
            translate('kind_of_it') => static fn (Kind $kind): string => $kind->variant,
            translate('in_stock') => static fn (Kind $kind): int => $kind->stock,
            translate('kept_by_open_orders') => static fn (Kind $kind): int => $kind->keptByOrders,
            translate('sold_a_day_in_30_days') => static fn (Kind $kind): float => self::aDay(sold: $kind->sold30, days: $kind->days30),
            translate('sold_a_day_in_90_days') => static fn (Kind $kind): float => self::aDay(sold: $kind->sold90, days: $kind->days90),
            translate('days_left') => static fn (Kind $kind, Advice $advice): ?int => $advice->daysLeft,
            translate('suggested_number') => static fn (Kind $kind, Advice $advice): ?int => $advice->number ?: null,
            translate('why_this_number') => static fn (Kind $kind, Advice $advice): string => implode(' ', $advice->inWords()),
        ];
        if ($withSuppliers) {
            $columns = array_slice($columns, 0, 5) + [translate('on_its_way') => static fn (Kind $kind): int => $kind->coming, translate('in_drafts') => static fn (Kind $kind): int => $kind->drafted] + $columns + [
                translate('supplier') => static fn (Kind $kind): ?string => $suppliers[$kind->supplierId] ?? null,
                translate('last_cost') => static fn (Kind $kind): ?string => $kind->lastCost === null ? null : amountWithCode(amount: $kind->lastCost, currencyCode: $kind->lastCostMoney),
            ];
        }

        return new SellerCenterSheet(
            title: $title,
            facts: $facts + [translate('lines') => (string) $lines->count()],
            headings: array_keys($columns),
            rows: $lines->map(static fn (array $line): array => array_values(array_map(static fn (callable $says): string|int|float|null => $says($line['kind'], $line['advice']), $columns)))->all(),
        );
    }

    public static function aDay(int $sold, int $days): float
    {
        return $days === 0 ? 0.0 : Advice::pace(perDay: $sold / $days);
    }
}
