<?php

namespace App\Services\Deals;

use App\Models\FlashDeal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Where the days of the flash deals and of the featured deals stand, for the head of their lists. Every deal is in exactly one of the four: its
 * days are over, it is switched off, it runs, or it is switched on and its days are still to come. Only the last begins by itself, so a deal
 * that is switched off is never said to be coming. The days are whole days, as the shop reads them.
 */
final class DealsByTheirDays
{
    public const RUNNING = 'running';

    public const RESTING = 'resting';

    public const COMING = 'coming';

    public const OVER = 'over';

    public const ALL = [self::RUNNING, self::RESTING, self::COMING, self::OVER];

    public static function narrow(Builder $deals, string $days): Builder
    {
        $today = now()->toDateString();
        [$begins, $ends, $status] = array_map(array: ['start_date', 'end_date', 'status'], callback: $deals->qualifyColumn(...));

        return match ($days) {
            self::RUNNING => $deals->where($status, 1)->whereDate($begins, '<=', $today)->whereDate($ends, '>=', $today),
            self::RESTING => $deals->where($status, 0)->whereDate($ends, '>=', $today),
            self::COMING => $deals->where($status, 1)->whereDate($begins, '>', $today)->whereDate($ends, '>=', $today),
            self::OVER => $deals->whereDate($ends, '<', $today),
        };
    }

    public static function stateOf(FlashDeal $deal): string
    {
        $today = now()->startOfDay();

        return match (true) {
            $deal->end_date->lt($today) => self::OVER,
            !$deal->status => self::RESTING,
            default => $deal->start_date->gt($today) ? self::COMING : self::RUNNING,
        };
    }

    /**
     * How many days a deal has, both ends counted, and how many of them are over before today.
     *
     * @return array{long: int, gone: int}
     */
    public static function lengthOf(FlashDeal $deal): array
    {
        $long = (int) $deal->start_date->startOfDay()->diffInDays($deal->end_date->startOfDay()) + 1;

        return ['long' => max(1, $long), 'gone' => max(0, min($long, (int) $deal->start_date->startOfDay()->diffInDays(now()->startOfDay(), false)))];
    }

    /** @return array{running: int, resting: int, coming: int, over: int} */
    public static function count(string $kind): array
    {
        $today = now()->toDateString();
        $row = self::ofTheKind(kind: $kind)->toBase()->selectRaw(
            'SUM(CASE WHEN DATE(start_date) <= ? AND DATE(end_date) >= ? AND status = 1 THEN 1 ELSE 0 END) AS running_now, '
            . 'SUM(CASE WHEN DATE(end_date) >= ? AND status = 0 THEN 1 ELSE 0 END) AS switched_off, '
            . 'SUM(CASE WHEN DATE(start_date) > ? AND DATE(end_date) >= ? AND status = 1 THEN 1 ELSE 0 END) AS not_begun, '
            . 'SUM(CASE WHEN DATE(end_date) < ? THEN 1 ELSE 0 END) AS gone_by',
            array_fill(start_index: 0, count: 6, value: $today),
        )->first();

        return [
            self::RUNNING => (int) $row->running_now,
            self::RESTING => (int) $row->switched_off,
            self::COMING => (int) $row->not_begun,
            self::OVER => (int) $row->gone_by,
        ];
    }

    /**
     * The deals a customer can open at this moment, the one that ends first in front, each with some of the products a customer sees in it.
     *
     * @return Collection<int, FlashDeal>
     */
    public static function running(string $kind, int $howMany = 10, int $products = 7): Collection
    {
        return self::withWhatStandsInThem(
            deals: self::narrow(deals: self::ofTheKind(kind: $kind), days: self::RUNNING)->orderBy('end_date')->orderBy('id')->limit($howMany)->get(),
            products: $products,
        );
    }

    /**
     * The deals, each with some of the products a customer sees in it and how many they are.
     *
     * @param Collection<int, FlashDeal> $deals
     * @return Collection<int, FlashDeal>
     */
    public static function withWhatStandsInThem(Collection $deals, int $products): Collection
    {
        return $deals->loadCount('activeProducts')
            ->load(['activeProducts' => static fn ($members) => $members->with('product')->orderByDesc('id')->limit($products)]);
    }

    /** The deal whose days begin next, for a head that has nothing running to show. */
    public static function next(string $kind): ?FlashDeal
    {
        return self::narrow(deals: self::ofTheKind(kind: $kind), days: self::COMING)->orderBy('start_date')->orderBy('id')->first();
    }

    private static function ofTheKind(string $kind): Builder
    {
        return FlashDeal::query()->where('deal_type', $kind);
    }
}
