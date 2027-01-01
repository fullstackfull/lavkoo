<?php

namespace App\Models;

use App\Services\Geography\Data\CarrierScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Whose list of places is kept: one carrier, one account of it, its environment and the country of delivery, and a service or an origin where the lists differ. */
class CarrierPlaceScope extends Model
{
    private const OWN_LIST = 'scope:';

    protected $table = 'carrier_place_scopes';

    protected $guarded = [];

    protected $attributes = ['service' => '', 'origin_country' => '', 'match_level' => 'city', 'is_on' => false, 'failures' => 0];

    protected $casts = [
        'account_id' => 'integer',
        'levels' => 'array',
        'is_on' => 'boolean',
        'failures' => 'integer',
        'next_read_at' => 'datetime',
        'looked_at' => 'datetime',
        'list_file' => 'array',
    ];

    public function scopeOn(Builder $query): Builder
    {
        return $query->where('is_on', true);
    }

    public function asked(): CarrierScope
    {
        return new CarrierScope(
            carrier: $this->carrier,
            accountId: $this->account_id,
            environment: $this->environment,
            country: $this->country,
            service: $this->service === '' ? null : $this->service,
            originCountry: $this->origin_country === '' ? null : $this->origin_country,
        );
    }

    /** Is its list the one that stood before there were scopes, which the other screens and commands of the carrier read as well? */
    public function readsTheStandingList(): bool
    {
        return $this->standing_list !== null;
    }

    /** What the rows of its list carry in `provider`. */
    public function listKey(): string
    {
        return $this->readsTheStandingList() ? $this->carrier : self::OWN_LIST . $this->id;
    }

    /** What the rows of its list carry in `country`. */
    public function listCountry(): string
    {
        return $this->standing_list ?? $this->country;
    }

    /** What the rows of its list carry in `scope_id`. */
    public function listScopeId(): int
    {
        return $this->readsTheStandingList() ? 0 : (int) $this->id;
    }

    /** @return list<string> */
    public function levelsListed(): array
    {
        return array_values((array) $this->levels);
    }
}
