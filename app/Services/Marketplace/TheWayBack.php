<?php

namespace App\Services\Marketplace;

use App\Models\ReturnShipment;
use Illuminate\Support\Facades\Schema;

/** How many returns stand at each place of the way back, for whoever is asking: the model itself leaves out the orders of a market an employee does not see. */
final class TheWayBack
{
    /** @return array<string, int> */
    public static function standing(): array
    {
        if (! Schema::hasTable('return_shipments')) {
            return [];
        }

        return ReturnShipment::query()->selectRaw('status, count(*) as returns')->groupBy('status')->pluck('returns', 'status')->map(static fn (int|string $count): int => (int) $count)->all();
    }
}
