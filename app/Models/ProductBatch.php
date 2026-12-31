<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryProductRowScope;
use Illuminate\Database\Eloquent\Model;

/**
 * A dated batch of a product (Phase 3, Stage C).
 */
class ProductBatch extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_DEPLETED = 'depleted';
    public const STATUS_RECALLED = 'recalled';

    protected $fillable = [
        'product_id', 'seller_id', 'variant', 'warehouse_id', 'batch_number', 'expiry_date', 'quantity', 'initial_quantity',
        'status', 'reference_type', 'reference_id', 'note', 'created_by',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'seller_id' => 'integer',
        'warehouse_id' => 'integer',
        'expiry_date' => 'date',
        'quantity' => 'integer',
        'initial_quantity' => 'integer',
        'reference_id' => 'integer',
        'created_by' => 'integer',
    ];

    /** Expired once its date has passed — derived, so it is true even if no sweep has run. */
    public function isExpired(?\DateTimeInterface $now = null): bool
    {
        return $this->expiry_date !== null
            && $this->expiry_date->endOfDay()->lessThan($now ?? now());
    }

    public function mayBeSold(): bool
    {
        return $this->status !== self::STATUS_RECALLED && !$this->isExpired();
    }

    /** Units nobody said a number or a day of. */
    public function isUnnamed(): bool
    {
        return $this->batch_number === null && $this->expiry_date === null;
    }

    /** Still holding stock and not yet expired. */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE)->where('quantity', '>', 0);
    }

    /**
     * A batch is one product's, so a restricted employee reads and writes only the batches of their own countries' products (GCC-14c, slice 5). Inert for every request that binds no country.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new StaffCountryProductRowScope());
    }
}
