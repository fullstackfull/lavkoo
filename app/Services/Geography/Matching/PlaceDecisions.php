<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Models\CarrierPlaceName;
use App\Models\CarrierPlaceQuestion;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Geography\Data\Place;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a person decides about one place of ours in one scope. It holds for every later parcel of the scope and for no other account, environment, country or
 * service, and it sends no parcel.
 *
 * Every page carries a mark of how things stood when it was drawn. A page that is behind is refused, so nobody writes over what somebody else decided meanwhile.
 */
final readonly class PlaceDecisions
{
    private const ATTEMPTS = 3;

    private const UNDO = 'undo';

    public function __construct(private PlacesToLink $places, private LinkEvidence $evidence, private AuditLogger $audit)
    {
    }

    /** How the decisions about a place stand. */
    public function mark(CarrierPlaceScope $scope, int $placeId): string
    {
        return self::markOf(CarrierPlacesList::ofScope($scope)->links()->where('address_city_id', $placeId)->orderBy('id')->get());
    }

    /** @param iterable<ProviderCityMapping> $links of one place */
    public static function canBeUndone(iterable $links): bool
    {
        return collect($links)->contains(static fn (ProviderCityMapping $link): bool => array_key_exists(self::UNDO, $link->evidence ?? []));
    }

    /** @param bool $replaces whether the link that stands may be taken away for it */
    public function approve(CarrierPlaceScope $scope, int $placeId, string $externalId, string $mark, Decider $by, bool $replaces = false, bool $keepsTheName = false): ProviderCityMapping
    {
        $link = $this->decide(scope: $scope, placeId: $placeId, mark: $mark, work: function (Place $place, Collection $links, CarrierPlacesList $list) use ($scope, $externalId, $by, $replaces): ProviderCityMapping {
            $row = $this->rowOf(list: $list, externalId: $externalId, level: $place->level);
            if ($row->missing_since !== null) {
                throw new CityMappingRefusedException('city_mapping_provider_no_longer_lists_city');
            }
            if ($row->is_selectable === false) {
                throw new CityMappingRefusedException('place_not_selectable_there');
            }

            $standing = $links->first(static fn (ProviderCityMapping $link): bool => $link->status->takesThePlace());
            if ($standing !== null && $standing->isApproved() && $standing->names($row)) {
                return $standing;
            }
            if ($standing !== null && !$replaces) {
                throw new CityMappingRefusedException('city_mapping_city_already_approved');
            }

            $before = $this->before($links);
            if ($standing !== null) {
                $standing->forceFill(['status' => MappingStatus::Retired, 'approved_slot' => null, 'evidence' => $this->withDecision($standing->evidence ?? [], 'retired', $by)])->save();
            }

            return $this->write(scope: $scope, list: $list, place: $place, links: $links, row: $row, status: MappingStatus::Approved, decision: 'approved', by: $by, before: $before, context: array_filter(['replaced_mapping_id' => $standing?->id]));
        });

        if ($keepsTheName) {
            $this->keepTheNameOf(scope: $scope, placeId: $placeId, row: $this->rowOf(list: CarrierPlacesList::ofScope($scope), externalId: $externalId, level: $link->level), by: $by);
        }

        return $link;
    }

    public function refuse(CarrierPlaceScope $scope, int $placeId, string $externalId, string $mark, Decider $by): ProviderCityMapping
    {
        return $this->decide(scope: $scope, placeId: $placeId, mark: $mark, work: function (Place $place, Collection $links, CarrierPlacesList $list) use ($scope, $externalId, $by): ProviderCityMapping {
            return $this->write(scope: $scope, list: $list, place: $place, links: $links, row: $this->rowOf(list: $list, externalId: $externalId, level: $place->level), status: MappingStatus::Rejected, decision: 'rejected', by: $by, before: $this->before($links));
        });
    }

    /** The carrier does not go there. Said of the place and the scope, not of one order. */
    public function notServed(CarrierPlaceScope $scope, int $placeId, string $mark, Decider $by, bool $replaces = false): ProviderCityMapping
    {
        return $this->decide(scope: $scope, placeId: $placeId, mark: $mark, work: function (Place $place, Collection $links, CarrierPlacesList $list) use ($scope, $by, $replaces): ProviderCityMapping {
            $standing = $links->first(static fn (ProviderCityMapping $link): bool => $link->status->takesThePlace());
            if ($standing?->status === MappingStatus::NotServed) {
                return $standing;
            }
            if ($standing !== null && !$replaces) {
                throw new CityMappingRefusedException('city_mapping_city_already_approved');
            }

            $before = $this->before($links);
            $standing?->forceFill(['status' => MappingStatus::Retired, 'approved_slot' => null, 'evidence' => $this->withDecision($standing->evidence ?? [], 'retired', $by)])->save();

            return $this->write(scope: $scope, list: $list, place: $place, links: $links, row: null, status: MappingStatus::NotServed, decision: 'not_served', by: $by, before: $before);
        });
    }

    /**
     * Takes the last decision about a place back and lets everything stand as it did before it. A link that stood then stands again only while what it points at
     * is still listed.
     */
    public function undo(CarrierPlaceScope $scope, int $placeId, string $mark, Decider $by): void
    {
        $this->decide(scope: $scope, placeId: $placeId, mark: $mark, work: function (Place $place, Collection $links, CarrierPlacesList $list) use ($scope, $placeId, $by): ProviderCityMapping {
            $last = $links->first(static fn (ProviderCityMapping $link): bool => array_key_exists(self::UNDO, $link->evidence ?? []));
            if ($last === null) {
                throw new CityMappingRefusedException('place_nothing_to_undo');
            }

            $stood = (array) $last->evidence[self::UNDO];
            $decided = $last->status;
            // First what gives the place free, then what takes it.
            foreach ($links->sortBy(static fn (ProviderCityMapping $link): int => MappingStatus::from($stood[$link->id]['status'] ?? MappingStatus::Pending->value)->takesThePlace() ? 1 : 0) as $link) {
                $was = $stood[$link->id] ?? null;
                $status = $was === null ? MappingStatus::Pending : MappingStatus::from($was['status']);
                if ($status === $link->status && $link->id !== $last->id) {
                    continue;
                }
                if ($status === MappingStatus::Approved && $this->rowOf(list: $list, externalId: (string) $link->external_city_id, level: $place->level)->missing_since !== null) {
                    throw new CityMappingRefusedException('city_mapping_provider_no_longer_lists_city');
                }
                if ($was === null && (string) $link->external_city_id === '') {
                    $link->delete();

                    continue;
                }

                $evidence = $link->evidence ?? [];
                unset($evidence[self::UNDO]);
                $link->forceFill([
                    'status' => $status,
                    'approved_slot' => $status->takesThePlace() ? ProviderCityMapping::APPROVED_SLOT : null,
                    'held_reason' => $was['held_reason'] ?? null,
                    'evidence' => $this->withDecision($evidence, 'undone', $by),
                ])->save();
            }

            $this->audit->record(
                action: 'provider_city_mapping.undone',
                subject: ['type' => 'provider_city_mapping', 'id' => $last->id],
                before: ['status' => $decided->value],
                after: ['status' => $stood[$last->id]['status'] ?? MappingStatus::Pending->value, 'address_city_id' => $placeId, 'external_city_id' => (string) $last->external_city_id],
                context: ['scope_id' => $scope->id] + $by->forTheTrail(),
                country: $scope->country,
            );

            return $last;
        }, isAnswered: false);
    }

    /** What this carrier calls the place. It counts in this scope alone: neither the customers' search nor another carrier hears of it. */
    public function addName(CarrierPlaceScope $scope, int $placeId, string $name, Decider $by): CarrierPlaceName
    {
        $name = trim($name);
        if (PlaceNames::exact($name) === '') {
            throw new CityMappingRefusedException('city_alias_spelling_empty');
        }
        $place = $this->placeOrFail(scope: $scope, placeId: $placeId);

        $kept = CarrierPlaceName::query()->firstOrCreate(['scope_id' => $scope->id, 'place_id' => $place->id, 'name' => mb_substr($name, 0, 191)], ['created_by' => $by->id]);
        if ($kept->wasRecentlyCreated) {
            $this->audit->record(action: 'carrier_place_name.added', subject: ['type' => 'carrier_place_name', 'id' => $kept->id], after: ['scope_id' => $scope->id, 'place_id' => $place->id, 'name' => $kept->name], context: $by->forTheTrail(), country: $scope->country);
        }

        return $kept;
    }

    /** @param callable(Place, Collection<int, ProviderCityMapping>, CarrierPlacesList): ProviderCityMapping $work */
    private function decide(CarrierPlaceScope $scope, int $placeId, string $mark, callable $work, bool $isAnswered = true): ProviderCityMapping
    {
        $place = $this->placeOrFail(scope: $scope, placeId: $placeId);
        $list = CarrierPlacesList::ofScope($scope);

        try {
            return DB::transaction(function () use ($scope, $place, $list, $mark, $work, $isAnswered): ProviderCityMapping {
                // The scope is what everybody deciding in it holds first, so two decisions about a place that has no row yet follow each other too.
                CarrierPlaceScope::query()->whereKey($scope->id)->lockForUpdate()->first();
                $links = $list->links()->where('address_city_id', $place->id)->orderBy('id')->lockForUpdate()->get();
                if (!hash_equals(self::markOf($links), $mark)) {
                    throw new CityMappingRefusedException('place_decided_meanwhile');
                }

                $link = $work($place, $links, $list);
                CarrierPlaceQuestion::query()->where('scope_id', $scope->id)->where('place_id', $place->id)
                    ->update(['answered_at' => $isAnswered && $link->status->takesThePlace() ? now() : null]);

                return $link;
            }, attempts: self::ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            throw new CityMappingRefusedException('city_mapping_approved_meanwhile');
        }
    }

    /**
     * @param Collection<int, ProviderCityMapping> $links
     * @param array<int, array<string, mixed>> $before
     * @param array<string, mixed> $context
     */
    private function write(CarrierPlaceScope $scope, CarrierPlacesList $list, Place $place, Collection $links, ?ProviderCity $row, MappingStatus $status, string $decision, Decider $by, array $before, array $context = []): ProviderCityMapping
    {
        $externalId = (string) $row?->external_id;
        $link = $links->first(static fn (ProviderCityMapping $one): bool => (string) $one->external_city_id === $externalId)
            ?? new ProviderCityMapping($this->evidence->whatALinkIsOf(list: $list, place: $place, country: $scope->country, externalId: $externalId));
        $was = $link->exists ? $link->status : null;
        if ($status === MappingStatus::Rejected && $was === MappingStatus::Approved) {
            throw new CityMappingRefusedException('city_mapping_approved_is_retired_not_rejected');
        }

        foreach ($links as $other) {
            $evidence = $other->evidence ?? [];
            if (array_key_exists(self::UNDO, $evidence) && !$other->is($link)) {
                unset($evidence[self::UNDO]);
                $other->forceFill(['evidence' => $evidence])->save();
            }
        }

        $evidence = $this->evidence->of(place: $place, row: $row, why: 'chosen_by_person', extra: array_intersect_key($link->evidence ?? [], ['decisions' => true, 'region_check' => true]));
        $link->forceFill([
            'status' => $status,
            'method' => ProviderCityMappingService::METHOD_MANUAL,
            'approved_slot' => $status->takesThePlace() ? ProviderCityMapping::APPROVED_SLOT : null,
            'external_region_id' => $row?->region_external_id,
            'evidence' => $this->withDecision($evidence, $decision, $by) + [self::UNDO => $before],
            'approved_by' => $status->takesThePlace() ? $by->id : null,
            'approved_at' => $status->takesThePlace() ? now() : null,
            'rule_name' => null, 'rule_version' => null, 'held_reason' => null, 'held_at' => null,
        ])->save();

        $this->audit->record(
            action: 'provider_city_mapping.' . $decision,
            subject: ['type' => 'provider_city_mapping', 'id' => $link->id],
            before: $was === null ? null : ['status' => $was->value],
            after: ['provider' => $list->key, 'address_city_id' => $place->id, 'external_city_id' => $externalId, 'external_region_id' => $link->external_region_id, 'status' => $status->value, 'method' => $link->method],
            context: ['scope_id' => $scope->id] + $context + $by->forTheTrail(),
            country: $scope->country,
        );

        return $link;
    }

    private function keepTheNameOf(CarrierPlaceScope $scope, int $placeId, ProviderCity $row, Decider $by): void
    {
        $known = PlaceNames::allExact(array_values($this->placeOrFail(scope: $scope, placeId: $placeId)->names));
        foreach (array_filter([$row->name_ar, $row->name_en]) as $name) {
            if (!in_array(PlaceNames::exact($name), $known, true)) {
                $this->addName(scope: $scope, placeId: $placeId, name: $name, by: $by);
            }
        }
    }

    private function placeOrFail(CarrierPlaceScope $scope, int $placeId): Place
    {
        $place = $this->places->of(country: $scope->country, ids: [$placeId])->first();
        if ($place === null) {
            throw new CityMappingRefusedException('city_mapping_city_not_in_store_list');
        }

        return $place;
    }

    private function rowOf(CarrierPlacesList $list, string $externalId, string $level): ProviderCity
    {
        return $list->places()->where('level', $level)->where('external_id', $externalId)->first() ?? throw new CityMappingRefusedException('city_mapping_city_not_in_provider_list');
    }

    /**
     * @param Collection<int, ProviderCityMapping> $links
     * @return array<int, array<string, mixed>>
     */
    private function before(Collection $links): array
    {
        return $links->mapWithKeys(static fn (ProviderCityMapping $link): array => [$link->id => array_filter(['status' => $link->status->value, 'held_reason' => $link->held_reason])])->all();
    }

    /**
     * @param array<string, mixed> $evidence
     * @return array<string, mixed>
     */
    private function withDecision(array $evidence, string $decision, Decider $by): array
    {
        $evidence['decisions'] = [...($evidence['decisions'] ?? []), ['decision' => $decision, 'by' => array_filter(['id' => $by->id, 'name' => $by->name]) ?: null, 'at' => now()->toIso8601String()]];

        return $evidence;
    }

    /** @param Collection<int, ProviderCityMapping> $links */
    private static function markOf(Collection $links): string
    {
        // A waiting candidate is nobody's decision: one that the reading added since the page was drawn takes nothing away from it.
        return hash('sha256', $links->reject(static fn (ProviderCityMapping $link): bool => $link->status === MappingStatus::Pending)
            ->map(static fn (ProviderCityMapping $link): string => $link->id . ':' . $link->status->value . ':' . $link->external_city_id . ':' . count((array) ($link->evidence['decisions'] ?? [])))->implode('|'));
    }
}
