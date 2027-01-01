<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Geography\ListReading;
use App\Models\CarrierPlaceQuestion;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Models\ShippingAddress;
use App\Services\Address\AddressSchema;
use App\Services\Geography\Data\Place;
use Illuminate\Support\Collection;

/**
 * What only a person can answer, once for a place and a scope, with the number of orders it holds up.
 *
 * A question is asked for a place somebody needs -- an order waits for it, or a customer keeps an address in it -- and for none of the others. While no whole
 * list of the scope was ever read nothing is asked: that the list does not come is one problem of its source and no question about thousands of places.
 */
final readonly class PlaceQuestions
{
    private const PART = 200;

    public function __construct(
        private WaitingOrders $waiting,
        private PlacesToLink $places,
        private PlaceSuggestions $suggestions,
        private CarrierListReader $reader,
        private LinkEvidence $evidence,
    ) {
    }

    /** @return int how many stand open afterwards */
    public function refresh(CarrierPlaceScope $scope): int
    {
        if (!$this->hasAWholeList($scope)) {
            return CarrierPlaceQuestion::query()->open()->where('scope_id', $scope->id)->count();
        }

        $waiting = $this->ordersWaiting($scope);

        $seen = [];
        foreach ($this->neededIn(scope: $scope, waiting: $waiting) as $part) {
            $this->askAbout(scope: $scope, places: $part, waiting: $waiting);
            $seen += $part->map(static fn (): bool => true)->all();
        }

        // Nobody needs these any more: no order waits and no address is kept there.
        CarrierPlaceQuestion::query()->open()->where('scope_id', $scope->id)->lazyById(self::PART)
            ->reject(static fn (CarrierPlaceQuestion $question): bool => isset($seen[$question->place_id]))
            ->each(static fn (CarrierPlaceQuestion $question) => $question->forceFill(['answered_at' => now(), 'orders_waiting' => 0])->save());

        return CarrierPlaceQuestion::query()->open()->where('scope_id', $scope->id)->count();
    }

    /** @return array<int, int> orders that stand still, by the place of the level the carrier needs */
    public function ordersWaiting(CarrierPlaceScope $scope): array
    {
        return $this->atTheLevel(scope: $scope, orders: $this->waiting->byPlace($scope));
    }

    public function hasAWholeList(CarrierPlaceScope $scope): bool
    {
        return $this->reader->runsOf($scope)->where('verdict', ListReading::Whole->value)->exists();
    }

    /**
     * @param Collection<int, Place> $places
     * @param array<int, int> $waiting
     */
    private function askAbout(CarrierPlaceScope $scope, Collection $places, array $waiting): void
    {
        $list = CarrierPlacesList::ofScope($scope);
        $ids = $places->keys()->all();
        $links = $list->links()->whereIn('address_city_id', $ids)->get()->groupBy('address_city_id');
        $known = CarrierPlaceQuestion::query()->where('scope_id', $scope->id)->whereIn('place_id', $ids)->get()->keyBy('place_id');
        $rows = $list->byId($links->flatten(1)->filter(static fn (ProviderCityMapping $link): bool => $link->isApproved())->pluck('external_city_id')->map(strval(...))->all());

        $open = $places->reject(static fn (Place $place): bool => self::isSettled($links->get($place->id, collect()), $rows));
        $suggested = $this->suggestions->forMany(scope: $scope, places: $open);

        foreach ($places as $id => $place) {
            $question = $known->get($id);
            if (!$open->has($id)) {
                $question?->answered_at === null && $question?->forceFill(['answered_at' => now(), 'orders_waiting' => $waiting[$id] ?? 0])->save();

                continue;
            }

            $ofThis = $suggested[$id];
            $this->propose(list: $list, place: $place, country: $scope->country, suggestions: $ofThis, links: $links->get($id, collect()));
            $question ??= new CarrierPlaceQuestion(['scope_id' => $scope->id, 'place_id' => $id]);
            $question->forceFill([
                'level' => $place->level,
                'reason' => self::reasonOf($ofThis, $links->get($id, collect())),
                'orders_waiting' => $waiting[$id] ?? 0,
                'asked_at' => $question->exists && $question->answered_at === null ? $question->asked_at : now(),
                'answered_at' => null,
            ])->save();
        }
    }

    /**
     * @param Collection<int, ProviderCityMapping> $links
     * @param Collection<string, ProviderCity> $rows
     */
    private static function isSettled(Collection $links, Collection $rows): bool
    {
        return $links->contains(static fn (ProviderCityMapping $link): bool => $link->status === MappingStatus::NotServed
            || ($link->isApproved() && $rows->get((string) $link->external_city_id)?->missing_since === null && $rows->has((string) $link->external_city_id)));
    }

    /**
     * @param list<PlaceSuggestion> $suggestions
     * @param Collection<int, ProviderCityMapping> $links
     */
    private static function reasonOf(array $suggestions, Collection $links): string
    {
        $live = array_filter($suggestions, static fn (PlaceSuggestion $one): bool => !$one->wasRefused);

        return match (true) {
            $links->contains(static fn (ProviderCityMapping $link): bool => $link->status === MappingStatus::Held) => CarrierPlaceQuestion::HELD,
            $live === [] => CarrierPlaceQuestion::MISSING,
            array_filter($live, static fn (PlaceSuggestion $one): bool => $one->isTaken() || $one->parent === ParentsOfAList::CONTRADICTED) === $live => CarrierPlaceQuestion::CONFLICT,
            default => CarrierPlaceQuestion::AMBIGUOUS,
        };
    }

    /**
     * Writes the candidates down as waiting, where the standing screens and the parcel that is held find them.
     *
     * @param list<PlaceSuggestion> $suggestions
     * @param Collection<int, ProviderCityMapping> $links
     */
    private function propose(CarrierPlacesList $list, Place $place, string $country, array $suggestions, Collection $links): void
    {
        $known = $links->pluck('external_city_id')->map(strval(...))->flip();
        $rows = [];
        foreach ($suggestions as $one) {
            if ($one->parent !== ParentsOfAList::CONTRADICTED && !$known->has((string) $one->row->external_id)) {
                $rows[] = $this->evidence->whatALinkIsOf(list: $list, place: $place, country: $country, externalId: (string) $one->row->external_id) + ['created_at' => now(), 'approved_at' => null] + $this->evidence->columnsOfALink(
                    row: $one->row,
                    status: MappingStatus::Pending,
                    method: 'exact_name',
                    evidence: $this->evidence->of(place: $place, row: $one->row, why: 'exact_name', extra: ['region_check' => $one->parent]),
                );
            }
        }
        if ($rows !== []) {
            ProviderCityMapping::insertOrIgnore($rows);
        }
    }

    /**
     * @param array<int, int> $orders by the place the address names
     * @return array<int, int> by the place of the level the carrier needs
     */
    private function atTheLevel(CarrierPlaceScope $scope, array $orders): array
    {
        $places = $this->places->of(country: $scope->country, ids: array_keys($orders));
        $climbed = [];
        foreach ($orders as $placeId => $count) {
            $id = $places->has($placeId) ? PlacesForCarriers::placeOfTheLevel($places[$placeId], $scope->match_level) : null;
            if ($id !== null) {
                $climbed[$id] = ($climbed[$id] ?? 0) + $count;
            }
        }

        return $climbed;
    }

    /**
     * The places somebody needs in this scope, each once.
     *
     * @param array<int, int> $waiting
     * @return iterable<Collection<int, Place>>
     */
    public function neededIn(CarrierPlaceScope $scope, array $waiting): iterable
    {
        $done = [];
        foreach (array_chunk(array_keys($waiting), self::PART) as $ids) {
            $part = $this->places->of(country: $scope->country, ids: $ids);
            $done += $part->map(static fn (): bool => true)->all();
            yield $part;
        }

        foreach ($this->keptAddresses() as $ids) {
            $places = $this->places->of(country: $scope->country, ids: $ids);
            $wanted = $places->map(static fn (Place $place): ?int => PlacesForCarriers::placeOfTheLevel($place, $scope->match_level))->filter()->unique()->reject(static fn (int $id): bool => isset($done[$id]))->values()->all();
            $part = $wanted === [] ? collect() : $this->places->of(country: $scope->country, ids: $wanted);
            if ($part->isNotEmpty()) {
                $done += $part->map(static fn (): bool => true)->all();
                yield $part;
            }
        }
    }

    /** @return iterable<list<int>> the places customers keep an address in */
    private function keptAddresses(): iterable
    {
        $last = 0;
        do {
            $ids = AddressSchema::columnsReady()
                ? ShippingAddress::query()->where('city_id', '>', $last)->distinct()->orderBy('city_id')->limit(self::PART)->pluck('city_id')->map(intval(...))->all()
                : [];
            if ($ids !== []) {
                $last = (int) end($ids);
                yield $ids;
            }
        } while (count($ids) === self::PART);
    }
}
