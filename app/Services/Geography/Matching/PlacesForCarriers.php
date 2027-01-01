<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Geography\PlaceService;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Data\Place;

/**
 * What a carrier is to be sent for a place of ours, out of the links kept here. It calls nobody.
 *
 * A place below the level the service needs is answered by the place above it: a district by its city's link. The fields are the ones the carrier listed and no
 * others, so a number it never listed is missing and not made up.
 */
final readonly class PlacesForCarriers implements ResolvesPlacesForCarriers
{
    public const SWITCHED_OFF = 'switched_off';

    public const NO_SCOPE = 'scope_not_opened';

    public const NO_LIST = 'takes_names_as_they_are';

    public const PLACE_UNKNOWN = 'place_not_ours';

    public const NO_PLACE_OF_THE_LEVEL = 'place_above_the_level';

    public const NOT_LINKED = 'not_linked';

    public const WAITS = 'waits_for_a_decision';

    public const DECIDED = 'decided_not_served';

    public const SAYS_NO = 'carrier_says_not_served';

    public const DOES_NOT_SAY = 'carrier_does_not_say';

    public function __construct(private CarrierPlacesSwitch $switch, private CarrierScopes $scopes, private PlacesToLink $places)
    {
    }

    public function areWorkedWith(): bool
    {
        return $this->switch->isOn();
    }

    public function resolve(CarrierScope $scope, int $placeId): CarrierPlace
    {
        if (!$this->areWorkedWith()) {
            return new CarrierPlace(service: PlaceService::Unknown, reason: self::SWITCHED_OFF);
        }

        $kept = $this->scopes->of($scope);

        return $kept === null ? new CarrierPlace(service: PlaceService::Unknown, reason: self::NO_SCOPE) : $this->within(scope: $kept, placeId: $placeId);
    }

    public function within(CarrierPlaceScope $scope, int $placeId): CarrierPlace
    {
        if ($scope->levelsListed() === []) {
            return new CarrierPlace(service: PlaceService::Unknown, reason: self::NO_LIST);
        }

        $place = $this->places->of(country: $scope->country, ids: [$placeId])->first();
        if ($place === null) {
            return new CarrierPlace(service: PlaceService::Unknown, reason: self::PLACE_UNKNOWN);
        }

        $wanted = self::placeOfTheLevel($place, $scope->match_level);
        if ($wanted === null) {
            return new CarrierPlace(service: PlaceService::NeedsLink, reason: self::NO_PLACE_OF_THE_LEVEL);
        }

        $list = CarrierPlacesList::ofScope($scope);
        $links = $list->links()->where('address_city_id', $wanted)->get();
        $answer = $links->first(static fn (ProviderCityMapping $link): bool => $link->status->takesThePlace());

        return match (true) {
            $answer?->status === MappingStatus::NotServed => new CarrierPlace(service: PlaceService::NotServed, linkId: (int) $answer->id, reason: self::DECIDED),
            $answer !== null => $this->ofALink(scope: $scope, list: $list, link: $answer),
            default => new CarrierPlace(service: PlaceService::NeedsLink, reason: self::whyNone($links->all())),
        };
    }

    public static function placeOfTheLevel(Place $place, string $level): ?int
    {
        if ($place->level === $level) {
            return $place->id;
        }
        foreach ($place->path as $parent) {
            if ($parent['level'] === $level) {
                return (int) $parent['id'];
            }
        }

        return null;
    }

    private function ofALink(CarrierPlaceScope $scope, CarrierPlacesList $list, ProviderCityMapping $link): CarrierPlace
    {
        // A number is only a number within the list it was read from.
        $row = $link->listOfItsCity() === $scope->listCountry() ? $list->live($link->level)->where('external_id', $link->external_city_id)->first() : null;
        if ($row === null) {
            return new CarrierPlace(service: PlaceService::NeedsLink, linkId: (int) $link->id, reason: LinkChecks::GONE);
        }
        if ($row->is_selectable === false) {
            return new CarrierPlace(service: PlaceService::NeedsLink, linkId: (int) $link->id, reason: LinkChecks::NOT_SELECTABLE);
        }

        $fields = self::fieldsOf(scope: $scope, row: $row);

        return match (true) {
            $row->coverage === PlaceService::NotServed->value => new CarrierPlace(service: PlaceService::NotServed, linkId: (int) $link->id, reason: self::SAYS_NO),
            $row->coverage === PlaceService::Served->value => new CarrierPlace(service: PlaceService::Served, fields: $fields, linkId: (int) $link->id),
            default => new CarrierPlace(service: PlaceService::Unknown, fields: $fields, linkId: (int) $link->id, reason: self::DOES_NOT_SAY),
        };
    }

    /** @return array<string, string> */
    private static function fieldsOf(CarrierPlaceScope $scope, ProviderCity $row): array
    {
        if (is_array($row->fields) && $row->fields !== []) {
            return array_map(strval(...), $row->fields);
        }

        // A row of the list that stood was kept before there were fields; its two numbers are what its connector has always sent.
        return $scope->readsTheStandingList()
            ? array_filter(['cityId' => (string) $row->external_id, 'regionId' => (string) $row->region_external_id], static fn (string $value): bool => $value !== '')
            : [];
    }

    /** @param array<array-key, ProviderCityMapping> $links */
    private static function whyNone(array $links): string
    {
        foreach ($links as $link) {
            if ($link->status === MappingStatus::Held) {
                return (string) ($link->held_reason ?? self::WAITS);
            }
        }
        foreach ($links as $link) {
            if ($link->status === MappingStatus::Pending) {
                return self::WAITS;
            }
        }

        return self::NOT_LINKED;
    }
}
