<?php

namespace App\Services\Fulfillment\Decision\Warehouses;

use App\Enums\Fulfillment\WarehouseChoice;
use App\Models\Warehouse;
use App\Services\Fulfillment\Decision\ChoicesOfTheMarkets;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;

/** What the owner chose for each market: which warehouse sends goods that several hold. A market nobody chose for stays "not decided". */
final readonly class ChoiceOfAWarehouse
{
    public const SETTING = 'warehouse_of_a_basket';

    public function __construct(private ChoicesOfTheMarkets $choices)
    {
    }

    /** @return array{choice: WarehouseChoice, order: list<int>} */
    public function of(?string $market): array
    {
        $said = $this->choices->of(self::SETTING, $market);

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
            $choice === WarehouseChoice::InTheOwnersOrder && $order === [] ? new Reason(key: 'an_order_of_warehouses_names_at_least_one') : null,
            $order !== [] && Warehouse::query()->whereIn('id', $order)->count() !== count($order) ? new Reason(key: 'a_warehouse_of_this_order_is_not_there') : null,
        ]);
        $this->choices->write(self::SETTING, $market, ['choice' => $choice->value, 'order' => $order], action: 'shipping.warehouse_of_a_basket_chosen', wrong: array_values($wrong));
    }
}
