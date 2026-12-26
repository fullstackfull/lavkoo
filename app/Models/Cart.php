<?php

namespace App\Models;

use App\Models\Scopes\StorefrontCartScope;
use App\Services\DiscountShares\DiscountTerms;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Class CartItem
 *
 * @property int $id Primary
 * @property int $customer_id
 * @property string $cart_group_id
 * @property int $product_id
 * @property string $product_type
 * @property string $digital_product_type
 * @property string $color
 * @property array $choices
 * @property array $variations
 * @property array $variant
 * @property int $quantity
 * @property float $price
 * @property float $tax
 * @property integer $is_checked
 * @property float $discount
 * @property string $tax_model
 * @property string $slug
 * @property string $name
 * @property string $thumbnail
 * @property int $seller_id
 * @property string $seller_is
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string $shop_info
 * @property float $shipping_cost
 * @property string $shipping_type
 * @property int $is_guest
 *
 * @package App\Models
 */
class Cart extends Model
{
    /** What the sets of the basket take off this line, already inside `discount`. Worked out on every read and never stored: a set can end. */
    public float $bundleDiscount = 0.0;

    /** @var list<array{discount: float, terms: DiscountTerms|null}> the same saving, set by set, with the terms that say who pays for it */
    public array $savingsOfItsSets = [];

    protected $casts = [
        'id' => 'integer',
        'customer_id' => 'integer',
        'product_id' => 'integer',
//        'choices' => 'array',
//        'variations' => 'array',
//        'variant' => 'array',
        'quantity' => 'integer',
        'price' => 'float',
        'tax' => 'float',
        'is_checked' => 'integer',
        'discount' => 'float',
        'seller_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'shipping_cost' => 'float',
        'is_guest' => 'integer',
    ];

    protected $fillable = [
        'customer_id',
        'cart_group_id',
        'product_id',
        'product_type',
        'digital_product_type',
        'color',
        'choices',
        'variations',
        'variant',
        'quantity',
        'price',
        'tax',
        'discount',
        'tax_model',
        'is_checked',
        'slug',
        'name',
        'thumbnail',
        'seller_id',
        'seller_is',
        'shop_info',
        'shipping_cost',
        'shipping_type',
        'is_guest',
    ];

    public function cartShipping(): HasOne
    {
        return $this->hasOne(CartShipping::class,'cart_group_id','cart_group_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->where('status', 1);
    }
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'seller_id', 'seller_id');
    }

    public function allProducts(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * The rows of ONE shopper's cart (A2-10).
     *
     * `carts.customer_id` holds a GUEST's id as readily as a customer's: a guest checkout keeps the id `guest_users`' own
     * auto-increment counter gave it, and that counter's floor is 1 exactly as the customers' is. So the integer alone names two
     * shoppers at once, and `is_guest` is the half of the question that tells them apart -- which is why the mobile API asks for both
     * at every one of its cart reads (`RestAPI\v1\CartController`) and `CartManager::update_cart_qty()` builds the pair as one array.
     *
     * This scope is that pair, so a read of somebody's cart cannot be written with one half of it by accident.
     */
    public function scopeOwnedBy(Builder $query, int|string|null $shopperId, bool $byAGuest): Builder
    {
        return $query->where('customer_id', $shopperId)->where('is_guest', $byAGuest ? 1 : 0);
    }

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new StorefrontCartScope());

        static::saved(function ($model) {
            cacheRemoveByType(type: 'carts');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'carts');
        });
    }
}
