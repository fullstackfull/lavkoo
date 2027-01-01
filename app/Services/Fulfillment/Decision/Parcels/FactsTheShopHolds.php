<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Models\OtoGoodsKind;
use App\Models\PackingUnit;
use App\Models\ShippingZone;
use App\Services\Commerce\SegmentResolver;
use App\Services\Marketplace\ShippingRateService;
use App\Services\Profiles\Credit\OrderCredit;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Shipping\DestinationCountryCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What other parts of the shop wrote down and a rule may ask for: the sides of a piece, its kind, the area an address lies in, and who brought the customer.
 * What nobody wrote down is null, which is "not known", and never an empty answer.
 */
final class FactsTheShopHolds
{
    private const CREDITS = 'profile_order_credits';

    public function __construct(
        private readonly TablesOfTheShop $tables,
        private readonly ShippingRateService $zones,
        private readonly OrderCredit $credit,
        private readonly SegmentResolver $segments,
    ) {
    }

    /**
     * The same lines with what is known about their goods, in two questions whatever their number.
     *
     * @param Collection<int, GoodsLine> $lines
     * @return Collection<int, GoodsLine>
     */
    public function toldOf(Collection $lines): Collection
    {
        $pieces = $this->tables->has('packing_units')
            ? PackingUnit::query()->whereIn('product_id', $lines->map->productId()->unique())->where('units', 1)->whereNotNull(['length_cm', 'width_cm', 'height_cm'])->orderBy('id')->get()
            : new Collection();
        $kinds = $this->tables->has('oto_goods_kinds') ? OtoGoodsKind::query()->get(['category_id', 'kind']) : new Collection();

        return $lines->map(static function (GoodsLine $line) use ($pieces, $kinds): GoodsLine {
            $ofTheProduct = $pieces->where('product_id', $line->productId());
            $piece = $ofTheProduct->firstWhere('variant_key', $line->variant) ?? $ofTheProduct->firstWhere('variant_key', '');

            return $line->knowing(
                sizeMillimetres: $piece === null ? null : array_map(static fn (string $side): int => (int) round((float) $piece->{$side} * 10), ['length_cm', 'width_cm', 'height_cm']),
                goodsKinds: $kinds->isEmpty() ? null : $kinds->whereIn('category_id', $line->categoryIds())->pluck('kind')->unique()->sort()->values()->all(),
            );
        });
    }

    /**
     * The shipping zones of the shop an address lies in, by their numbers.
     *
     * @param string|null $country as the address writes it
     * @return list<string>|null null where the shop has none, or the address says too little
     */
    public function areasOf(?string $country, ?string $region): ?array
    {
        if (trim((string) $country) === '' || !$this->tables->has('shipping_zones')) {
            return null;
        }
        $zones = ShippingZone::query()->where('status', ShippingZone::STATUS_ACTIVE)->orderBy('id')->get();
        $writings = array_unique(array_filter([$country, DestinationCountryCode::of($country)]));
        $ofTheCountry = $zones->filter(static fn (ShippingZone $zone): bool => array_any($writings, $zone->matchesCountry(...)));
        if ($zones->isEmpty() || (trim((string) $region) === '' && $ofTheCountry->contains(static fn (ShippingZone $zone): bool => ($zone->regions ?? []) !== []))) {
            return null;
        }

        return $ofTheCountry->filter(fn (ShippingZone $zone): bool => array_any($writings, fn (string $writing): bool => $this->zones->serves($zone, $writing, $region)))
            ->map(static fn (ShippingZone $zone): string => (string) $zone->id)->values()->all();
    }

    /** The public profile whose link or coupon brought an order; 0 where nobody's did. Where two share it, the one the customer came through last. */
    public function whoBroughtTheOrder(int $orderId): int
    {
        return $this->tables->has(self::CREDITS) ? (int) DB::table(self::CREDITS)->where('order_id', $orderId)->orderByDesc('touched_at')->orderByDesc('id')->value('profile_id') : 0;
    }

    /** The same for a basket, out of the request its customer makes. */
    public function whoBringsTheBasket(): int
    {
        $coupon = request()->input('coupon_code') ?? (request()->hasSession() ? session('coupon_code') : null);

        return (int) ($this->credit->toKeep(request(), is_scalar($coupon) ? (string) $coupon : null)[OrderCredit::KEPT_WITH_A_PAYMENT_AS]['profile_id'] ?? 0);
    }

    /** @return list<string> the groups of customers the shop made, by their keys */
    public function groupsOf(?int $customerId): array
    {
        return $this->segments->segmentsFor($customerId);
    }
}
