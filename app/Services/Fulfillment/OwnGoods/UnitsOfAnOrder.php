<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\CarrierParcelUnit;
use App\Models\Order;
use App\Models\OtoParcel;
use App\Models\OtoParcelUnit;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Contracts\TellsTheUnitsOfAParcel;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedHolds;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Support\ProviderCurrency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which units of an order this shop sends itself, and which of them are in a parcel already.
 *
 * A line another carrier's record names is that carrier's and is not seen here at all. Only a cancelled parcel gives its units back, and only once its
 * order is closed at OTO too: an order left open there could still be sent from its panel. One that was lost or came back to the sender still holds
 * them, and what goes out again for it is a replacement that names it.
 *
 * OTO keeps the units of its parcels in a book of its own, and every other carrier of the shop's goods shares one. What is
 * free is judged over all of them, so a unit that goes out one way cannot also go out another.
 */
class UnitsOfAnOrder implements TellsTheUnitsOfAParcel
{
    public function __construct(private readonly ProviderCurrency $currency)
    {
    }

    /** @return Collection<int, object{id: int, product_id: int|null, variant_key: string, quantity: int, left: int, sku: string, title: string, total: float|null, currency: string, weight_grams: int|null, hs_code: string|null, origin_country: string|null, category_ids: list<int>}> by order line */
    public function linesOf(Order $order): Collection
    {
        $elsewhere = ProviderFulfillmentItem::where('order_id', $order->id)->where('provider', '!=', ProviderFulfillmentItem::SOURCE_IN_HOUSE)->pluck('order_detail_id')->all();
        $taken = $this->everywhere((int) $order->id)->groupBy('order_detail_id')->map(static fn (Collection $units): int => (int) $units->sum('quantity'));
        $currency = $this->currency->forOrder($order);

        return DB::table('order_details')->where('order_id', $order->id)->whereNotIn('id', $elsewhere)->orderBy('id')->get()
            ->map(static function (object $line) use ($taken, $currency): ?object {
                $product = json_decode((string) $line->product_details, true) ?: [];
                if (($product['product_type'] ?? 'physical') === 'digital') {
                    return null;
                }
                $stored = (float) $line->price * (int) $line->qty - (float) $line->discount + ($line->tax_model === 'exclude' ? (float) $line->tax : 0.0);
                $variation = collect(is_string($product['variation'] ?? null) ? json_decode($product['variation'], true) : ($product['variation'] ?? []))
                    ->first(static fn (mixed $entry): bool => is_array($entry) && ($entry['type'] ?? null) === $line->variant && (string) $line->variant !== '');

                return (object) [
                    'id' => (int) $line->id,
                    'product_id' => $line->product_id === null ? null : (int) $line->product_id,
                    'variant_key' => (string) $line->variant,
                    'quantity' => (int) $line->qty,
                    'left' => (int) $line->qty - ($taken[$line->id] ?? 0),
                    'sku' => mb_substr((string) ($variation['sku'] ?? $product['code'] ?? '') ?: 'L' . $line->id, 0, 170),
                    'title' => mb_substr(trim((string) ($product['name'] ?? '')) ?: 'L' . $line->id, 0, 255),
                    'total' => $currency->fromStored($stored),
                    'currency' => $currency->code(),
                    'weight_grams' => is_numeric($product['weight_grams'] ?? null) ? (int) $product['weight_grams'] : null,
                    'hs_code' => ($product['hs_code'] ?? null) ?: null,
                    'origin_country' => ($product['origin_country'] ?? null) ?: null,
                    'category_ids' => self::categoriesOf($product),
                ];
            })
            ->filter()->keyBy('id');
    }

    /** @return Collection<int, OtoParcelUnit|CarrierParcelUnit> of every parcel of the order that was not cancelled; replacements apart, which hold no unit of the sale */
    public function inParcels(int $orderId): Collection
    {
        return $this->throughOto($orderId)->toBase()->concat($this->throughOthers($orderId));
    }

    /** What is in a parcel of a book that is not read by {@see inParcels}: a unit has one parcel, whichever way it travels. */
    public function heldElsewhere(int $orderId): Collection
    {
        return EntrustedHolds::of($orderId)->toBase();
    }

    /** Every unit that is in a parcel, here or there. */
    public function everywhere(int $orderId): Collection
    {
        return $this->inParcels($orderId)->toBase()->concat($this->heldElsewhere($orderId));
    }

    /** @return Collection<int, OtoParcelUnit|CarrierParcelUnit> */
    public function of(ProviderFulfillment $shipment): Collection
    {
        return match (true) {
            $shipment->provider === OtoAccounts::CODE => OtoParcelUnit::where('provider_fulfillment_id', $shipment->id)->orderBy('id')->get(),
            CarrierParcelSchema::ready() => CarrierParcelUnit::where('provider_fulfillment_id', $shipment->id)->orderBy('id')->get(),
            default => collect(),
        };
    }

    /** @return Collection<int, OtoParcelUnit> */
    private function throughOto(int $orderId): Collection
    {
        return !OtoSchema::ready() ? collect() : OtoParcelUnit::query()
            ->join('provider_fulfillments', 'provider_fulfillments.id', '=', 'oto_parcel_units.provider_fulfillment_id')
            ->join('oto_parcels', 'oto_parcels.provider_fulfillment_id', '=', 'oto_parcel_units.provider_fulfillment_id')
            ->where('oto_parcel_units.order_id', $orderId)
            ->whereNull('oto_parcels.replaces_fulfillment_id')
            ->where(static fn (Builder $holds): Builder => $holds->where('provider_fulfillments.status', '!=', FulfillmentStatus::Cancelled->value)
                ->orWhereIn('oto_parcels.order_state', [OtoParcel::ASKED, OtoParcel::MADE]))
            ->get(['oto_parcel_units.*']);
    }

    /** @return Collection<int, CarrierParcelUnit> */
    private function throughOthers(int $orderId): Collection
    {
        return !CarrierParcelSchema::ready() ? collect() : CarrierParcelUnit::query()
            ->join('provider_fulfillments', 'provider_fulfillments.id', '=', 'carrier_parcel_units.provider_fulfillment_id')
            ->join('carrier_parcels', 'carrier_parcels.provider_fulfillment_id', '=', 'carrier_parcel_units.provider_fulfillment_id')
            ->where('carrier_parcel_units.order_id', $orderId)
            ->whereNull('carrier_parcels.replaces_fulfillment_id')
            // Cancelled here while nobody knows whether it was booked there: it can still be carried, so its units stay with it.
            ->where(static fn (Builder $holds): Builder => $holds->where('provider_fulfillments.status', '!=', FulfillmentStatus::Cancelled->value)->orWhere('carrier_parcels.may_be_there', true))
            ->get(['carrier_parcel_units.*']);
    }

    /** @param array<string, mixed> $product @return list<int> */
    public static function categoriesOf(array $product): array
    {
        $listed = $product['category_ids'] ?? [];
        $listed = is_string($listed) ? (json_decode($listed, true) ?: []) : $listed;
        $ids = array_map(static fn (mixed $entry): int => (int) (is_array($entry) ? ($entry['id'] ?? 0) : $entry), (array) $listed);

        return array_values(array_unique(array_filter([...$ids, (int) ($product['category_id'] ?? 0), (int) ($product['sub_category_id'] ?? 0), (int) ($product['sub_sub_category_id'] ?? 0)])));
    }
}
