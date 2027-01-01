<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Models\CarrierPlace;
use App\Models\CarrierPlaceOwner;
use App\Models\InventoryLocation;
use App\Services\AuditLogger;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The places of an account, what each of them is to the shop, and whose count is the true one there.
 *
 * A place the company only takes parcels from holds no goods, so nothing is ever read from it or written to it. A contract with a warehouse is made outside
 * of every API: it is typed in here, and until a person has put a proof beside it the page says that it is only written down.
 */
class StockPlaces
{
    public function __construct(private readonly CarrierDesks $desks, private readonly AuditLogger $audit)
    {
    }

    /**
     * @param array<string, mixed> $said
     *
     * @throws NotDone
     */
    public function save(string $provider, string $accountKey, array $said, ?int $by): CarrierPlace
    {
        $pattern = PatternOfAPlace::from((string) $said['pattern']);
        if ($pattern === PatternOfAPlace::WarehouseSystem && $this->desks->of($provider, $accountKey)->has_a_warehouse_system !== true) {
            throw new NotDone(translate('the_company_has_not_said_that_this_account_has_a_warehouse_system'));
        }
        if ($pattern->needsAContract() && (trim((string) ($said['contract_with'] ?? '')) === '' || trim((string) ($said['contract_number'] ?? '')) === '')) {
            throw new NotDone(translate('write_with_whom_the_contract_of_this_warehouse_is_and_its_number'));
        }

        return DB::transaction(function () use ($provider, $accountKey, $said, $pattern, $by): CarrierPlace {
            $place = CarrierPlace::query()->ofAccount($provider, $accountKey)->where('code', $said['code'])->lockForUpdate()->first()
                ?? new CarrierPlace(['provider' => $provider, 'account_key' => $accountKey, 'code' => $said['code']]);
            $before = $place->exists ? $place->getAttributes() : null;
            $contract = $pattern->needsAContract() ? array_intersect_key($said, array_flip(['contract_with', 'contract_number', 'contract_from', 'contract_until'])) : [];
            $isAnotherContract = $place->exists && ($contract['contract_number'] ?? null) !== $place->contract_number;
            $place->fill($contract + [
                'name' => $said['name'], 'pattern' => $pattern, 'warehouse_id' => $said['warehouse_id'] ?? null,
                'owner' => $pattern->mayHoldTheGoods() ? ($said['owner'] ?? null) : null,
                'is_active' => (bool) ($said['is_active'] ?? true), 'updated_by' => $by,
            ] + ($isAnotherContract ? ['contract_proof' => null, 'contract_proved_at' => null, 'contract_proved_by' => null] : []))->save();
            if ($pattern->mayHoldTheGoods()) {
                $place->inventory_location_id ??= $this->locationOf($place)->id;
                $place->save();
            }
            $this->audit->record(action: 'carrier_place.saved', subject: $place, before: $before, after: $place->getAttributes());

            return $place;
        });
    }

    /** Somebody has the contract before them and says where its proof is kept. */
    public function proveContract(CarrierPlace $place, string $proof, ?int $by): void
    {
        if (!$place->pattern->needsAContract()) {
            throw new NotDone(translate('this_place_has_no_contract'));
        }
        $place->fill(['contract_proof' => $proof, 'contract_proved_at' => now(), 'contract_proved_by' => $by])->save();
        $this->audit->record(action: 'carrier_place.contract_proved', subject: $place, after: ['proof' => $proof]);
    }

    /**
     * A place of the company that holds goods of the shop, by a contract somebody has proved where it takes one, and not yet run out.
     *
     * @throws NotDone
     */
    public function mustBeStorage(CarrierPlace $place): void
    {
        if (!$place->is_active || !$place->pattern->mayHoldTheGoods() || $place->inventory_location_id === null) {
            throw new NotDone(translate('this_place_holds_no_goods_of_the_shop'));
        }
        if (!$place->pattern->needsAContract()) {
            return;
        }
        if ($place->contract_proved_at === null) {
            throw new NotDone(translate('the_contract_of_this_place_is_only_written_down_and_not_proved'));
        }
        if ($place->contract_from?->isFuture() || $place->contract_until?->endOfDay()->isPast()) {
            throw new NotDone(translate('the_contract_of_this_place_does_not_cover_today'));
        }
    }

    /** Whose count is the true one: what was said of the thing itself, then of the place, then of the account. */
    public function ownerOf(CarrierPlace $place, int $productId, string $variantKey = ''): OwnerOfTheCount
    {
        if (!$place->pattern->mayHoldTheGoods()) {
            return OwnerOfTheCount::Shop;
        }
        $own = CarrierPlaceOwner::query()->where('carrier_place_id', $place->id)->where('product_id', $productId)
            ->whereIn('variant_key', array_unique([$variantKey, '']))->get()->sortByDesc(static fn (CarrierPlaceOwner $row): bool => $row->variant_key === $variantKey)->first();

        return $own?->owner ?? $place->owner ?? $this->desks->of($place->provider, $place->account_key)->owner;
    }

    public function sayOwner(CarrierPlace $place, int $productId, string $variantKey, OwnerOfTheCount $owner, ?int $by): void
    {
        $row = CarrierPlaceOwner::query()->updateOrCreate(
            ['carrier_place_id' => $place->id, 'product_id' => $productId, 'variant_key' => $variantKey],
            ['owner' => $owner, 'updated_by' => $by],
        );
        $this->audit->record(action: 'carrier_place.owner_said', subject: $row, after: $row->getAttributes());
    }

    /** A place of its own among the places stock lives in. Nothing sells from it and no channel is shown it. */
    private function locationOf(CarrierPlace $place): InventoryLocation
    {
        $code = 'carrier-' . substr(hash('sha256', implode('|', [$place->provider, $place->account_key, $place->code])), 0, 24);
        $market = $this->desks->account($place->provider, $place->account_key)->country;

        return InventoryLocation::query()->firstOrCreate(['code' => $code], [
            'name' => $place->name, 'type' => InventoryLocation::TYPE_OTHER, 'source_of_truth' => InventoryLocation::TRUTH_PROVIDER,
            'storefront_sellable' => false, 'publishable_channels' => [], 'is_active' => true,
        ] + ($market !== '' && Schema::hasColumn('inventory_locations', InventoryLocationMarket::COLUMN) ? [InventoryLocationMarket::COLUMN => $market] : []));
    }
}
