<?php

namespace App\Services\Geography\Matching;

use App\Models\CarrierPlaceScope;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\Fulfillment\ProviderCityCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One list of a carrier's places and the links into it: the list of a scope, or one that stood before there were scopes. Names are looked up by an index in the
 * WHOLE list, whatever page a place came on, and nothing is read into memory but what was asked for.
 */
final readonly class CarrierPlacesList
{
    private const PART = 500;

    private function __construct(public string $key, public string $country, public int $scopeId, private bool $namesAreIndexed, private bool $namesItsCountry)
    {
    }

    public static function ofScope(CarrierPlaceScope $scope): self
    {
        return self::standing(provider: $scope->listKey(), country: $scope->listCountry(), scopeId: $scope->listScopeId());
    }

    public static function standing(string $provider, string $country, int $scopeId = 0): self
    {
        return new self(
            key: $provider,
            country: $country,
            scopeId: $scopeId,
            namesAreIndexed: app(CarrierPlacesSwitch::class)->listsAreWidened(),
            namesItsCountry: app(ProviderCityCountry::class)->applies(),
        );
    }

    /** @return Builder<ProviderCity> */
    public function places(): Builder
    {
        return ProviderCity::query()->where('provider', $this->key)->when($this->namesItsCountry, fn (Builder $query) => $query->where(ProviderCityCountry::COLUMN, $this->country));
    }

    /** @return Builder<ProviderCity> what the carrier still lists */
    public function live(?string $level = null): Builder
    {
        return $this->places()->whereNull('missing_since')->when($level !== null && $this->namesAreIndexed, static fn (Builder $query) => $query->where('level', $level));
    }

    /** @return Builder<ProviderCityMapping> */
    public function links(): Builder
    {
        return ProviderCityMapping::query()->where('provider', $this->key);
    }

    /**
     * Every live place of the list that one of these keys could mean, by key and then by its id in the list.
     *
     * @param list<string> $keys what PlaceNames::wide() makes of a name
     * @return array<string, array<string, ProviderCity>>
     */
    public function named(array $keys, ?string $level = null): array
    {
        $wanted = array_fill_keys(array_filter($keys, static fn (string $key): bool => $key !== ''), true);
        if ($wanted === []) {
            return [];
        }

        $found = [];
        $add = static function (ProviderCity $place) use (&$found, $wanted): void {
            foreach (PlaceNames::allWide([$place->name_ar, $place->name_en]) as $key) {
                if (isset($wanted[$key])) {
                    $found[$key][(string) $place->external_id] = $place;
                }
            }
        };

        if (!$this->namesAreIndexed) {
            $this->live($level)->lazyById(self::PART)->each($add);

            return $found;
        }

        $this->keyWhatHasNoKeyYet();
        foreach (array_chunk(array_map(strval(...), array_keys($wanted)), self::PART) as $part) {
            foreach (['key_ar', 'key_en'] as $column) {
                $this->live($level)->whereIn($column, $part)->get()->each($add);
            }
        }

        return $found;
    }

    /**
     * A page of what the carrier lists, by a part of its name or its number, or under one of its own places.
     *
     * @return Collection<int, ProviderCity>
     */
    public function look(?string $text = null, ?string $level = null, ?string $under = null, int $after = 0, int $limit = 25): Collection
    {
        $text = trim((string) $text);
        if ($text !== '') {
            $this->keyWhatHasNoKeyYet();
        }
        $key = PlaceNames::wide($text);

        return $this->live($level)->where('id', '>', $after)
            ->when($text !== '', static fn (Builder $query) => $query->where(static function (Builder $any) use ($text, $key): void {
                $any->where('external_id', $text)->orWhere('external_ref', $text);
                if ($key !== '') {
                    $any->orWhere('key_ar', 'like', $key . '%')->orWhere('key_en', 'like', $key . '%');
                }
            }))
            ->when($under !== null, static fn (Builder $query) => $query->where('region_external_id', $under))
            ->orderBy('id')->limit($limit)->get();
    }

    /**
     * @param list<string> $ids
     * @return Collection<string, ProviderCity>
     */
    public function byId(array $ids): Collection
    {
        return collect(array_chunk(array_values(array_unique($ids)), self::PART))
            ->flatMap(fn (array $part): Collection => $this->places()->whereIn('external_id', $part)->get())
            ->keyBy(static fn (ProviderCity $place): string => (string) $place->external_id);
    }

    /** The rows that stood before they were given keys, and the ones an older writer leaves without. */
    private function keyWhatHasNoKeyYet(): void
    {
        $this->places()->where(static fn (Builder $query) => $query->whereNull('key_ar')->orWhereNull('key_en'))->chunkById(self::PART, static function (Collection $part): void {
            foreach ($part as $place) {
                ProviderCity::query()->whereKey($place->id)->toBase()->update(['key_ar' => PlaceNames::wide($place->name_ar), 'key_en' => PlaceNames::wide($place->name_en)]);
            }
        });
    }
}
