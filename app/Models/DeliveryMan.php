<?php

namespace App\Models;

use App\Models\Concerns\KeepsFieldsForItsOwner;
use App\Services\Privacy\ReaderOfTheAnswer;
use App\Traits\DemoMaskingTrait;
use App\Traits\StorageTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property int $seller_id
 * @property string $f_name
 * @property string $l_name
 * @property string $address
 * @property string $email
 * @property string $country_code
 * @property string $phone
 * @property string $identity_type
 * @property string $identity_number
 * @property array|null $identity_image
 * @property int $is_active
 * @property int $is_online
 * @property string $password
 * @property string $auth_token
 * @property string $fcm_token
 * @property string $app_language
 */
class DeliveryMan extends Model
{
    use StorageTrait, DemoMaskingTrait, KeepsFieldsForItsOwner;

    /** A customer sees who brings the order and calls them: the name, the picture and the phone stay. */
    private const FOR_ITS_OWNER = [
        'email' => null,
        'address' => null,
        'identity_number' => null,
        'identity_type' => null,
        'identity_image' => null,
        'identity_images_full_url' => [],
        'bank_name' => null,
        'branch' => null,
        'account_no' => null,
        'holder_name' => null,
        'fcm_token' => null,
    ];

    protected $hidden = ['password', 'auth_token', 'auth_token_used_at'];

    /** Set where the rider chooses a new password in their own app, which is the only sign-in they have. */
    public bool $keepsTheirSignIn = false;

    protected $fillable = [
        'seller_id',
        'f_name',
        'l_name',
        'address',
        'email',
        'country_code',
        'phone',
        'full_phone',
        'image',
        'identity_number',
        'identity_type',
        'identity_image',
        'password',
        'is_active',
        'is_online',
        'auth_token',
        'fcm_token',
        'app_language',
    ];

    protected $casts = [
        'id' => 'integer',
        'seller_id' => 'integer',
        'f_name' => 'string',
        'l_name' => 'string',
        'address' => 'string',
        'email' => 'string',
        'country_code' => 'string',
        'phone' => 'string',
        'full_phone' => 'string',
        'image' => 'string',
        'identity_number' => 'string',
        'identity_type' => 'string',
        'identity_image' => 'array',
        'is_active' => 'integer',
        'is_online' => 'integer',
        'password' => 'string',
        'auth_token' => 'string',
        'fcm_token' => 'string',
        'app_language' => 'string',
    ];

    protected function isReadByItsOwner(ReaderOfTheAnswer $reader): bool
    {
        return $reader->isTheRider(riderId: $this->attributes['id'] ?? null) || $reader->isTheShop(sellerId: $this->attributes['seller_id'] ?? null);
    }

    public static function countryCodeWithItsPlus(?string $code): ?string
    {
        return blank($code) ? $code : '+' . ltrim(trim($code), '+');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'delivery_man_id');
    }

    public function deliveredOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'delivery_man_id')->where('order_status', 'delivered');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(DeliverymanWallet::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(DeliveryManTransaction::class);
    }

    public function chats(): HasMany
    {
        return $this->hasMany(Chatting::class);
    }

    public function review(): HasMany
    {
        return $this->hasMany(Review::class, 'delivery_man_id');
    }

    public function rating(): HasMany
    {
        return $this->hasMany(Review::class)
            ->select(DB::raw('avg(rating) average, delivery_man_id'))
            ->groupBy('delivery_man_id');
    }

    public function getImageFullUrlAttribute(): string|null|array
    {
        $value = $this->image;
        if (count($this->storage) > 0) {
            $storage = $this->storage->where('key', 'image')->first();
        }
        return $this->storageLink('delivery-man', $value, $storage['value'] ?? 'public');
    }

    public function getIdentityImagesFullUrlAttribute(): array|null
    {
        $images = [];
        $value = $this->identity_image;
        // Legacy rows carry the JSON double-encoded, so the 'array' cast unwraps only the
        // outer layer and hands back a string — decode once more instead of crashing.
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if ($value && is_array($value)) {
            foreach ($value as $item) {
                $item = isset($item['image_name']) ? (array)$item : ['image_name' => $item, 'storage' => 'public'];
                $images[] = $this->storageLink('delivery-man', $item['image_name'], $item['storage'] ?? 'public');
            }
        }
        return $images;
    }

    protected $appends = ['image_full_url', 'identity_images_full_url'];

    protected static function boot(): void
    {
        parent::boot();
        // The column gives one and the same token to every rider who comes without one: a rider begins with none, until they sign in.
        static::creating(static function (self $rider): void {
            if (!array_key_exists('auth_token', $rider->getAttributes()) && Schema::hasColumn($rider->getTable(), 'auth_token')) {
                $rider->auth_token = '';
            }
        });
        // A sign-in ends when the shop stops the rider, and when somebody else than the rider in their app chooses a new password.
        static::updating(static function (self $rider): void {
            if (!array_key_exists('auth_token', $rider->getAttributes())) {
                return;
            }
            if (($rider->isDirty('is_active') && $rider->is_active !== 1) || ($rider->isDirty('password') && !$rider->keepsTheirSignIn)) {
                $rider->auth_token = '';
            }
        });
        static::saved(function ($model) {
            $file = 'image';
            $storage = config('filesystems.disks.default') ?? 'public';
            if ($model->isDirty($file)) {
                $value = $storage;
                DB::table('storages')->updateOrInsert([
                    'data_type' => get_class($model),
                    'data_id' => $model->id,
                    'key' => $file,
                ], [
                    'value' => $value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }
}
