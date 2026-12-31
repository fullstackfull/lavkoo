<?php

namespace App\Models\Profile;

use App\Models\Seller;
use App\Models\Shop;
use App\Traits\StorageTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Whom a customer sees. The account, the shop, the goods and the money stay where they are; an empty name or picture is read from the shop.
 *
 * @property int $id
 * @property int $type_id
 * @property int|null $seller_id
 * @property int|null $shop_id
 * @property string $slug
 * @property string|null $name
 * @property string|null $headline
 * @property string|null $about
 * @property string|null $gender
 * @property array<string, string>|null $networks network => address
 * @property string|null $search_title
 * @property string|null $search_text
 * @property string|null $search_picture
 * @property string $status
 * @property bool $is_verified
 * @property bool $is_featured
 * @property Carbon|null $visible_from
 * @property Carbon|null $visible_until
 * @property-read ProfileType $type
 * @property-read Shop|null $shop
 */
class PublicProfile extends Model
{
    use SaysInLanguages, StorageTrait;

    public const DRAFT = 'draft';
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const HIDDEN = 'hidden';
    public const SUSPENDED = 'suspended';
    public const REJECTED = 'rejected';

    public const STATUSES = [self::DRAFT, self::PENDING, self::ACTIVE, self::HIDDEN, self::SUSPENDED, self::REJECTED];

    protected $fillable = [
        'uuid', 'type_id', 'seller_id', 'shop_id', 'brand_id', 'slug', 'name', 'headline', 'about', 'gender', 'avatar', 'avatar_storage_type', 'cover', 'cover_storage_type', 'video_url', 'networks', 'search_title', 'search_text', 'search_picture', 'search_picture_storage_type',
        'status', 'on_web', 'on_app', 'is_verified', 'is_featured', 'sort', 'visible_from', 'visible_until', 'published_at', 'created_by',
    ];

    protected $casts = [
        'type_id' => 'integer', 'seller_id' => 'integer', 'shop_id' => 'integer', 'brand_id' => 'integer', 'networks' => 'array', 'on_web' => 'boolean', 'on_app' => 'boolean',
        'is_verified' => 'boolean', 'is_featured' => 'boolean', 'sort' => 'integer', 'visible_from' => 'datetime', 'visible_until' => 'datetime', 'published_at' => 'datetime',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(ProfileType::class, 'type_id');
    }

    public function otherTypes(): BelongsToMany
    {
        return $this->belongsToMany(ProfileType::class, 'profile_type_links', 'profile_id', 'type_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(ProfileCollection::class, 'profile_id')->orderBy('sort')->orderBy('id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(ProfileAddress::class, 'profile_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(ProfileLink::class, 'profile_id')->latest('id');
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(ProfileCoupon::class, 'profile_id')->latest('id');
    }

    /** @return array{key: ?string, path: ?string, status: int}|string|null */
    public function getAvatarFullUrlAttribute(): array|string|null
    {
        return $this->storageLink('profile', $this->avatar, $this->avatar_storage_type ?? 'public');
    }

    /** @return array{key: ?string, path: ?string, status: int}|string|null */
    public function getCoverFullUrlAttribute(): array|string|null
    {
        return $this->storageLink('profile', $this->cover, $this->cover_storage_type ?? 'public');
    }

    /** @return array{key: ?string, path: ?string, status: int}|string|null */
    public function getSearchPictureFullUrlAttribute(): array|string|null
    {
        return $this->storageLink('profile', $this->search_picture, $this->search_picture_storage_type ?? 'public');
    }

    /** What a visitor may see now. A profile with an account behind it goes when the account is stopped. */
    public function scopeShown(Builder $query, string $surface = 'web'): Builder
    {
        return $query->where('status', self::ACTIVE)
            ->where($surface === 'app' ? 'on_app' : 'on_web', true)
            ->where(static fn (Builder $time) => $time->whereNull('visible_from')->orWhere('visible_from', '<=', now()))
            ->where(static fn (Builder $time) => $time->whereNull('visible_until')->orWhere('visible_until', '>', now()))
            ->whereHas('type', static fn (Builder $type) => $type->where('is_active', true))
            ->where(static fn (Builder $account) => $account->whereNull('seller_id')->orWhereHas('seller', static fn (Builder $seller) => $seller->whereIn('status', ['approved', Seller::MEMBER])));
    }

    /** Of this type, as the main one or as one more. */
    public function scopeOfTypes(Builder $query, array $typeIds): Builder
    {
        return $query->where(static fn (Builder $types) => $types->whereIn('type_id', $typeIds)
            ->orWhereHas('otherTypes', static fn (Builder $other) => $other->whereIn('profile_types.id', $typeIds)));
    }

    /** What it is called: its own name, or the name of its shop. */
    public function displayName(): string
    {
        return $this->said('name') ?: (string) $this->shop?->name;
    }
}
