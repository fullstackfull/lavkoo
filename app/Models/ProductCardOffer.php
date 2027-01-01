<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryProductRowScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_card_id
 * @property int $product_id
 * @property int $seller_id 0 for the shop itself
 * @property array<string, string>|null $variants which variant of the card is which of this product
 * @property int $place
 * @property float $price
 * @property float $delivery
 * @property float $rating
 */
#[ScopedBy(StaffCountryProductRowScope::class)]
class ProductCardOffer extends Model
{
    public const THE_SHOP_ITSELF = 0;

    protected $fillable = ['product_card_id', 'product_id', 'seller_id', 'variants', 'place', 'price', 'delivery', 'rating', 'joined_by'];

    protected $casts = [
        'product_card_id' => 'integer', 'product_id' => 'integer', 'seller_id' => 'integer', 'variants' => 'array', 'place' => 'integer',
        'price' => 'float', 'delivery' => 'float', 'rating' => 'float', 'joined_by' => 'integer',
    ];

    public function card(): BelongsTo
    {
        return $this->belongsTo(ProductCard::class, 'product_card_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
