<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryProductRowScope;
use App\Traits\HidesCustomerBalances;
use App\Traits\StorageTrait;
use App\Utils\RequestArea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Class Review
 *
 * @property int $id
 * @property int $product_id
 * @property int $customer_id
 * @property int|null $delivery_man_id
 * @property int|null $order_id
 * @property string|null $comment
 * @property array|null $attachment
 * @property int $rating
 * @property int $status
 * @property bool $is_saved
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 * */
class Review extends Model
{
    use HidesCustomerBalances;
    use StorageTrait;
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'id',
        'product_id',
        'customer_id',
        'delivery_man_id',
        'order_id',
        'comment',
        'attachment',
        'rating',
        'status',
        'is_saved',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'rating' => 'integer',
        'status' => 'integer',
        'is_saved' => 'boolean',
        'attachment' => 'array',
    ];

    public function scopeActive($query): mixed
    {
        return $query->where('status', 1);
    }

    /** What a customer wrote is theirs to read and to correct, whether it is shown in the shop or not. */
    /** The number of the next review of an order: the order's own number and a counter, and the first counter no other review stands under. */
    public static function freeIdOf(int|string $orderId): string
    {
        $counter = static::withoutGlobalScope('active')->where('order_id', $orderId)->count();
        do {
            $id = $orderId . str_pad((string) ++$counter, 2, '0', STR_PAD_LEFT);
        } while (static::withoutGlobalScope('active')->whereKey($id)->exists());

        return $id;
    }

    public function scopeWrittenBy(Builder $query, int $customerId): Builder
    {
        return $query->withoutGlobalScope('active')->where('customer_id', $customerId);
    }

    public function user():HasOne
    {
        return $this->hasOne('App\User', 'id', 'customer_id');
    }

    public function product():BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function deliveryMan(): BelongsTo
    {
        return $this->belongsTo(DeliveryMan::class, 'delivery_man_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function reply(): BelongsTo
    {
        return $this->belongsTo(ReviewReply::class, 'id', 'review_id');
    }

    public function getAttachmentFullUrlAttribute(): array|null
    {
        $images = [];
        $value = $this->attachment;
        if ($value) {
            foreach ($value as $item) {
                $item = isset($item['file_name']) ? $item : ['file_name' => $item, 'storage' => 'public'];
                $images[] = $this->storageLink('review', $item['file_name'], $item['storage'] ?? 'public');
            }
        }
        return $images;
    }
    protected $appends = ['attachment_full_url'];

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope('active', function (Builder $builder) {
            return RequestArea::isPanel() ? $builder : $builder->where('status', 1);
        });

        // A review is about one product, so it belongs to that product's market: a restricted employee reads and publishes only the reviews
        // of their own countries' products (GCC-14c, slice 5). Inert for every request that binds no country, which is every request of the
        // storefront, the apps and the vendor panel.
        static::addGlobalScope(new StaffCountryProductRowScope());

        static::saved(function ($model) {
            cacheRemoveByType(type: 'reviews');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'reviews');
        });
    }
}
