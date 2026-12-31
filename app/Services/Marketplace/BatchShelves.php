<?php

namespace App\Services\Marketplace;

use App\Models\ProductBatch;
use Illuminate\Support\Collection;

/** The batches of a page laid on shelves by the day they expire: called back, past it, soon, later, without a day, and the ones that are used up. A shelf that holds nothing is not there. */
final class BatchShelves
{
    public const CALLED_BACK = 'called_back';
    public const PAST = 'past';
    public const SOON = 'soon';
    public const LATER = 'later';
    public const NO_DAY = 'no_day';
    public const USED_UP = 'used_up';

    /**
     * @param Collection<int, ProductBatch> $batches
     * @return array<string, Collection<int, ProductBatch>>
     */
    public static function of(Collection $batches, int $horizon): array
    {
        $shelves = $batches->groupBy(static fn (ProductBatch $batch): string => self::shelfOf(batch: $batch, horizon: $horizon));

        return array_filter(array_map(static fn (string $shelf): ?Collection => $shelves->get($shelf), array_combine($order = [self::CALLED_BACK, self::PAST, self::SOON, self::LATER, self::NO_DAY, self::USED_UP], $order)));
    }

    private static function shelfOf(ProductBatch $batch, int $horizon): string
    {
        return match (true) {
            $batch->status === ProductBatch::STATUS_RECALLED => self::CALLED_BACK,
            $batch->status !== ProductBatch::STATUS_ACTIVE || $batch->quantity <= 0 => self::USED_UP,
            $batch->expiry_date === null => self::NO_DAY,
            $batch->isExpired() => self::PAST,
            $batch->expiry_date->startOfDay()->lte(now()->addDays($horizon)) => self::SOON,
            default => self::LATER,
        };
    }
}
