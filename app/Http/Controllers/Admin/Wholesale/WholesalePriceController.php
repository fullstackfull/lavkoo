<?php

namespace App\Http\Controllers\Admin\Wholesale;

use App\Models\WholesaleGroup;
use App\Traits\WritesWholesalePrices;

/** What the groups pay for the goods of the platform. */
class WholesalePriceController extends WholesalePages
{
    use WritesWholesalePrices;

    protected function sellerId(): ?int
    {
        return null;
    }

    protected function group(int $id): WholesaleGroup
    {
        return WholesaleGroup::query()->findOrFail($id);
    }
}
