<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryProductRowScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Units that went into a batch or out of it, and why. Rows are only added. */
class BatchMovement extends Model
{
    public const SALE = 'sale';
    public const RETURN = 'return';
    public const RECEIPT = 'receipt';
    public const WRITE_OFF = 'write_off';
    public const RECALL = 'recall';
    public const COUNT = 'count';
    public const TRANSFER = 'transfer';
    public const NAMING = 'naming';
    public const OPENING = 'opening';

    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'batch_id', 'warehouse_id', 'variant', 'units', 'cause', 'order_id'];

    protected $casts = [
        'product_id' => 'integer', 'batch_id' => 'integer', 'warehouse_id' => 'integer', 'units' => 'integer', 'order_id' => 'integer', 'created_at' => 'datetime',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new StaffCountryProductRowScope());
    }
}
