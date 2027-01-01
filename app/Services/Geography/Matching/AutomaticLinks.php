<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Models\ProviderCitySyncRun;
use App\Services\AuditLogger;
use App\Services\Geography\Data\Place;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Links what is certain, and only that.
 *
 * A place of ours is linked without a person when the whole list of the scope was read, its parent agrees, exactly one place of the WHOLE list could be meant by
 * its name, one of its names is written the very same there (or an official conversion or an approved other name says so), no other place of ours could mean the
 * same one, it may be chosen, and nobody ever decided about it. «الـ», a transliteration or a likeness finds a candidate and never links it. Our places are
 * taken in parts and the list is asked by its index, so the rival is found on whatever page it came.
 */
final readonly class AutomaticLinks
{
    public const METHOD = 'auto_unique';

    /** Raised with every change of what counts as certain, and kept with each link. */
    public const VERSION = 2;

    public const BY_CONVERSION = 'official_conversion';

    public const BY_NAME = 'one_exact_name';

    public const BY_OTHER_NAME = 'approved_other_name';

    private const PART = 250;

    public function __construct(
        private PlacesToLink $places,
        private ParentsOfAList $parents,
        private LinkEvidence $evidence,
        private AuditLogger $audit,
    ) {
    }

    /**
     * @param int|null $scopeId whose other names of places count as well
     * @return int how many were linked
     */
    public function link(CarrierPlacesList $list, string $country, string $level, ProviderCitySyncRun $run, ?int $scopeId = null): int
    {
        $rules = [];
        foreach ($this->places->inParts(country: $country, level: $level) as $part) {
            foreach ($this->linkPart(list: $list, country: $country, level: $level, run: $run, part: $part, scopeId: $scopeId) as $rule => $count) {
                $rules[$rule] = ($rules[$rule] ?? 0) + $count;
            }
        }

        $linked = array_sum($rules);
        if ($linked > 0) {
            $this->audit->record(
                action: 'provider_city_mapping.auto_approved',
                subject: ['type' => 'provider_city_sync_run', 'id' => $run->id],
                after: ['provider' => $list->key, 'approved' => $linked],
                context: ['method' => self::METHOD, 'rules' => $rules, 'rule_version' => self::VERSION, 'scope_id' => $list->scopeId, 'level' => $level],
                country: $country,
            );
        }

        return $linked;
    }

    /**
     * @param Collection<int, Place> $part
     * @return array<string, int> by rule
     */
    private function linkPart(CarrierPlacesList $list, string $country, string $level, ProviderCitySyncRun $run, Collection $part, ?int $scopeId): array
    {
        $links = $list->links()->whereIn('address_city_id', $part->keys()->all())->get()->groupBy('address_city_id');
        $open = $part->reject(static fn (Place $place): bool => self::isDecided($links->get($place->id)));
        if ($open->isEmpty()) {
            return [];
        }

        $otherNames = $this->places->otherNames(country: $country, ids: $open->keys()->all(), scopeId: $scopeId);
        $keysOf = static fn (Place $place): array => PlaceNames::allWide([...array_values($place->names), ...$otherNames[$place->id] ?? []]);
        $named = $list->named(keys: $open->flatMap($keysOf)->all(), level: $level);
        $converted = $this->converted(list: $list, level: $level, ids: $open->keys()->all());

        $found = [];
        foreach ($open as $place) {
            $candidates = [];
            foreach ($keysOf($place) as $key) {
                $candidates += $named[$key] ?? [];
            }
            [$only, $rule] = $this->certain(place: $place, candidates: $candidates, converted: $converted[$place->id] ?? [], otherNames: $otherNames[$place->id] ?? []);
            if ($only !== null) {
                $found[$place->id] = [$only, $rule];
            }
        }

        $found = $this->withTheParentAgreeing(list: $list, country: $country, open: $open, found: $found);
        $found = $this->wantedByNoOther(list: $list, country: $country, level: $level, found: $found);

        return $this->written(list: $list, country: $country, run: $run, open: $open, links: $links, found: $found);
    }

    /**
     * @param array<string, ProviderCity> $candidates
     * @param list<ProviderCity> $converted
     * @param list<string> $otherNames
     * @return array{0: ProviderCity|null, 1: string}
     */
    private function certain(Place $place, array $candidates, array $converted, array $otherNames): array
    {
        if ($converted !== []) {
            return [count($converted) === 1 && $this->mayBeChosen($converted[0]) ? $converted[0] : null, self::BY_CONVERSION];
        }

        $only = count($candidates) === 1 ? reset($candidates) : null;
        if ($only === null || !$this->mayBeChosen($only) || ($only->our_place_id !== null && (int) $only->our_place_id !== $place->id)) {
            return [null, self::BY_NAME];
        }

        $written = PlaceNames::allExact([$only->name_ar, $only->name_en, ...array_values((array) $only->names)]);

        return match (true) {
            array_intersect(PlaceNames::allExact($place->names), $written) !== [] => [$only, self::BY_NAME],
            array_intersect(PlaceNames::allExact($otherNames), $written) !== [] => [$only, self::BY_OTHER_NAME],
            default => [null, self::BY_NAME],
        };
    }

    private function mayBeChosen(ProviderCity $place): bool
    {
        return $place->is_selected !== false && $place->is_selectable !== false;
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<ProviderCity>> by our number
     */
    private function converted(CarrierPlacesList $list, string $level, array $ids): array
    {
        if (!app(CarrierPlacesSwitch::class)->listsAreWidened()) {
            return [];
        }

        return $list->live($level)->whereIn('our_place_id', $ids)->get()->groupBy('our_place_id')->map(static fn (Collection $rows): array => $rows->values()->all())->all();
    }

    /**
     * @param Collection<int, Place> $open
     * @param array<int, array{0: ProviderCity, 1: string}> $found
     * @return array<int, array{0: ProviderCity, 1: string}>
     */
    private function withTheParentAgreeing(CarrierPlacesList $list, string $country, Collection $open, array $found): array
    {
        $agrees = $this->parents->compare(list: $list, country: $country, places: $open->only(array_keys($found)), rows: array_map(static fn (array $pair): array => [$pair[0]], $found));

        return array_filter($found, static fn (array $pair, int $id): bool => ($agrees[$id][(string) $pair[0]->external_id] ?? null) === ParentsOfAList::CONFIRMED, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Leaves out a place of the carrier that a link stands on already, or that another of our places could mean as well. One of ours somebody has decided about
     * no longer wants anything.
     *
     * @param array<int, array{0: ProviderCity, 1: string}> $found
     * @return array<int, array{0: ProviderCity, 1: string}>
     */
    private function wantedByNoOther(CarrierPlacesList $list, string $country, string $level, array $found): array
    {
        if ($found === []) {
            return [];
        }

        $ids = array_map(static fn (array $pair): string => (string) $pair[0]->external_id, $found);
        $taken = $list->links()->approved()->whereIn('external_city_id', $ids)->pluck('external_city_id')->map(strval(...))->flip();

        $rowKeys = array_map(static fn (array $pair): array => PlaceNames::allWide([$pair[0]->name_ar, $pair[0]->name_en]), $found);
        $ours = $this->places->named(country: $country, level: $level, keys: array_values(array_unique(array_merge(...array_values($rowKeys)))));
        $decided = $ours->isEmpty() ? collect() : $list->links()->whereIn('address_city_id', $ours->keys()->all())->where('status', '<>', MappingStatus::Pending->value)->pluck('address_city_id')->flip();
        $byKey = [];
        foreach ($ours as $place) {
            foreach ($decided->has($place->id) ? [] : PlaceNames::allWide($place->names) as $key) {
                $byKey[$key][$place->id] = $place;
            }
        }

        $rivals = [];
        foreach ($found as $id => $pair) {
            foreach ($rowKeys[$id] as $key) {
                foreach ($byKey[$key] ?? [] as $rival) {
                    $rivals[$rival->id][(string) $pair[0]->external_id] = $pair[0];
                }
            }
        }
        $agrees = $this->parents->compare(list: $list, country: $country, places: $ours->only(array_keys($rivals)), rows: $rivals);

        $chosen = array_count_values($ids);

        return array_filter($found, static function (array $pair, int $id) use ($taken, $rivals, $agrees, $chosen): bool {
            $row = (string) $pair[0]->external_id;
            if ($taken->has($row) || $chosen[$row] > 1) {
                return false;
            }
            foreach ($rivals as $rivalId => $rows) {
                if ($rivalId !== $id && isset($rows[$row]) && ($agrees[$rivalId][$row] ?? null) !== ParentsOfAList::CONTRADICTED) {
                    return false;
                }
            }

            return true;
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param Collection<int, Place> $open
     * @param Collection<int, Collection<int, ProviderCityMapping>> $links
     * @param array<int, array{0: ProviderCity, 1: string}> $found
     * @return array<string, int>
     */
    private function written(CarrierPlacesList $list, string $country, ProviderCitySyncRun $run, Collection $open, Collection $links, array $found): array
    {
        $rules = [];
        $inserts = [];
        foreach ($found as $placeId => [$row, $rule]) {
            $fields = $this->evidence->columnsOfALink(
                row: $row,
                status: MappingStatus::Approved,
                method: self::METHOD,
                evidence: $this->evidence->of(place: $open[$placeId], row: $row, why: 'unique_exact_name', extra: ['region_check' => 'confirmed', 'sync_run_id' => $run->id, 'rule' => $rule, 'rule_version' => self::VERSION]),
                rule: $rule,
                version: self::VERSION,
            );
            $pending = $links->get($placeId)?->first(static fn (ProviderCityMapping $link): bool => (string) $link->external_city_id === (string) $row->external_id);

            if ($pending !== null) {
                $rules[$rule] = ($rules[$rule] ?? 0) + $this->approveWhileStillPending(pending: $pending, fields: $fields);
            } else {
                $inserts[$rule][] = $this->evidence->whatALinkIsOf(list: $list, place: $open[$placeId], country: $country, externalId: (string) $row->external_id) + ['created_at' => now()] + $fields;
            }
        }
        foreach ($inserts as $rule => $rows) {
            foreach (array_chunk($rows, self::PART) as $chunk) {
                $rules[$rule] = ($rules[$rule] ?? 0) + ProviderCityMapping::insertOrIgnore($chunk);
            }
        }

        return $rules;
    }

    /**
     * A person may have refused it, or approved another one, since it was worked out: a decision made meanwhile is never written over, and the unique place of an
     * approved link never throws out of the reading.
     *
     * @param array<string, mixed> $fields
     */
    private function approveWhileStillPending(ProviderCityMapping $pending, array $fields): int
    {
        try {
            return ProviderCityMapping::query()->whereKey($pending->id)->where('status', MappingStatus::Pending->value)->toBase()->update($fields);
        } catch (UniqueConstraintViolationException) {
            return 0;
        }
    }

    /** @param Collection<int, ProviderCityMapping>|null $links */
    private static function isDecided(?Collection $links): bool
    {
        return $links !== null && $links->contains(static fn (ProviderCityMapping $link): bool => $link->status !== MappingStatus::Pending);
    }
}
