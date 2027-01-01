<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One request to one supplier to send the goods of one sale straight to its customer. No stock is ever counted from it. */
class DirectOrder extends Model
{
    protected $table = 'direct_orders';

    protected $guarded = [];

    protected $casts = [
        'supplier_id' => 'integer',
        'agreement_id' => 'integer',
        'sale_id' => 'integer',
        'order_id' => 'integer',
        'external_order_mapping_id' => 'integer',
        'account_id' => 'integer',
        'legal_entity_id' => 'integer',
        'provider_fulfillment_id' => 'integer',
        'version' => 'integer',
        'created_by' => 'integer',
        'sent_at' => 'datetime',
        'accepted_at' => 'datetime',
        'called_off_at' => 'datetime',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DirectOrderLine::class, 'direct_order_id')->orderBy('id');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(DirectCollection::class, 'direct_order_id')->orderBy('id');
    }
}
