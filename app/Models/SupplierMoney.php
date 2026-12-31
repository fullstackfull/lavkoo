<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money given to a supplier or taken back from them. It is never a cost. */
class SupplierMoney extends Model
{
    protected $table = 'supplier_money';

    protected $guarded = [];

    protected $casts = [
        'supplier_id' => 'integer',
        'legal_entity_id' => 'integer',
        'created_by' => 'integer',
        'amount' => 'decimal:6',
        'happened_on' => 'date',
    ];

    public function uses(): HasMany
    {
        return $this->hasMany(SupplierMoneyUse::class, 'supplier_money_id')->orderBy('id');
    }
}
