<?php

namespace App\Models;

use App\Traits\StorageTrait;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/** A product that was sold and then deleted, as it was. */
class ArchivedProduct extends Model
{
    use StorageTrait;

    protected $fillable = ['product_id', 'seller_id', 'storefront_country', 'name', 'code', 'row', 'words', 'by_name'];

    protected $casts = ['product_id' => 'integer', 'seller_id' => 'integer', 'row' => 'array', 'words' => 'array'];

    protected function thumbnailFullUrl(): Attribute
    {
        return Attribute::get(fn (): array => $this->storageLink('product/thumbnail', $this->row['thumbnail'] ?? null, $this->row['thumbnail_storage_type'] ?? 'public'));
    }
}
