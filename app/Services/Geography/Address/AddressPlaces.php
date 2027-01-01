<?php

namespace App\Services\Geography\Address;

use App\Enums\Address\AddressChannel;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Data\Place;
use Illuminate\Support\Facades\Cache;

/** What the address forms of the website, the panels and the apps are answered with. It reads our own directory, a page at a time. */
class AddressPlaces
{
    /** There are places, and here is a page of them. */
    public const PLACES = 'places';

    /** The country has no level under this one: there is nothing to choose and nothing is missing. */
    public const NO_SUCH_LEVEL = 'no_such_level';

    /** The country has such a level and this shop has not loaded its places: the customer writes the name. */
    public const NOT_LOADED = 'not_loaded';

    /** There are places, and none is called that: the customer may look again or say that theirs is missing. */
    public const NOT_FOUND = 'not_found';

    private const KEPT_SECONDS = 300;

    /** A page of a longer word is not kept: it would be kept for nobody else. */
    private const LONGEST_WORD_KEPT = 3;

    public function __construct(
        private readonly FindsPlaces $places,
        private readonly PlaceOfAnAddress $addresses,
        private readonly CountryAddressForm $forms,
        private readonly DeliveryCountries $destinations,
    ) {
    }

    /** @return array<string, mixed> */
    public function countries(): array
    {
        return ['market' => $this->destinations->market(), 'countries' => $this->destinations->listed()];
    }

    /** @return array<string, mixed> */
    public function form(string $country, AddressChannel $channel): array
    {
        return ['country' => $country, 'market' => $this->destinations->market(), 'may_deliver' => $this->destinations->includes($country)] + $this->forms->of(country: $country, channel: $channel);
    }

    /** @return array{places: list<array<string, mixed>>, next: string|null, state: string, release: string} */
    public function page(string $country, ?int $parentId, string $word, ?string $level, ?string $after, int $limit): array
    {
        $release = $this->forms->release($country);
        $read = fn (): array => $this->read(country: $country, parentId: $parentId, word: $word, level: $level, after: $after, limit: $limit) + ['release' => $release];

        if (mb_strlen($word) > self::LONGEST_WORD_KEPT) {
            return $read();
        }

        $asked = implode('|', [$country, $parentId, $word, $level, $after, $limit, app()->getLocale(), $release, $this->places::class, implode(',', $this->destinations->codes())]);

        return Cache::remember('address-places:' . hash('sha256', $asked), self::KEPT_SECONDS, $read);
    }

    /** @return array<string, mixed>|null null where the country has no such place, also where another country has it */
    public function place(string $country, int $placeId): ?array
    {
        $place = $this->places->find(country: $country, placeId: $placeId);

        return $place === null ? null : $this->told($place);
    }

    /** @return array{places: list<array<string, mixed>>, next: string|null, state: string} */
    private function read(string $country, ?int $parentId, string $word, ?string $level, ?string $after, int $limit): array
    {
        $page = $word === ''
            ? $this->places->children(country: $country, parentId: $parentId, after: $after, limit: $limit)
            : $this->places->search(country: $country, text: $word, underId: $parentId, levels: $level === null ? [] : [$level], after: $after, limit: $limit);

        return [
            'places' => array_map($this->told(...), $page->places),
            'next' => $page->next,
            'state' => $page->places !== [] || $after !== null ? self::PLACES : $this->whyNone(country: $country, parentId: $parentId, word: $word),
        ];
    }

    private function whyNone(string $country, ?int $parentId, string $word): string
    {
        $parent = $parentId === null ? null : $this->places->find(country: $country, placeId: $parentId);
        if (!$this->forms->hasLevelUnder(country: $country, level: $parent?->level)) {
            return self::NO_SUCH_LEVEL;
        }

        $hasAny = $word !== '' && $this->places->children(country: $country, parentId: $parentId, limit: 1)->places !== [];

        return $hasAny ? self::NOT_FOUND : self::NOT_LOADED;
    }

    /** @return array<string, mixed> */
    private function told(Place $place): array
    {
        return [
            'id' => $place->id,
            'country' => $place->country,
            'level' => $place->level,
            'name' => $place->name,
            'name_ar' => $place->names['ar'] ?? $place->name,
            'name_en' => $place->names['en'] ?? $place->name,
            'parent_id' => $place->parentId,
            'path' => $place->path,
            'selectable' => $place->isSelectable,
            'has_children' => $place->hasChildren,
        ] + $this->addresses->columnsOf($place);
    }
}
