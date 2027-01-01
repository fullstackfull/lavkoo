<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Models\CarrierGoodsClearance;
use App\Models\OtoGoodsKind;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use Carbon\CarbonInterface;

/**
 * Perfume, sprays and liquids travel only with a company that said it takes them, on the service and the road it said it for. What nobody cleared waits; that
 * a company drives a road is no proof that it takes these goods there.
 *
 * Which goods are of which kind is written once for the whole shop, by category (`oto_goods_kinds`).
 */
class TransportClearance
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param list<int> $categoryIds
     * @return list<string> the kinds no clearance covers today
     */
    public function missing(string $provider, string $accountKey, string $service, string $road, array $categoryIds): array
    {
        $kinds = self::kindsOf($categoryIds);
        if ($kinds === []) {
            return [];
        }
        $cleared = CarrierGoodsClearance::query()->where('provider', $provider)->where('account_key', $accountKey)->whereIn('kind', $kinds)
            ->whereIn('service', array_unique(['', $service]))->whereIn('road', array_unique(['', $road]))
            ->where(static fn ($still) => $still->whereNull('valid_until')->orWhere('valid_until', '>=', now()->toDateString()))->pluck('kind')->all();

        return array_values(array_diff($kinds, $cleared));
    }

    public function clear(string $provider, string $accountKey, string $kind, string $proof, string $service = '', string $road = '', ?CarbonInterface $validUntil = null, ?int $by = null): CarrierGoodsClearance
    {
        $clearance = CarrierGoodsClearance::updateOrCreate(
            ['provider' => $provider, 'account_key' => $accountKey, 'service' => $service, 'road' => $road, 'kind' => $kind],
            ['proof' => $proof, 'valid_until' => $validUntil?->toDateString(), 'cleared_by' => $by],
        );
        $this->audit->record(action: 'carrier_goods.cleared', subject: $clearance, after: $clearance->only(['provider', 'account_key', 'service', 'road', 'kind', 'proof', 'valid_until']));

        return $clearance;
    }

    public function withdraw(CarrierGoodsClearance $clearance): void
    {
        $clearance->delete();
        $this->audit->record(action: 'carrier_goods.clearance_withdrawn', subject: $clearance, before: $clearance->only(['provider', 'account_key', 'service', 'road', 'kind', 'proof', 'valid_until']));
    }

    /** @param list<int> $categoryIds @return list<string> */
    public static function kindsOf(array $categoryIds): array
    {
        return $categoryIds === [] || !OtoSchema::has('oto_goods_kinds') ? [] : OtoGoodsKind::whereIn('category_id', $categoryIds)->distinct()->orderBy('kind')->pluck('kind')->all();
    }
}
