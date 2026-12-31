<?php

namespace App\Models\Profile;

use App\Models\Product;
use App\Services\Profiles\BesideAProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A list of goods somebody recommends. The goods themselves belong to whoever sells them. */
class ProfileCollection extends Model
{
    use SaysInLanguages;

    public const KINDS = ['picks', 'routine', 'set'];

    protected $fillable = ['profile_id', 'kind', 'title', 'intro', 'is_shown', 'sort'];

    protected $casts = ['profile_id' => 'integer', 'is_shown' => 'boolean', 'sort' => 'integer'];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class, 'profile_id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'profile_collection_products', 'collection_id', 'product_id')
            ->withPivot(['says', 'step', 'sort', ...BesideAProduct::COLUMNS])->withTimestamps()->orderByPivot('sort')->orderByPivot('id');
    }

    public function heading(): string
    {
        return $this->said('title') ?: match ($this->kind) {
            'routine' => translate('profile_list_routine'),
            'set' => translate('profile_list_set'),
            default => translate('profile_list_picks'),
        };
    }
}
