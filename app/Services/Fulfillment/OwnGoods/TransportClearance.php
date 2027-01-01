<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Models\CarrierGoodsClearance;
use App\Models\OtoGoodsKind;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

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

        return self::missingAmong(clearances: $this->ofTheseKinds($kinds), kinds: $kinds, provider: $provider, accountKey: $accountKey, service: $service, road: $road);
    }

    /** @param list<string> $kinds @return Collection<int, CarrierGoodsClearance> what is cleared today, of every company */
    public function ofTheseKinds(array $kinds): Collection
    {
        return $kinds === [] ? new Collection() : CarrierGoodsClearance::query()->whereIn('kind', $kinds)
            ->where(static fn ($still) => $still->whereNull('valid_until')->orWhere('valid_until', '>=', now()->toDateString()))->get();
    }

    /**
     * @param Collection<int, CarrierGoodsClearance> $clearances
     * @param list<string> $kinds
     * @return list<string>
     */
    public static function missingAmong(Collection $clearances, array $kinds, string $provider, string $accountKey, string $service, string $road): array
    {
        $cleared = $clearances->filter(static fn (CarrierGoodsClearance $one): bool => $one->provider === $provider && $one->account_key === $accountKey
            && in_array((string) $one->service, ['', $service], true) && in_array((string) $one->road, ['', $road], true))->pluck('kind')->all();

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
