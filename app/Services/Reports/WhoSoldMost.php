<?php

namespace App\Services\Reports;

use Illuminate\Support\Collection;

/** The vendors who sold most in one of the currencies of a page, each as high as its share beside the first that sold in the same money. */
final class WhoSoldMost
{
    /**
     * @param Collection<int, object> $rows what each vendor sold, a row for each currency
     * @param mixed $block the currency that is asked for
     * @return list<array{row: object, share: float}>
     */
    public static function of(Collection $rows, MoneyOnThePage $money, mixed $block, int $many = 7): array
    {
        $asked = $rows->filter(static fn (object $row): bool => $row->seller_id && $row->total_order_amount > 0
            && (!$money->isMany() || MoneyOnThePage::keyOf(countedIn: $row) === MoneyOnThePage::keyOf(countedIn: $block)));
        $mostOf = $asked->groupBy(static fn (object $row): string => MoneyOnThePage::keyOf(countedIn: $row))->map(static fn (Collection $same): float => (float) $same->max('total_order_amount'));

        return $asked
            ->map(static fn (object $row): array => ['row' => $row, 'share' => round($row->total_order_amount / $mostOf[MoneyOnThePage::keyOf(countedIn: $row)] * 100, 2)])
            ->sortByDesc('share')
            ->take($many)
            ->values()
            ->all();
    }
}
