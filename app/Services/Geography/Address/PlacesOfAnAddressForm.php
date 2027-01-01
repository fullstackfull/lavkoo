<?php

namespace App\Services\Geography\Address;

use App\Enums\Geography\PlaceLevel;
use App\Models\AddressRegion;
use App\Services\Address\AddressSchema;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Data\CountryForm;
use App\Services\Geography\Data\Place;
use App\Services\Geography\Data\PlacePage;
use App\Services\Geography\Directory\CountryForms;
use App\Services\Geography\Directory\DirectorySchema;
use App\Services\Geography\Directory\PlaceFinder;
use Illuminate\Container\Attributes\Scoped;

/**
 * The places a form of an address offers, out of the list that holds its country: the regions and cities that stand, whose numbers saved addresses and the links
 * of the carriers rest on, and the directory of the world for every country those do not hold.
 *
 * A number tells which of the lists it is of, so that one is never read as the other: a place of the directory is given to a form as {@see DIRECTORY_FROM} and its
 * own number. A form asks in two steps, a division and then the town, village or area in it; what lies between the two is told in the parents of a place.
 */
#[Scoped]
class PlacesOfAnAddressForm implements FindsPlaces
{
    public const DIRECTORY_FROM = 2_000_000_000;

    /** @var array<string, CountryForm|null> */
    private array $forms = [];

    /** @var array<string, list<string>> by country: every name on a page asks for them, and the template is read out of the database */
    private array $townLevels = [];

    public function __construct(
        private readonly PlacesOfTheStandingLists $standing,
        private readonly PlaceFinder $directory,
        private readonly CountryForms $templates,
    ) {
    }

    /** The number in the directory that a number of a form stands for, or null where it is of the lists that stand. */
    public static function directoryIdOf(int $placeId): ?int
    {
        return $placeId > self::DIRECTORY_FROM ? $placeId - self::DIRECTORY_FROM : null;
    }

    public static function placeIdOfTheDirectory(int $directoryId): int
    {
        return self::DIRECTORY_FROM + $directoryId;
    }

    /** What the directory says of a country whose addresses it answers for, or null where the lists that stand do, or nobody. */
    public function formOfTheDirectory(string $country): ?CountryForm
    {
        if (array_key_exists($country, $this->forms)) {
            return $this->forms[$country];
        }

        $isAnswered = AddressSchema::placeColumnReady() && DirectorySchema::isThere() && !$this->standingListsHold($country);
        $form = $isAnswered ? $this->templates->form($country) : null;

        return $this->forms[$country] = $form?->release !== null && $this->townLevels($form) !== [] ? $form : null;
    }

    /** @return array<string, array<string, string>> the names a country gives the steps of its form, by step and language */
    public function stepsOf(CountryForm $form): array
    {
        $names = array_column($form->levels, 'names', 'code');
        $division = $this->divisionLevel($form);
        $required = array_column(array_filter($form->levels, static fn (array $level): bool => $level['use'] === 'required'), 'code');
        $towns = $this->townLevels($form);

        return ($division === null ? [] : [PlacesOfTheStandingLists::LEVEL_REGION => $names[$division]])
            + [PlacesOfTheStandingLists::LEVEL_CITY => $names[array_values(array_intersect($towns, $required))[0] ?? $towns[0]] ?? []];
    }

    public function search(string $country, string $text, ?int $underId = null, array $levels = [], ?string $after = null, int $limit = 25): PlacePage
    {
        $form = $this->formOfTheDirectory($country);
        $directoryId = $underId === null ? null : self::directoryIdOf($underId);
        if ($form === null) {
            return $directoryId === null
                ? $this->standing->search(country: $country, text: $text, underId: $underId, levels: $levels, after: $after, limit: $limit)
                : new PlacePage(places: []);
        }
        if ($underId !== null && $directoryId === null) {
            return new PlacePage(places: []);
        }

        $division = $this->divisionLevel($form);
        $asksForDivisions = $levels === [PlacesOfTheStandingLists::LEVEL_REGION] && $division !== null;

        return $this->page(form: $form, page: $this->directory->search(
            country: $country,
            text: $text,
            underId: $directoryId,
            levels: $asksForDivisions ? [$division] : $this->townLevels($form),
            after: $after,
            limit: $limit,
        ));
    }

    public function children(string $country, ?int $parentId = null, ?string $after = null, int $limit = 25): PlacePage
    {
        $form = $this->formOfTheDirectory($country);
        if ($form === null) {
            return $parentId !== null && self::directoryIdOf($parentId) !== null
                ? new PlacePage(places: [])
                : $this->standing->children(country: $country, parentId: $parentId, after: $after, limit: $limit);
        }

        $parent = $parentId === null ? null : $this->find(country: $country, placeId: $parentId);
        if ($parentId !== null && $parent?->level !== PlacesOfTheStandingLists::LEVEL_REGION) {
            return new PlacePage(places: []);
        }

        return $this->search(
            country: $country,
            text: '',
            underId: $parentId,
            levels: [$parentId === null ? PlacesOfTheStandingLists::LEVEL_REGION : PlacesOfTheStandingLists::LEVEL_CITY],
            after: $after,
            limit: $limit,
        );
    }

    /** A place of an old address opens whichever list holds its country today. */
    public function find(string $country, int $placeId): ?Place
    {
        $directoryId = self::directoryIdOf($placeId);
        if ($directoryId === null) {
            return $this->standing->find(country: $country, placeId: $placeId);
        }

        $form = DirectorySchema::isThere() ? $this->templates->form($country) : null;
        $place = $form === null ? null : $this->directory->find(country: $country, placeId: $directoryId);

        return $place === null || $place->level === PlaceLevel::Country->value ? null : $this->told(form: $form, place: $place);
    }

    private function standingListsHold(string $country): bool
    {
        return AddressSchema::mastersReady() && AddressRegion::query()->active()->where('country_code', $country)->exists();
    }

    private function page(CountryForm $form, PlacePage $page): PlacePage
    {
        return new PlacePage(places: array_map(fn (Place $place): Place => $this->told(form: $form, place: $place), $page->places), next: $page->next, release: $page->release);
    }

    private function told(CountryForm $form, Place $place): Place
    {
        $path = array_values(array_filter($place->path, static fn (array $above): bool => $above['level'] !== PlaceLevel::Country->value));

        return new Place(
            id: self::placeIdOfTheDirectory($place->id),
            country: $place->country,
            level: $this->stepOf(form: $form, level: $place->level),
            name: $place->name,
            names: $place->names,
            parentId: $path === [] ? null : self::placeIdOfTheDirectory((int) end($path)['id']),
            path: array_map(fn (array $above): array => [
                'id' => self::placeIdOfTheDirectory((int) $above['id']),
                'level' => $this->stepOf(form: $form, level: $above['level']),
                'name' => $above['name'],
            ], $path),
            isSelectable: $place->isSelectable,
            hasChildren: $place->hasChildren,
            status: $place->status,
            mergedIntoId: $place->mergedIntoId === null ? null : self::placeIdOfTheDirectory($place->mergedIntoId),
        );
    }

    private function stepOf(CountryForm $form, string $level): string
    {
        return match (true) {
            $level === $this->divisionLevel($form) => PlacesOfTheStandingLists::LEVEL_REGION,
            in_array($level, $this->townLevels($form), true) => PlacesOfTheStandingLists::LEVEL_CITY,
            default => $level,
        };
    }

    /** The widest division a form of this country begins with, or null where it begins with its towns. */
    private function divisionLevel(CountryForm $form): ?string
    {
        foreach ($this->levelsShown($form) as $level) {
            if (!PlaceLevel::from($level)->isLivedIn() && !in_array($level, $this->townLevels($form), true)) {
                return $level;
            }
        }

        return null;
    }

    /** @return list<string> the levels an address may name as its town, village or area */
    private function townLevels(CountryForm $form): array
    {
        return $this->townLevels[$form->country] ??= $this->readTownLevels($form);
    }

    /** @return list<string> */
    private function readTownLevels(CountryForm $form): array
    {
        $chosen = array_column(array_filter($this->templates->template($form->country)['levels'], static fn (array $level): bool => (bool) ($level['chosen'] ?? false)), 'code');

        return array_values(array_filter($this->levelsShown($form), static fn (string $level): bool => $level === PlaceLevel::Locality->value
            || (!PlaceLevel::from($level)->isLivedIn() && in_array($level, $chosen, true))));
    }

    /** @return list<string> */
    private function levelsShown(CountryForm $form): array
    {
        return array_column(array_filter($form->levels, static fn (array $level): bool => $level['state'] === CountryForms::LISTED
            && ($level['use'] !== 'hidden' || $level['code'] === PlaceLevel::Locality->value)), 'code');
    }
}
