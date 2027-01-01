<?php

namespace App\Services\Fulfillment\Stock;

use App\Models\CarrierPlace;
use App\Models\ProductBatch;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\LineOfAParcel;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use Illuminate\Support\Collection;

/** Tells whoever packs a parcel which batches to take, the one that expires first on top. It moves nothing, and units nobody wrote a batch for are said to be so. */
class NearestExpiryFirst
{
    public function __construct(private readonly CarrierDesks $desks)
    {
    }

    /** @return Collection<int, array{line: LineOfAParcel, take: list<array{batch: string, expires: ?string, units: int}>, without_a_batch: int}> */
    public function of(ProviderFulfillment $parcel): Collection
    {
        if (!BatchesFollowTheStock::isReady()) {
            return collect();
        }
        $from = $this->desks->parcels($parcel->provider)?->leavesFrom($parcel);
        $warehouse = $from === null ? null : CarrierPlace::query()->ofAccount($parcel->provider, CarrierDesks::accountKeyOf($parcel))->where('place_code', $from)->value('warehouse_id');
        $taken = [];

        return collect($this->desks->parcels($parcel->provider)?->linesOf($parcel) ?? [])->map(static function (LineOfAParcel $line) use ($warehouse, &$taken): array {
            $left = $line->units;
            $take = [];
            $batches = ProductBatch::withoutGlobalScopes()->active()->where('product_id', $line->productId)->whereNotNull('expiry_date')->whereDate('expiry_date', '>=', today())
                ->when($line->variantKey !== '', static fn ($query) => $query->where('variant', $line->variantKey))->when($warehouse !== null, static fn ($query) => $query->where('warehouse_id', $warehouse))
                ->orderBy('expiry_date')->orderBy('id')->get();
            foreach ($batches as $batch) {
                $units = min($left, $batch->quantity - ($taken[$batch->id] ?? 0));
                if ($units > 0) {
                    $take[] = ['batch' => (string) $batch->batch_number, 'expires' => $batch->expiry_date->format('Y-m-d'), 'units' => $units];
                    $taken[$batch->id] = ($taken[$batch->id] ?? 0) + $units;
                    $left -= $units;
                }
            }

            return ['line' => $line, 'take' => $take, 'without_a_batch' => $left];
        })->filter(static fn (array $row): bool => $row['take'] !== [])->values();
    }
}
