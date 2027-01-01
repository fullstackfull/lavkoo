<?php

namespace App\Models;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\WhenOdooIsSilent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A shelf of ours and the location of Odoo it is, with the one owner of its balance and of each stage. */
class OdooStockPlace extends Model
{
    protected $table = 'odoo_stock_places';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer',
        'location_id' => 'integer',
        'remote_location_id' => 'integer',
        'remote_unfit_location_id' => 'integer',
        'remote_delivery_type_id' => 'integer',
        'remote_receipt_type_id' => 'integer',
        'remote_customer_location_id' => 'integer',
        'balance_owner' => KeptBy::class,
        'hold_owner' => KeptBy::class,
        'shipping_owner' => KeptBy::class,
        'receiving_owner' => KeptBy::class,
        'sharing' => StockSharing::class,
        'when_silent' => WhenOdooIsSilent::class,
        'silent_margin' => 'integer',
        'longest_age_minutes' => 'integer',
        'shelf_life_days' => 'integer',
        'opened_at' => 'datetime',
        'orders_at_opening' => 'array',
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id')->withoutGlobalScopes();
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNotNull('opened_at')->where('balance_owner', KeptBy::Odoo->value);
    }

    public function isOpen(): bool
    {
        return $this->opened_at !== null && $this->balance_owner === KeptBy::Odoo;
    }

    public function holdsCentrally(): bool
    {
        return $this->isOpen() && $this->sharing === StockSharing::CentralHold && $this->hold_owner === KeptBy::Odoo;
    }
}
