<?php

namespace App\Models;

use App\Enums\Fulfillment\OwnerOfTheCount;
use Illuminate\Database\Eloquent\Model;

/** What one account of a shipping company is used for beyond sending parcels. Every switch is off until a person puts it on. */
class CarrierDesk extends Model
{
    protected $table = 'carrier_desks';

    protected $guarded = [];

    protected $casts = [
        'matches_goods' => 'boolean',
        'makes_goods' => 'boolean',
        'reads_stock' => 'boolean',
        'writes_stock' => 'boolean',
        'sends_goods_in' => 'boolean',
        'packs' => 'boolean',
        'offers_pickup' => 'boolean',
        'reads_money' => 'boolean',
        'books_costs' => 'boolean',
        'has_a_warehouse_system' => 'boolean',
        'warehouse_system_asked_at' => 'datetime',
        'goods_listed_at' => 'datetime',
        'owner' => OwnerOfTheCount::class,
        'updated_by' => 'integer',
    ];

    public const SWITCHES = ['matches_goods', 'makes_goods', 'reads_stock', 'writes_stock', 'sends_goods_in', 'packs', 'offers_pickup', 'reads_money', 'books_costs'];
}
