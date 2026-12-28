<?php

namespace App\Models;

use App\Models\Builders\CustomerBuilder;
use App\Models\Concerns\KeepsFieldsForItsOwner;
use App\Services\Identity\CustomerIdentityClaims;
use App\Services\Identity\CustomerPhone;
use App\Services\Privacy\ReaderOfTheAnswer;
use App\Traits\DemoMaskingTrait;
use App\Traits\StorageTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\HasApiTokens;

/**
 * Class User
 *
 * @property int $id
 * @property string $name
 * @property string $f_name
 * @property string $l_name
 * @property string $phone
 * @property string $image
 * @property string $email
 * @property $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property $created_at
 * @property $updated_at
 * @property string $street_address
 * @property string $country
 * @property string $city
 * @property string $zip
 * @property string $house_no
 * @property string $apartment_no
 * @property string|null $cm_firebase_token
 * @property string|null $cm_firebase_token_web
 * @property bool $is_active
 * @property string|null $payment_card_last_four
 * @property string|null $payment_card_brand
 * @property string|null $payment_card_fawry_token
 * @property string|null $login_medium
 * @property string|null $social_id
 * @property bool $is_phone_verified
 * @property string|null $temporary_token
 * @property bool $is_email_verified
 * @property float $wallet_balance
 * @property float $loyalty_point
 * @property int $login_hit_count
 * @property bool $is_temp_blocked
 * @property $temp_block_time
 * @property string|null $referral_code
 * @property int $referred_by
 * @property string|null $canonical_phone
 * @property int|null $added_by_seller_id
 *
 * @package App\Models
 */
class User extends Authenticatable
{
    /** What a customer's wallet, loyalty and referral say about them: never part of a customer embedded in somebody else's payload (HidesCustomerBalances). */
    public const BALANCE_ATTRIBUTES = ['wallet_balance', 'loyalty_point', 'referral_code'];

    /** The account the till writes a sale on when nobody gave a name. */
    public const EMAIL_OF_THE_TILLS_OWN_ACCOUNT = 'walking@customer.com';

    use Notifiable, HasApiTokens,StorageTrait, DemoMaskingTrait;
    use KeepsFieldsForItsOwner;

    /** What proves that an address of theirs is read by them. It is sent to the address, so nobody reads it here. */
    private const FOR_ITS_OWNER = ['email_verification_token' => null];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'id',
        'name',
        'f_name',
        'l_name',
        'phone',
        'image',
        'email',
        'email_verified_at',
        'password',
        'remember_token',
        'created_at',
        'updated_at',
        'street_address',
        'country',
        'city',
        'zip',
        'house_no',
        'apartment_no',
        'cm_firebase_token',
        'cm_firebase_token_web',
        'is_active',
        'payment_card_last_four',
        'payment_card_brand',
        'payment_card_fawry_token',
        'login_medium',
        'social_id',
        'is_phone_verified',
        'temporary_token',
        'is_email_verified',
        'wallet_balance',
        'loyalty_point',
        'login_hit_count',
        'is_temp_blocked',
        'temp_block_time',
        'referral_code',
        'referred_by',
        'added_by_seller_id',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
        // Never serialize these into API payloads that embed a customer (delivery-man and
        // seller apps receive whole orders with their customer): auth/session secrets, push
        // tokens and gateway card data are server-side only. Flows that hand the app its
        // temporary_token do so as an explicit response key, which $hidden does not affect.
        'temporary_token', 'cm_firebase_token', 'cm_firebase_token_web',
        'social_id', 'email_verification_token',
        'payment_card_last_four', 'payment_card_brand', 'payment_card_fawry_token',
        // The platform's own bookkeeping about an account: which number it is known by, and which shop added it.
        'canonical_phone', 'added_by_seller_id',
    ];

    protected function isReadByItsOwner(ReaderOfTheAnswer $reader): bool
    {
        return false;
    }

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'id' => 'integer',
        'name' => 'string',
        'f_name' => 'string',
        'l_name' => 'string',
        'phone' => 'string',
        'image' => 'string',
        'email' => 'string',
        'email_verified_at' => 'datetime',
        'password' => 'string',
        'remember_token' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'street_address' => 'string',
        'country' => 'string',
        'city' => 'string',
        'zip' => 'string',
        'house_no' => 'string',
        'apartment_no' => 'string',
        'cm_firebase_token' => 'string',
        'cm_firebase_token_web' => 'string',
        'is_active' => 'boolean',
        'payment_card_last_four' => 'string',
        'payment_card_brand' => 'string',
        'payment_card_fawry_token' => 'string',
        'login_medium' => 'string',
        'social_id' => 'string',
        'is_phone_verified' => 'boolean',
        'temporary_token' => 'string',
        'is_email_verified' => 'boolean',
        'wallet_balance' => 'float',
        'loyalty_point' => 'float',
        'login_hit_count' => 'integer',
        'is_temp_blocked' => 'boolean',
        'temp_block_time' => 'datetime',
        'referral_code' => 'string',
        'referred_by' => 'integer',
        'canonical_phone' => 'string',
        'added_by_seller_id' => 'integer',
    ];

    // Old Relation: wish_list
    public function wishList(): hasMany
    {
        return $this->hasMany(Wishlist::class, 'customer_id');
    }

    /**
     * THIS customer's orders, which is not every row carrying their id (A2-10).
     *
     * `orders.customer_id` holds a GUEST's id as readily as a customer's: a guest checkout keeps the id `guest_users`' own
     * auto-increment counter gave it, and that counter's floor is 1 exactly as the customers' is. So the integer alone names two buyers
     * at once and `is_guest` is the half that tells them apart -- the rule `Order::scopeOwnedByCustomer()` states for a query, stated
     * here for the relation, so a reader who reaches for `$customer->orders` is not handed a stranger's purchases.
     */
    public function orders(): hasMany
    {
        return $this->hasMany(Order::class, 'customer_id')->where('is_guest', 0);
    }

    /**
     * The customers without the account the till writes a sale on when nobody gave a name, which is no person. Most accounts opened with a telephone number
     * have no e-mail address, and a comparison with none is neither true nor false, so they are named here beside it.
     */
    public function scopeWithoutTheTillsOwnAccount(Builder $query): void
    {
        $query->where(fn (Builder $customers) => $customers->whereNull($this->qualifyColumn('email'))->orWhere($this->qualifyColumn('email'), '!=', self::EMAIL_OF_THE_TILLS_OWN_ACCOUNT));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function shipping(): BelongsTo
    {
        return $this->belongsTo(ShippingAddress::class, 'shipping_address');
    }
    /**
     * THIS customer's address book. `shipping_addresses.customer_id` carries a guest's id too, with `is_guest` = 1 beside it (the column
     * is `2023_08_12_215933_add_is_guest_column_to_shipping_addresses_table`), so the pair is the question here as it is for orders.
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(ShippingAddress::class, 'customer_id')->where('is_guest', 0);
    }
    public function refundOrders(): HasMany
    {
        return $this->hasMany(RefundRequest::class, 'customer_id')->where('status','refunded');
    }

    // Old Relation: compare_list
    public function compareList(): hasMany
    {
        return $this->hasMany(ProductCompare::class, 'user_id');
    }
    public function compare_list()
    {
        return $this->hasMany(ProductCompare::class, 'user_id');
    }
    public function wish_list()
    {
        return $this->hasMany(Wishlist::class, 'customer_id');
    }

    public function getImageFullUrlAttribute(): array
    {
        $value   = $this->image;
        $storage = null;
        if ($this->relationLoaded('storage')) {
            $storage = $this->storage->where('key', 'image')->first();
        } else {
            $storage = $this->storage()->where('key', 'image')->first();
        }
        return $this->storageLink('profile', $value, $storage['value'] ?? 'public');
    }
    protected $appends = ['image_full_url'];

    /**
     * A customer is also written by mass updates, which raise no event: {@see CustomerBuilder} keeps the canonical number right there.
     *
     * @param \Illuminate\Database\Query\Builder $query
     *
     * @return CustomerBuilder<static>
     */
    public function newEloquentBuilder($query): CustomerBuilder
    {
        return new CustomerBuilder($query);
    }

    /** Every write of a customer passes here or through the builder, so an address or a number can be stored on one account and no second one. */
    public function save(array $options = []): bool
    {
        return app(CustomerIdentityClaims::class)->whileSaving(customer: $this, save: fn (): bool => parent::save($options));
    }

    protected static function boot(): void
    {
        parent::boot();
        static::saving(static fn (self $customer) => CustomerPhone::writeBeside($customer));
        static::saved(function ($model) {
            if($model->isDirty('image')){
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
        });
    }

}
