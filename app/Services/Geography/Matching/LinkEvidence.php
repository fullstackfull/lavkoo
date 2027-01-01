<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\Geography\Data\Place;

/** How a link is written down, in one shape for every list: what both sides were called and where they lay when it was made, by which rule and by whom. */
final readonly class LinkEvidence
{
    public function __construct(private PlacesToLink $places, private CarrierPlacesSwitch $switch)
    {
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public function of(Place $place, ?ProviderCity $row, string $why, array $extra = []): array
    {
        $parent = $place->parentId === null ? null : $this->places->of(country: $place->country, ids: [$place->parentId])->first();

        return $extra + [
            'why' => $why,
            'city' => [
                'id' => $place->id, 'name_ar' => $place->names['ar'] ?? null, 'name_en' => $place->names['en'] ?? null,
                'region_id' => $place->parentId === null ? null : (PlacesToLink::regionOfNumber($place->parentId) ?? $place->parentId),
                'region_name_ar' => $parent?->names['ar'] ?? null, 'region_name_en' => $parent?->names['en'] ?? null,
            ],
        ] + ($row === null ? [] : ['provider_city' => self::ofTheirs($row)]);
    }

    /** @return array<string, mixed> */
    public static function ofTheirs(ProviderCity $row): array
    {
        return [
            'external_id' => (string) $row->external_id, 'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'region_id' => $row->region_external_id, 'region_name_ar' => $row->region_name_ar, 'region_name_en' => $row->region_name_en,
            'is_selected' => $row->is_selected, 'prefix' => $row->prefix,
        ] + ($row->external_ref !== null && $row->external_ref !== $row->external_id ? ['sent_as' => $row->external_ref] : [])
            + ($row->parent_ref !== null && $row->parent_ref !== $row->region_external_id ? ['parent' => $row->parent_ref] : [])
            + ProviderCityMapping::noteOfTheList($row);
    }

    /** @return array<string, mixed> */
    public function whatALinkIsOf(CarrierPlacesList $list, Place $place, string $country, string $externalId): array
    {
        return ['provider' => $list->key, 'address_city_id' => $place->id, 'external_city_id' => $externalId, 'country_code' => $country]
            + ($this->switch->listsAreWidened() ? ['scope_id' => $list->scopeId, 'level' => $place->level] : []);
    }

    /**
     * As the query builder writes them: no model is involved, so nothing encodes them.
     *
     * @param array<string, mixed> $evidence
     * @return array<string, mixed>
     */
    public function columnsOfALink(?ProviderCity $row, MappingStatus $status, string $method, array $evidence, ?string $rule = null, ?int $version = null, ?int $adminId = null): array
    {
        return [
            'external_region_id' => $row?->region_external_id,
            'status' => $status->value,
            'method' => $method,
            'approved_slot' => $status->takesThePlace() ? ProviderCityMapping::APPROVED_SLOT : null,
            'evidence' => json_encode($evidence, JSON_UNESCAPED_UNICODE),
            'approved_by' => $adminId,
            'approved_at' => now(),
            'updated_at' => now(),
        ] + ($this->switch->listsAreWidened() ? ['rule_name' => $rule, 'rule_version' => $version, 'held_reason' => null, 'held_at' => null] : []);
    }
}
