<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryMarketRowScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Customers who buy at prices of their own, in one country.
 *
 * @property int $id
 * @property string $name
 * @property string|null $storefront_country the default storefront's while none is named
 * @property bool $is_active
 * @property float $percent off the price of every product of the platform that has no price of its own for the group
 * @property float $minimum_order as prices are stored
 * @property string|null $note
 */
#[ScopedBy(StaffCountryMarketRowScope::class)]
class WholesaleGroup extends Model
{
    protected $fillable = ['name', 'storefront_country', 'is_active', 'percent', 'minimum_order', 'note'];

    protected $casts = ['is_active' => 'boolean', 'percent' => 'float', 'minimum_order' => 'float'];

    public function members(): HasMany
    {
        return $this->hasMany(WholesaleMember::class, 'group_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(WholesalePrice::class, 'group_id');
    }
}
