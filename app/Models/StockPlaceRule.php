<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** What a shop says of a place its goods stand in. A place without one is as it always was. */
class StockPlaceRule extends Model
{
    private const READY = 'stock_place_rules.is_ready';

    protected $table = 'stock_place_rules';

    protected $guarded = [];

    protected $casts = [
        'inventory_location_id' => 'integer', 'image_of_location_id' => 'integer', 'trusted_hours' => 'integer', 'shortest_life_days' => 'integer', 'stops_when_old' => 'boolean',
    ];

    /** Asked once, as long as the answer is yes. */
    public static function isReady(): bool
    {
        if (!app()->bound(self::READY) && Schema::hasTable('stock_place_rules')) {
            app()->instance(self::READY, true);
        }

        return app()->bound(self::READY);
    }
}
