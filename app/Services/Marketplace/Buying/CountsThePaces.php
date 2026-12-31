<?php

namespace App\Services\Marketplace\Buying;

use App\Contracts\Repositories\BuyingRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Counts how much of each kind was really sold in the last 30 and 90 whole days, and on how many of them there was any to sell. It runs at night, so that
 * the list only reads what it wrote.
 *
 * The ledger of the shelf tells when a product of one kind stood empty. It does not say which kind of a product moved, so for those what is found empty is
 * written down each night, from the day after the last piece of it was sold.
 */
final class CountsThePaces
{
    private const LATELY = 30;

    private const WINDOW = 90;

    private const PRODUCTS_AT_ONCE = 1000;

    public function __construct(private readonly BuyingRule $rule, private readonly BuyingRepositoryInterface $buying)
    {
    }

    /** @return int|null how many kinds were counted, or null while the shop does not suggest orders */
    public function count(): ?int
    {
        if (!$this->rule->isOn()) {
            return null;
        }

        $today = Carbon::today();
        $from = $today->copy()->subDays(self::WINDOW);
        $sold = $this->buying->soldBetween(from: $from, latestFrom: $today->copy()->subDays(self::LATELY), until: $today);
        $countedBefore = DB::table('sales_paces')->max('counted_on');

        foreach ($sold->groupBy('product_id')->chunk(self::PRODUCTS_AT_ONCE) as $kindsOfEach) {
            $this->countThese(kindsOfEach: $kindsOfEach, from: $from, today: $today, countedBefore: $countedBefore === null ? null : Carbon::parse($countedBefore));
        }
        DB::table('sales_paces')->where('counted_on', '<', $today->toDateString())->delete();
        DB::table('empty_shelves')->where('empty_until', '<=', $from->toDateString())->delete();

        return $sold->count();
    }

    /** For the first who opens the list, before the first night. */
    public function countIfNobodyDid(): void
    {
        if (!DB::table('sales_paces')->exists()) {
            $this->count();
        }
    }

    /** @param Collection<int, Collection<int, object>> $kindsOfEach what was sold of the kinds, by product */
    private function countThese(Collection $kindsOfEach, Carbon $from, Carbon $today, ?Carbon $countedBefore): void
    {
        $shelves = DB::table('products')->whereIn('id', $kindsOfEach->keys())->get(['id', 'variation', 'current_stock', 'created_at'])->keyBy('id');
        [$ofKinds, $ofOneKind] = $shelves->partition(static fn (object $shelf): bool => KindsOfAProduct::of(shelf: $shelf) !== []);

        $this->writeWhatStandsEmpty(shelves: $ofKinds, kindsOfEach: $kindsOfEach, countedBefore: $countedBefore);
        $empty = $this->emptyByTheLedger(shelves: $ofOneKind, from: $from)
            + DB::table('empty_shelves')->whereIn('product_id', $ofKinds->keys())->get()
                ->groupBy(static fn (object $gap): string => $gap->product_id . '|' . $gap->variant)
                ->map(static fn (Collection $gaps): array => $gaps->map(static fn (object $gap): array => [Carbon::parse($gap->empty_from), $gap->empty_until === null ? null : Carbon::parse($gap->empty_until)])->all())
                ->all();

        $rows = [];
        foreach ($kindsOfEach as $productId => $kinds) {
            $born = $shelves[$productId]->created_at === null ? $from : Carbon::parse($shelves[$productId]->created_at)->startOfDay();
            foreach ($kinds as $kind) {
                $gaps = $empty[$productId . '|' . $kind->variant] ?? [];
                $rows[] = [
                    'product_id' => $productId, 'variant' => $kind->variant, 'sold_30' => (int) $kind->sold_30, 'sold_90' => (int) $kind->sold_90,
                    'days_30' => $this->daysInStock(from: $today->copy()->subDays(self::LATELY)->max($born), until: $today, gaps: $gaps),
                    'days_90' => $this->daysInStock(from: $from->copy()->max($born), until: $today, gaps: $gaps),
                    'counted_on' => $today->toDateString(),
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $some) {
            DB::table('sales_paces')->upsert($some, ['product_id', 'variant'], ['sold_30', 'sold_90', 'days_30', 'days_90', 'counted_on']);
        }
    }

    /** @param list<array{0: Carbon, 1: ?Carbon}> $gaps the first day it stood empty and the first it did not again, null while it still does */
    private function daysInStock(Carbon $from, Carbon $until, array $gaps): int
    {
        $days = (int) $from->diffInDays($until);
        foreach ($gaps as [$emptyFrom, $emptyUntil]) {
            $days -= (int) max(0, $emptyFrom->copy()->max($from)->diffInDays(($emptyUntil ?? $until)->copy()->min($until)));
        }

        return max(1, $days);
    }

    /**
     * The whole days a product of one kind stood empty: a day something was sold or came on is not one of them.
     *
     * @param Collection<int, object> $shelves
     * @return array<string, list<array{0: Carbon, 1: ?Carbon}>>
     */
    private function emptyByTheLedger(Collection $shelves, Carbon $from): array
    {
        $gaps = $since = [];
        $movements = DB::table('stock_movements')->whereIn('product_id', $shelves->keys())->where('created_at', '>=', $from)->whereNotNull('balance_after')
            ->orderBy('product_id')->orderBy('created_at')->orderBy('id')->get(['product_id', 'qty_change', 'balance_after', 'created_at']);

        foreach ($movements as $movement) {
            $key = $movement->product_id . '|';
            $day = Carbon::parse($movement->created_at)->startOfDay();
            if (!array_key_exists($key, $since)) {
                $since[$key] = $movement->balance_after - $movement->qty_change <= 0 ? $from : null;
            }
            if ($since[$key] !== null && $since[$key]->lt($day)) {
                $gaps[$key][] = [$since[$key], $day];
            }
            $since[$key] = $movement->balance_after <= 0 ? $day->copy()->addDay() : null;
        }
        foreach (array_filter($since) as $key => $first) {
            $gaps[$key][] = [$first, null];
        }

        return $gaps;
    }

    /**
     * @param Collection<int, object> $shelves products of several kinds
     * @param Collection<int, Collection<int, object>> $kindsOfEach
     */
    private function writeWhatStandsEmpty(Collection $shelves, Collection $kindsOfEach, ?Carbon $countedBefore): void
    {
        $open = DB::table('empty_shelves')->whereIn('product_id', $shelves->keys())->whereNull('empty_until')->get()->keyBy(static fn (object $gap): string => $gap->product_id . '|' . $gap->variant);
        $cameBack = DB::table('empty_shelves')->join('stock_movements', 'stock_movements.product_id', '=', 'empty_shelves.product_id')
            ->whereIn('empty_shelves.product_id', $shelves->keys())->whereNull('empty_shelves.empty_until')
            ->where('stock_movements.qty_change', '>', 0)->whereColumn('stock_movements.created_at', '>=', 'empty_shelves.empty_from')
            ->groupBy('empty_shelves.id')->selectRaw('empty_shelves.id, MIN(stock_movements.created_at) as came')->pluck('came', 'id');
        $new = [];

        foreach ($shelves as $shelf) {
            $left = KindsOfAProduct::of(shelf: $shelf);
            foreach ($kindsOfEach[$shelf->id] as $kind) {
                $gap = $open[$shelf->id . '|' . $kind->variant] ?? null;
                $lastSold = Carbon::parse($kind->last_sold)->startOfDay();
                $isEmpty = ($left[$kind->variant]['units'] ?? 0) <= 0;
                $wasSoldSince = $gap !== null && $lastSold->gte(Carbon::parse($gap->empty_from));

                if ($gap !== null && (!$isEmpty || $wasSoldSince)) {
                    $came = Carbon::parse($cameBack[$gap->id] ?? Carbon::yesterday())->startOfDay();
                    DB::table('empty_shelves')->where('id', $gap->id)->update(['empty_until' => ($wasSoldSince ? $came->min($lastSold) : $came)->max(Carbon::parse($gap->empty_from))->toDateString()]);
                }
                if ($isEmpty && ($gap === null || $wasSoldSince)) {
                    $first = $lastSold->copy()->addDay();
                    $new[] = ['product_id' => $shelf->id, 'variant' => $kind->variant, 'empty_from' => ($countedBefore === null ? $first : $first->max($countedBefore->copy()->addDay()))->toDateString()];
                }
            }
        }
        foreach (array_chunk($new, 500) as $some) {
            DB::table('empty_shelves')->insert($some);
        }
    }
}
