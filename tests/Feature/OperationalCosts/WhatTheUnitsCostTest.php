<?php

namespace Tests\Feature\OperationalCosts;

use App\Models\InventoryLocation;
use App\Services\OperationalCosts\InventoryCostLayerService;
use App\Services\OperationalCosts\Returns\WhatTheUnitsCost;
use Tests\Feature\SalesChannels\AdminSalesChannelsTestCase;
use Tests\Support\CreatesOperationalCostData;
use Tests\Support\CreatesReturnableSales;

/** What returned units had cost when they left the stock: read from the layers they were taken from, never reckoned. */
class WhatTheUnitsCostTest extends AdminSalesChannelsTestCase
{
    use CreatesOperationalCostData;
    use CreatesReturnableSales;

    public function test_the_cost_of_the_units_is_what_was_taken_from_the_layers_for_the_line(): void
    {
        $line = $this->returnableSale($this->trendyolAccount(), $this->stockLocation('Own warehouse', type: InventoryLocation::TYPE_OWN, provider: null));

        $cost = app(WhatTheUnitsCost::class)->of($line->newCollection([$line]))[$line->id];

        $this->assertSame(3, $cost['units']);
        $this->assertSame('30.00', $cost['total']->toScale(2));
        $this->assertSame('10.00', $cost['each']->toScale(2));
        $this->assertSame('SAR', $cost['currency']);
    }

    public function test_a_line_whose_cost_was_given_back_or_never_recognised_has_none(): void
    {
        $line = $this->returnableSale($this->trendyolAccount(), $this->stockLocation('Own warehouse', type: InventoryLocation::TYPE_OWN, provider: null));
        app(InventoryCostLayerService::class)->reverse('channel_order_line', $line->id);

        $this->assertSame([], app(WhatTheUnitsCost::class)->of($line->newCollection([$line])));
    }
}
