<?php

namespace App\Models;

use App\Enums\Fulfillment\MappingStatus;
use App\Services\Fulfillment\ProviderCityCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "For this provider, our city is that provider city." Provider identifiers live only here and are never sent to another
 * provider. A mapping routes an order only once it is approved, and at most one mapping per provider and city can be.
 */
class ProviderCityMapping extends Model
{
    public const APPROVED_SLOT = 1;

    private const LIST = 'list';

    protected $table = 'provider_city_mappings';

    protected $guarded = [];

    protected $casts = [
        'address_city_id' => 'integer',
        'status' => MappingStatus::class,
        'approved_slot' => 'integer',
        'evidence' => 'array',
        'approved_by' => 'integer',
        'approved_at' => 'datetime',
        'scope_id' => 'integer',
        'rule_version' => 'integer',
        'held_at' => 'datetime',
    ];

    public function city(): BelongsTo
    {
        return $this->belongsTo(AddressCity::class, 'address_city_id');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', MappingStatus::Approved->value);
    }

    public function isApproved(): bool
    {
        return $this->status === MappingStatus::Approved;
    }

    /**
     * Which of the provider's lists the city it names was chosen from: a country's own, or '' for the platform-wide one, which is where every
     * mapping that says nothing was made. A provider numbers the cities of each list from the beginning, so the id means nothing without it.
     */
    public function listOfItsCity(): string
    {
        return (string) data_get($this->evidence, 'provider_city.' . self::LIST, '');
    }

    /** Does it name THIS city of the provider's: the same number, in the same list? */
    public function names(ProviderCity $city): bool
    {
        return (string) $this->external_city_id === (string) $city->external_id && $this->listOfItsCity() === self::listOf($city);
    }

    /** @return array<string, string> what the evidence of a mapping to this city adds, for `listOfItsCity()` to read */
    public static function noteOfTheList(ProviderCity $city): array
    {
        $list = self::listOf($city);

        return $list === ProviderCityCountry::PLATFORM_WIDE ? [] : [self::LIST => $list];
    }

    private static function listOf(ProviderCity $city): string
    {
        return (string) ($city->getAttribute(ProviderCityCountry::COLUMN) ?? ProviderCityCountry::PLATFORM_WIDE);
    }
}
