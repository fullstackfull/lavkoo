<?php

namespace App\Models;

use App\Models\Concerns\KeepsFieldsForItsOwner;
use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use App\Models\Scopes\StaffCountryCouponScope;
use App\Services\Commerce\CampaignCoupons;
use App\Services\Coupon\CouponsOfAGroup;
use App\Services\Privacy\ReaderOfTheAnswer;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontVisibility;
use App\Traits\HasStorefrontVisibility;
use DateTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $added_by
 * @property string $coupon_type
 * @property string $coupon_bearer
 * @property float|null $shop_share_percent
 * @property integer $seller_id
 * @property integer $customer_id
 * @property string $title
 * @property string $code
 * @property datetime $start_date
 * @property datetime $expire_date
 * @property float $min_purchase
 * @property float $max_discount
 * @property float $discount
 * @property string $discount_type
 * @property integer $limit
 * @property string|null $storefront_country the storefront whose currency the amounts are typed in; null is the default storefront's (GCC-05)
 */
class Coupon extends Model
{
    use HasStorefrontVisibility;
    use KeepsFieldsForItsOwner;
    use RecordsEveryChangeAsOneAction;

    public const STOREFRONT_ENTITY_TYPE = StorefrontVisibility::COUPON;

    /** How much its owner is ready to spend on it, and what part of it a shop pays. */
    private const FOR_ITS_OWNER = ['budget' => null, 'total_uses_limit' => null, 'shop_share_percent' => null];

    /**
     * What `min_purchase`, `discount` and `max_discount` may be set to. Each is a figure an operator types on a coupon form: a number,
     * and never below zero. Zero is legitimate on all three -- a coupon with no minimum purchase, a `free_delivery` coupon whose
     * discount is 0, and an amount coupon whose cap the vendor panel stores as 0.
     *
     * `nullable` is part of the rule and not a loosening of it. The forms post an empty field for a figure the coupon type does not use,
     * and `ConvertEmptyStringsToNull` makes that null; without `nullable` the figure rules would run on the null and refuse a
     * `free_delivery` coupon nobody had typed a discount on. Whether a field has to BE there is each writer's own rule and is stated
     * where it is asked: `required` for the minimum purchase, `required_if:coupon_type,...` for the discount.
     *
     * Six screens set these columns and none of them asked. A word reached `currencyConverter(float|null $amount = 0, ...)` on the four
     * panel screens -- a TypeError, which is an `Error` and not an `Exception`, so the admin screen's own `catch (Exception)` never saw
     * it and the operator met a 500. The seller app's two screens convert with `Convert::usd()`, which is `floatval()`, so the same word
     * was stored silently as 0. A figure below zero was stored as typed on all six, and the coupon it makes is listed as live and
     * refused at every cart: {@see \App\Utils\OrderManager::getTotalCouponAmount()} answers `coupon_not_valid` for a discount of zero
     * or less.
     */
    public const MONEY_FIGURE_RULES = ['nullable', 'numeric', 'min:0'];

    /**
     * What `limit` may be set to: how many times ONE customer may use the coupon, so a whole number and never below zero. Zero and null
     * both already mean something here, and neither is touched.
     *
     * The eligibility read is `$coupon['limit'] > $usesSoFar` ({@see \App\Utils\OrderManager::getTotalCouponAmount()}), so a negative
     * limit is never greater than a count that starts at zero and the coupon is refused to every customer with
     * `sorry_this_coupon_is_not_valid_for_this_user` -- a coupon the panel lists as live and nobody can spend.
     */
    public const USES_PER_CUSTOMER_RULES = ['nullable', 'integer', 'min:0'];

    protected $fillable = [
        'added_by',
        'coupon_type',
        'coupon_bearer',
        'shop_share_percent',
        'customer_id',
        'seller_id',
        'title',
        'code',
        'start_date',
        'expire_date',
        'min_purchase',
        'max_discount',
        'discount',
        'discount_type',
        'limit',
        'storefront_country',
        'audience',
    ];

    /** A new coupon is on: no form of one asks, and a draft is switched off by whoever makes it. */
    protected $attributes = ['status' => 1];

    /** The country and the group are the shop's own business: a coupon is serialised for the apps and the seller API exactly as it was. */
    protected $hidden = ['storefront_country', 'audience'];

    protected $casts = [
        'id' => 'integer',
        'added_by' => 'string',
        'coupon_type' => 'string',
        'coupon_bearer' => 'string',
        'shop_share_percent' => 'float',
        'seller_id' => 'integer',
        'customer_id' => 'integer',
        'title' => 'string',
        'code' => 'string',
        'start_date' => 'datetime',
        'expire_date' => 'datetime',
        'min_purchase' => 'float',
        'max_discount' => 'float',
        'discount' => 'float',
        'discount_type' => 'string',
        'limit' => 'int',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected function isReadByItsOwner(ReaderOfTheAnswer $reader): bool
    {
        return ($this->attributes['added_by'] ?? null) === 'seller' && $reader->isTheShop(sellerId: $this->attributes['seller_id'] ?? null);
    }

    /** A coupon that names no shop is for the platform's own goods, one of shop 0 for everybody's, and any other for the goods of its shop. */
    public function isForTheGoodsOf(?string $sellerIs, int|string|null $sellerId): bool
    {
        return match ($this->seller_id) {
            null => $sellerIs === 'admin',
            0 => true,
            default => $sellerIs === 'seller' && $this->seller_id == $sellerId,
        };
    }

    public function scopeActive($query)
    {
        $shippingMethod = getWebConfig(name: 'shipping_method');
        $businessMode = getWebConfig(name: 'business_mode');
        return $query->when($businessMode == 'single', function ($query) {
            $query->where(['added_by' => 'admin']);
        })->where(['status' => 1]);
    }

    /**
     * The coupons the storefront may offer (GCC-05 slice 5): its own, and the default storefront also those with no country; and of those a
     * campaign names, the ones whose campaign is live there (i:357). Both off by default.
     */
    public function scopeForStorefront(Builder $query, ?string $country = null): Builder
    {
        return CampaignCoupons::narrow(coupons: CouponCountry::narrow(query: $query, country: $country), store: $country);
    }

    /** Those for everybody and those of a group this customer stands in; for nobody in particular, null, those for everybody alone. */
    public function scopeOfferedTo(Builder $query, ?int $customerId): Builder
    {
        return CouponsOfAGroup::narrow(coupons: $query, customerId: $customerId);
    }

    public function order(): HasMany
    {
        return $this->hasMany(Order::class, 'coupon_code', 'code');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new StaffCountryCouponScope());

        static::saved(function ($model) {
            cacheRemoveByType(type: 'shops');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'shops');
        });
    }
}
