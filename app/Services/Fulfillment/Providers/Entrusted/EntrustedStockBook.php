<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\EntrustedGood;
use App\Models\EntrustedParcel;
use App\Models\EntrustedParcelUnit;
use App\Models\EntrustedStock;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Database\Query\JoinClause;

/** What a company said stands in its warehouse. It is a reading with an hour on it: an old one promises nothing, and none of it is the stock the shop sells from. */
class EntrustedStockBook
{
    private const MINUTES = 30;

    public function __construct(private readonly EntrustedCompanies $companies)
    {
    }

    /** @return int how many SKUs the company answered for @throws EntrustedRefusal */
    public function read(int $accountId): int
    {
        $account = $this->companies->opened($accountId, EntrustedService::Fulfilment, CarrierOperation::ReadStock);
        $warehouse = $this->companies->warehouse($account);
        $read = 0;
        foreach (EntrustedGood::where('carrier_account_id', $accountId)->where('state', EntrustedGood::AGREED)->orderBy('id')->pluck('company_sku')->chunk($warehouse->skusAtOnce()) as $skus) {
            $asked = now();
            $rows = $warehouse->stockOf($account, $skus->values()->all());
            foreach ($rows as $row) {
                EntrustedStock::updateOrCreate(
                    ['carrier_account_id' => $accountId, 'company_sku' => $row['company_sku'], 'warehouse_code' => $row['warehouse_code'] ?? ''],
                    $row + ['read_at' => $asked],
                );
            }
            $read += count($rows);
        }

        return $read;
    }

    public function covers(ProviderConfig $account, EntrustedParcel $parcel): bool
    {
        return $this->has($account, $parcel->units->groupBy('company_sku')->map(static fn ($same): int => (int) $same->sum('quantity'))->all(), $parcel->provider_fulfillment_id);
    }

    /** @param array<string, int> $wanted quantity by the company's SKU @param int|null $except a parcel whose own units are not counted against it */
    public function has(ProviderConfig $account, array $wanted, ?int $except = null): bool
    {
        $freshFrom = now()->subMinutes(max(1, $account->int('stock_minutes') ?? self::MINUTES));
        $rows = EntrustedStock::where('carrier_account_id', $account->accountId)->whereIn('company_sku', array_map(strval(...), array_keys($wanted)))->whereNotNull('available')->where('read_at', '>=', $freshFrom)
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
        return (int) EntrustedParcelUnit::query()
            ->join('carrier_parcel_units', static fn (JoinClause $same) => $same
                ->on('carrier_parcel_units.provider_fulfillment_id', '=', 'entrusted_parcel_units.provider_fulfillment_id')->on('carrier_parcel_units.order_detail_id', '=', 'entrusted_parcel_units.order_detail_id'))
            ->join('entrusted_parcels', 'entrusted_parcels.provider_fulfillment_id', '=', 'entrusted_parcel_units.provider_fulfillment_id')
            ->join('provider_fulfillments', 'provider_fulfillments.id', '=', 'entrusted_parcels.provider_fulfillment_id')
            ->where('entrusted_parcels.carrier_account_id', $accountId)->where('entrusted_parcel_units.company_sku', $sku)
            ->where('provider_fulfillments.status', '!=', 'cancelled')
            ->when($except !== null, static fn ($others) => $others->where('entrusted_parcels.provider_fulfillment_id', '!=', $except))
            ->where(static fn ($others) => $others->where('entrusted_parcels.state', EntrustedParcel::ASKED)
                // Of two that both wait the one made first goes first: counted against each other, neither would ever go.
                ->orWhere(static fn ($waiting) => $waiting->where('entrusted_parcels.state', EntrustedParcel::NONE)->when($except !== null, static fn ($earlier) => $earlier->where('entrusted_parcels.provider_fulfillment_id', '<', $except)))
                ->orWhere(static fn ($made) => $made->where('entrusted_parcels.state', EntrustedParcel::MADE)->where('provider_fulfillments.submitted_at', '>=', $readAt)))
            ->sum('carrier_parcel_units.quantity');
    }
}
