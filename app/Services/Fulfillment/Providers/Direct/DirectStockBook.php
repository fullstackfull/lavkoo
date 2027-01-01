<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\DirectGood;
use App\Models\DirectParcel;
use App\Models\DirectParcelUnit;
use App\Models\DirectStock;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Facades\DB;

/** What a company said stands in its warehouse. It is a reading with an hour on it: an old one promises nothing, and none of it is the stock the shop sells from. */
class DirectStockBook
{
    private const MINUTES = 30;

    public function __construct(private readonly DirectCompanies $companies)
    {
    }

    /** @return int how many SKUs the company answered for @throws DirectRefusal */
    public function read(int $accountId): int
    {
        $account = $this->companies->opened($accountId, DirectService::Fulfilment, CarrierOperation::ReadStock);
        $warehouse = $this->companies->warehouse($account);
        $read = 0;
        foreach (DirectGood::where('carrier_account_id', $accountId)->where('state', DirectGood::AGREED)->orderBy('id')->pluck('company_sku')->chunk($warehouse->skusAtOnce()) as $skus) {
            $asked = now();
            $rows = $warehouse->stockOf($account, $skus->values()->all());
            foreach ($rows as $row) {
                DirectStock::updateOrCreate(
                    ['carrier_account_id' => $accountId, 'company_sku' => $row['company_sku'], 'warehouse_code' => $row['warehouse_code'] ?? ''],
                    $row + ['read_at' => $asked],
                );
            }
            $read += count($rows);
        }

        return $read;
    }

    public function covers(ProviderConfig $account, DirectParcel $parcel): bool
    {
        return $this->has($account, $parcel->units->groupBy('company_sku')->map(static fn ($same): int => (int) $same->sum('quantity'))->all(), $parcel->provider_fulfillment_id);
    }

    /** @param array<string, int> $wanted quantity by the company's SKU @param int|null $except a parcel whose own units are not counted against it */
    public function has(ProviderConfig $account, array $wanted, ?int $except = null): bool
    {
        $freshFrom = now()->subMinutes(max(1, $account->int('stock_minutes') ?? self::MINUTES));
        $rows = DirectStock::where('carrier_account_id', $account->accountId)->whereIn('company_sku', array_map(strval(...), array_keys($wanted)))->whereNotNull('available')->where('read_at', '>=', $freshFrom)
            ->get()->groupBy('company_sku');
        foreach ($wanted as $sku => $quantity) {
            $ofIt = $rows[$sku] ?? null;
            if ($ofIt === null || $ofIt->sum('available') - $this->promisedSince((int) $account->accountId, (string) $sku, $ofIt->min('read_at'), $except) < $quantity) {
                return false;
            }
        }

        return true;
    }

    /** Units of other parcels the reading cannot know of: still waiting here, or put to the company after it was asked. */
    private function promisedSince(int $accountId, string $sku, mixed $readAt, ?int $except): int
    {
        return (int) DirectParcelUnit::query()
            ->join('direct_parcels', 'direct_parcels.provider_fulfillment_id', '=', 'direct_parcel_units.provider_fulfillment_id')
            ->join('provider_fulfillments', 'provider_fulfillments.id', '=', 'direct_parcels.provider_fulfillment_id')
            ->where('direct_parcels.carrier_account_id', $accountId)->where('direct_parcel_units.company_sku', $sku)
            ->where('provider_fulfillments.status', '!=', 'cancelled')
            ->when($except !== null, static fn ($others) => $others->where('direct_parcels.provider_fulfillment_id', '!=', $except))
            ->where(static fn ($others) => $others->where('direct_parcels.state', DirectParcel::ASKED)
                // Of two that both wait the one made first goes first: counted against each other, neither would ever go.
                ->orWhere(static fn ($waiting) => $waiting->where('direct_parcels.state', DirectParcel::NONE)->when($except !== null, static fn ($earlier) => $earlier->where('direct_parcels.provider_fulfillment_id', '<', $except)))
                ->orWhere(static fn ($made) => $made->where('direct_parcels.state', DirectParcel::MADE)->where('provider_fulfillments.submitted_at', '>=', $readAt)))
            ->sum(DB::raw('direct_parcel_units.quantity'));
    }
}
