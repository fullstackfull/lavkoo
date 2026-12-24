<?php

namespace App\Models;

use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use App\Models\Scopes\StaffCountryPromotionScope;
use App\Services\Storefront\StorefrontVisibility;
use App\Traits\CacheManagerTrait;
use App\Traits\HasStorefrontVisibility;
use App\Traits\StorageTrait;
use App\Utils\RequestArea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

/**
 * Class YourModel
 *
 * @property int $id
 * @property string $title
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property bool $status
 * @property bool $featured
 * @property string $background_color
 * @property string $text_color
 * @property string $banner
 * @property string $slug
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int $product_id
 * @property string $deal_type
 *
 * @package App\Models
 */
class FlashDeal extends Model
{
    use StorageTrait, CacheManagerTrait, HasStorefrontVisibility;
    use RecordsEveryChangeAsOneAction;

    public const STOREFRONT_ENTITY_TYPE = StorefrontVisibility::FLASH_DEAL;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'title',
        'start_date',
        'end_date',
        'status',
        'featured',
        'background_color',
        'text_color',
        'banner',
        'slug',
        'product_id',
        'deal_type',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'status' => 'boolean',
        'featured' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(FlashDealProduct::class, 'flash_deal_id');
    }

    /** The members of the deal a customer may see: what the deal lists, and so what it may say it holds. */
    public function activeProducts(): HasMany
    {
        return $this->products()->whereHas('product', function ($query) {
            return $query->active();
        });
    }

    public function translations(): MorphMany
    {
        return $this->morphMany(Translation::class, 'translationable');
    }

    public function seo(): MorphOne
    {
        return $this->morphOne('App\Models\SeoMetaInfo', 'seoable');
    }

    public function getTitleAttribute($title): string|null
    {
        if (RequestArea::isPanel()) {
            return $title;
        }

        return $this->translations[0]->value ?? $title;
    }

    public function getBannerFullUrlAttribute(): string|null|array
    {
        $value = $this->banner;
        if (count($this->storage) > 0 && $this->storageConnectionCheck() == 's3') {
            $storage = $this->storage->where('key', 'banner')->first();
        }
        return $this->storageLink('deal', $value, $storage['value'] ?? 'public');
    }

    protected $appends = ['banner_full_url'];

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new StaffCountryPromotionScope(entityType: self::STOREFRONT_ENTITY_TYPE));

        static::saved(function ($model) {
            cacheRemoveByType(type: 'flash_deals');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'flash_deals');
        });

        static::addGlobalScope('translate', function (Builder $builder) {
            $builder->with(['translations' => function ($query) {
                if (RequestArea::isApi()) {
                    return $query->where('locale', App::getLocale());
                } else {
                    return $query->where('locale', getDefaultLanguage());
                }
            }]);
        });

        static::saved(function ($model) {
            if ($model->isDirty('banner')) {
                $storage = config('filesystems.disks.default') ?? 'public';
                DB::table('storages')->updateOrInsert([
                    'data_type' => get_class($model),
                    'data_id' => $model->id,
                    'key' => 'banner',
                ], [
                    'value' => $storage,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }
}
