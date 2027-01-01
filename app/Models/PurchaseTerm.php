<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryProductRowScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How one supplier sends a product: at least so many, in cartons of so many, and whether it is the one it is usually ordered from. */
class PurchaseTerm extends Model
{
    protected $fillable = ['product_id', 'supplier_id', 'smallest_order', 'carton_of', 'is_usual'];

    protected $casts = [
        'product_id' => 'integer',
        'supplier_id' => 'integer',
        'smallest_order' => 'integer',
        'carton_of' => 'integer',
        'is_usual' => 'boolean',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new StaffCountryProductRowScope());
    }
}
