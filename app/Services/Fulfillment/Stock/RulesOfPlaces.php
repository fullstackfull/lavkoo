<?php

namespace App\Services\Fulfillment\Stock;

use App\Models\InventoryLocation;
use App\Models\StockPlaceRule;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Depots\NotDone;

/** Writes down what a shop says of a place its goods stand in. A rule that says nothing is taken away, and the place is then as it always was. */
class RulesOfPlaces
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param array{image_of_location_id?: ?int, goods_of?: ?string, trusted_hours?: ?int, shortest_life_days?: ?int, stops_when_old?: bool} $said */
    public function save(InventoryLocation $place, array $said, ?int $by): void
    {
        $imageOf = $said['image_of_location_id'] ?? null;
        $isItsOwnImage = $imageOf === $place->id || StockPlaceRule::query()->where('inventory_location_id', $imageOf)->whereNotNull('image_of_location_id')->exists()
            || ($imageOf !== null && StockPlaceRule::query()->where('image_of_location_id', $place->id)->exists());
        if ($isItsOwnImage || ($imageOf !== null && !InventoryLocation::query()->whereKey($imageOf)->exists())) {
            throw new NotDone(translate('an_image_is_of_a_place_that_is_counted_itself'));
        }
        $rule = StockPlaceRule::query()->firstOrNew(['inventory_location_id' => $place->id]);
        $before = $rule->getAttributes();
        $rule->fill([
            'image_of_location_id' => $imageOf, 'goods_of' => trim((string) ($said['goods_of'] ?? '')), 'trusted_hours' => $said['trusted_hours'] ?? null,
            'shortest_life_days' => $said['shortest_life_days'] ?? null, 'stops_when_old' => (bool) ($said['stops_when_old'] ?? false), 'updated_by' => $by,
        ]);
        $saysNothing = $imageOf === null && $rule->goods_of === '' && $rule->trusted_hours === null && $rule->shortest_life_days === null && !$rule->stops_when_old;
        $saysNothing ? ($rule->exists && $rule->delete()) : $rule->save();
        $this->audit->record(action: 'stock_place_rule.saved', subject: $place, before: $before, after: $saysNothing ? [] : $rule->getAttributes());
    }
}
