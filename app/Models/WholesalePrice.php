<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryProductRowScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a group pays for one unit of a product, from so many units on.
 *
 * @property int $id
 * @property int $group_id
 * @property int $product_id
 * @property int|null $seller_id whose product it is, and nobody for one of the platform
 * @property string $variant empty for every kind of the product
 * @property int $from_quantity
 * @property float $price as prices are stored
 */
#[ScopedBy(StaffCountryProductRowScope::class)]
class WholesalePrice extends Model
{
    protected $fillable = ['group_id', 'product_id', 'seller_id', 'variant', 'from_quantity', 'price'];

    protected $casts = ['group_id' => 'integer', 'product_id' => 'integer', 'seller_id' => 'integer', 'from_quantity' => 'integer', 'price' => 'float'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(WholesaleGroup::class, 'group_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
