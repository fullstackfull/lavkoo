<?php

namespace App\Models;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\WayToShareStorage;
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
        'makes_parcels' => 'boolean',
        'asks_steps' => 'boolean',
        'takes_statements' => 'boolean',
        'fees_in_package' => 'array',
        'has_a_warehouse_system' => 'boolean',
        'warehouse_system_asked_at' => 'datetime',
        'goods_listed_at' => 'datetime',
        'storage_shared_by' => WayToShareStorage::class,
        'owner' => OwnerOfTheCount::class,
        'updated_by' => 'integer',
    ];

    public const SWITCHES = ['matches_goods', 'makes_goods', 'reads_stock', 'writes_stock', 'sends_goods_in', 'packs', 'offers_pickup', 'reads_money', 'books_costs'];

    /** What the shop does with the parcels and the statements of an account, for every company alike. */
    public const SWITCHES_OF_RUNNING = ['makes_parcels', 'asks_steps', 'takes_statements'];

    /** The fees a package can cover, as a statement names them. */
    public const FEES = ['shipping', 'cod_collection', 'return_fee', 'storage_monthly', 'receiving', 'packing', 'other'];

    /** Where the fees of an account are paid, so that each is a cost once: those a package covers, and the platform that takes them for the company. */
    public const WHERE_FEES_ARE_PAID = ['fees_in_package', 'paid_through'];

    /** What only the owner decides, with its answers. Null is "not decided yet"; an answer is shown and written beside a cost, and changes no figure. */
    public const DECISIONS = [
        'goods_belong_to' => ['shop', 'seller', 'warehouse_company'],
        'tax_in_charges' => ['included', 'not_included', 'no_tax'],
        'storage_bills_by' => ['accountant', 'warehouse', 'no_bills'],
    ];

    public function decided(string $question): string
    {
        return translate($this->$question === null ? 'not_decided_yet' : $question . '_' . $this->$question);
    }
}
