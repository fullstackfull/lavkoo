<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryMarketRowScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One article that several sellers sell. Each of them sells a product of their own; the card only says that they are the same.
 *
 * @property int $id
 * @property string $storefront_country
 * @property string $name
 * @property int|null $brand_id
 * @property int|null $category_id
 * @property string|null $barcode
 * @property int|null $pictured_by
 * @property list<string>|null $variants
 */
#[ScopedBy(StaffCountryMarketRowScope::class)]
class ProductCard extends Model
{
    protected $fillable = ['storefront_country', 'name', 'brand_id', 'category_id', 'barcode', 'pictured_by', 'variants', 'closed_at'];

    protected $casts = ['brand_id' => 'integer', 'category_id' => 'integer', 'pictured_by' => 'integer', 'variants' => 'array', 'closed_at' => 'datetime'];

    public function offers(): HasMany
    {
        return $this->hasMany(ProductCardOffer::class)->orderBy('place')->orderBy('product_id');
    }

    public function face(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'pictured_by');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopeOpen(Builder $cards): void
    {
        $cards->whereNull('closed_at');
    }
}
