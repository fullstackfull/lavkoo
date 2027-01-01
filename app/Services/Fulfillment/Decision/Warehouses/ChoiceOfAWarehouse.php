<?php

namespace App\Services\Fulfillment\Decision\Warehouses;

use App\Enums\Fulfillment\WarehouseChoice;
use App\Models\BusinessSetting;
use App\Models\Warehouse;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Storefront\ProductCountry;
use Illuminate\Support\Facades\DB;

/** What the owner chose for each market: which warehouse sends goods that several hold. A market nobody chose for stays "not decided". */
final readonly class ChoiceOfAWarehouse
{
    public const SETTING = 'warehouse_of_a_basket';

    public function __construct(private AuditLogger $audit)
    {
    }

    /** @return array{choice: WarehouseChoice, order: list<int>} */
    public function of(?string $market): array
    {
        $said = $this->all()[$market] ?? [];

        return ['choice' => WarehouseChoice::tryFrom((string) ($said['choice'] ?? '')) ?? WarehouseChoice::NotDecided, 'order' => array_map(intval(...), $said['order'] ?? [])];
    }

    /**
     * @param list<int> $order the warehouses, the first one first; only where the owner writes an order
     * @throws NotAllowed where the market or a warehouse is not there, or an order is empty
     */
    public function write(string $market, WarehouseChoice $choice, array $order = []): void
    {
        $order = $choice === WarehouseChoice::InTheOwnersOrder ? array_values(array_unique(array_map(intval(...), $order))) : [];
        $wrong = array_filter([
            in_array($market, ProductCountry::offered(), true) ? null : new Reason(key: 'this_market_is_not_there'),
            $choice === WarehouseChoice::InTheOwnersOrder && $order === [] ? new Reason(key: 'an_order_of_warehouses_names_at_least_one') : null,
            $order !== [] && Warehouse::query()->whereIn('id', $order)->count() !== count($order) ? new Reason(key: 'a_warehouse_of_this_order_is_not_there') : null,
        ]);
        if ($wrong !== []) {
            throw new NotAllowed(array_values($wrong));
        }

        DB::transaction(function () use ($market, $choice, $order): void {
            $kept = BusinessSetting::query()->where('type', self::SETTING)->lockForUpdate()->value('value');
            $all = json_decode((string) $kept, true) ?: [];
            $before = $all[$market] ?? null;
            $all[$market] = ['choice' => $choice->value, 'order' => $order];
            BusinessSetting::query()->updateOrCreate(['type' => self::SETTING], ['value' => json_encode($all)]);
            $this->audit->record(action: 'shipping.warehouse_of_a_basket_chosen', subject: ['type' => 'market', 'id' => $market], before: $before, after: $all[$market]);
        });
        clearWebConfigCacheKeys();
    }

    /** @return array<string, array{choice: string, order: list<int>}> by market */
    private function all(): array
    {
        $said = getWebConfig(name: self::SETTING);

        return is_string($said) ? (json_decode($said, true) ?: []) : (array) $said;
    }
}
