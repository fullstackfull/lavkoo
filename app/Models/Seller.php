<?php

namespace App\Models;

use App\Models\Concerns\KeepsFieldsForItsOwner;
use App\Services\Identity\SignInOfAnApp;
use App\Services\Privacy\ReaderOfTheAnswer;
use App\Services\Storefront\StorefrontCatalog;
use App\Traits\DemoMaskingTrait;
use App\Traits\StorageTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\SoftDeletes;  // أضف هذا في الأعلى

/**
 * @property int $id
 * @property string $f_name
 * @property string $l_name
 * @property string $country_code
 * @property string $phone
 * @property string $image
 * @property string $email
 * @property string $password
 * @property string $status
 * @property string $bank_name
 * @property string $branch
 * @property string $account_no
 * @property string $holder_name
 * @property string $auth_token
 * @property float $sales_commission_percentage
 * @property float $gst
 * @property string $cm_firebase_token
 * @property string|null $cm_firebase_token_web
 * @property string $pos_status
 * @property float $minimum_order_amount
 * @property float $stock_limit
 * @property string $free_delivery_status
 * @property float $free_delivery_over_amount
 * @property string $app_language
 */
class Seller extends Authenticatable
{
    use Notifiable, StorageTrait, DemoMaskingTrait, SoftDeletes, KeepsFieldsForItsOwner;

    /** The status of a person who only looks after a public page: no shop, no wallet, no seller panel, a guard of their own (`member`). */
    public const MEMBER = 'member';

    /** The person behind the shop. A customer reaches the shop through `shops.contact`, which the shop gives for that; a rider rings the person. */
    private const FOR_ITS_OWNER = [...self::PHONE, 'email' => null, 'gst' => null, 'stock_limit' => null];

    private const PHONE = ['phone' => null, 'country_code' => null];

    protected $fillable = [
        'f_name',
        'l_name',
        'country_code',
        'phone',
        'email',
        'free_delivery_over_amount',
        'image',
        'password',
        'status',
        'bank_name',
        'branch',
        'account_no',
        'holder_name',
        'auth_token',
        'sales_commission_percentage',
        'gst',
        'cm_firebase_token',
        'cm_firebase_token_web',
        'pos_status',
        'minimum_order_amount',
        'stock_limit',
        'free_delivery_status',
        'app_language',
    ];

    protected $casts = [
        'id' => 'integer',
        'f_name' => 'string',
        'l_name' => 'string',
        'country_code' => 'string',
        'orders_count' => 'integer',
        'product_count' => 'integer',
        'pos_status'             => 'integer',
        'cm_firebase_token'      => 'string',
        'cm_firebase_token_web'  => 'string',
    ];

    /** What only the seller's own profile shows: where the payouts go, and the commission the shop pays. */
    public const OWNER_ONLY_ATTRIBUTES = ['bank_name', 'branch', 'account_no', 'holder_name', 'sales_commission_percentage'];

    /**
     * A seller is serialized into public responses (a product's `seller`, an order's `seller`), so the model carries no credential and none of
     * the owner's finances unless the owner's own endpoint asks for them (`makeVisible(self::OWNER_ONLY_ATTRIBUTES)`).
     *
     * `auth_token` is a live bearer credential. `remember_token` is one too: the session guard authenticates a cookie made of a seller id and
     * that token, so a public product response that carried it opened the vendor panel as that seller. The push tokens are device
     * identifiers no client reads back. The delivery-man model has always hidden its own.
     */
    protected $hidden = [
        'password',
        'auth_token',
        'auth_token_used_at',
        'remember_token',
        'cm_firebase_token',
        'cm_firebase_token_web',
        ...self::OWNER_ONLY_ATTRIBUTES,
    ];

    protected function isReadByItsOwner(ReaderOfTheAnswer $reader): bool
    {
        return $reader->isTheShop(sellerId: $this->attributes['id'] ?? null);
    }

    protected function asOthersReadIt(array $attributes): array
    {
        $fields = app(ReaderOfTheAnswer::class)->isARider() ? array_diff_key(self::FOR_ITS_OWNER, self::PHONE) : self::FOR_ITS_OWNER;

        return array_replace($attributes, array_intersect_key($fields, $attributes));
    }

    /** Everybody but the people who only look after a public page: they have no shop and are no seller. */
    public function scopeWhoSell(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), '!=', self::MEMBER);
    }

    public function scopeApproved($query)
    {
        return $query->where(['status' => 'approved']);
    }

    public function scopeSellsInCurrentStorefront($query): void
    {
        StorefrontCatalog::restrictSellers(query: $query, column: $query->qualifyColumn('id'));
    }

    public function shop(): HasOne
    {
        return $this->hasOne(Shop::class, 'seller_id');
    }

    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class, 'seller_id');
    }

    /**
     * The orders this seller took.
     *
     * `seller_is` as well as the id, because the number in `orders.seller_id` is a placeholder and not a key when the flag beside it says
     * `admin`: an in-house order is written with `seller_id` of 1, which is the ADMIN's id, so asking by the id alone handed the platform's
     * own sales to whichever vendor registered first. `product()` and `coupon()` below ask the same question the same way.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'seller_id')->where(['seller_is' => 'seller']);
    }

    public function product(): HasMany
    {
        return $this->hasMany(Product::class, 'user_id')->where(['added_by' => 'seller']);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(SellerWallet::class);
    }

    public function coupon(): HasMany
    {
        return $this->hasMany(Coupon::class, 'seller_id')
            ->forStorefront()
            ->offeredTo(customerId: null)
            ->whereIn('coupon_bearer', ['seller', 'shared'])
            ->where('status', 1)
            ->whereDate('start_date', '<=', date('Y-m-d'))
            ->whereDate('expire_date', '>=', date('Y-m-d'));
    }

    public function getImageFullUrlAttribute(): array
    {
        if ($this->id == 0) {
            return getWebConfig(name: 'company_fav_icon') ?? $this->storageLink('company', null, 'public');
        }
        $value = $this->image;
        if (count($this->storage) > 0) {
            $storage = $this->storage->where('key', 'image')->first();
        }
        return $this->storageLink('seller', $value, $storage['value'] ?? 'public');
    }

    protected $appends = ['image_full_url'];

    protected static function boot(): void
    {
        parent::boot();
        // A session token is only good for the status it was issued under, so any change of status ends it, whoever changes it.
        static::updating(function ($model) {
            if ($model->isDirty('status') && $model->getRawOriginal('status') === self::MEMBER) {
                throw new \LogicException('An account without a shop does not become a seller by a change of its status.');
            }
            if ($model->isDirty('status')) {
                $model->auth_token = SignInOfAnApp::digestOf(Str::random(80));
                // The web panel's remember-me cookie is a session too: without this, a cookie issued (or stolen) before a suspension works
                // again after the seller is approved, whether or not the seller made a request while suspended.
                $model->remember_token = Str::random(60);
            }
        });
        static::saved(function ($model) {
            if ($model->isDirty('image')) {
                $storage = config('filesystems.disks.default') ?? 'public';
                DB::table('storages')->updateOrInsert([
                    'data_type' => get_class($model),
                    'data_id' => $model->id,
                    'key' => 'image',
                ], [
                    'value' => $storage,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            cacheRemoveByType(type: 'sellers');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'sellers');
        });
    }

}