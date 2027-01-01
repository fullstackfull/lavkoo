<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryProductRowScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody or an equal barcode says that two products are one article. A person decides.
 *
 * @property int $id
 * @property int $product_id
 * @property int $with_product_id
 * @property int|null $seller_id nobody where an equal barcode asked
 * @property string $status
 * @property string|null $reason
 */
#[ScopedBy(StaffCountryProductRowScope::class)]
class ProductCardRequest extends Model
{
    public const WAITING = 'waiting';
    public const JOINED = 'joined';
    public const REFUSED = 'refused';
    public const WITHDRAWN = 'withdrawn';
    public const SEPARATED = 'separated';
    public const STATUSES = [self::WAITING, self::JOINED, self::REFUSED, self::WITHDRAWN, self::SEPARATED];

    protected $fillable = ['product_id', 'with_product_id', 'seller_id', 'status', 'reason', 'waits_as', 'decided_by', 'decided_at'];

    protected $casts = ['product_id' => 'integer', 'with_product_id' => 'integer', 'seller_id' => 'integer', 'decided_by' => 'integer', 'decided_at' => 'datetime'];

    public static function pair(int $productId, int $withProductId): string
    {
        return min($productId, $withProductId) . '-' . max($productId, $withProductId);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function withProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'with_product_id');
    }
}
