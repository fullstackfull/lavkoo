<?php

namespace App\Services\Geography\Coverage;

use App\Enums\Geography\PlaceLevel;
use App\Services\Geography\Contracts\DescribesCountries;
use App\Services\Geography\Directory\CountryForms;
use App\Services\Geography\Releases\CountryFigures;
use App\Services\Geography\Releases\CountryState;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the directory holds of each country and level, and what it is known to lack. That a file was brought in whole says nothing of whether the file names every
 * place there is: a share is given only where the number of all is known, with who says so.
 */
final class Coverage
{
    /** How long a release is taken for fresh. */
    private const FRESH_MONTHS = 6;

    public function __construct(private readonly CountryForms $forms, private readonly DescribesCountries $countries, private readonly CountryFigures $figures)
    {
    }

    /** @return list<array{code: string, name: string, released_at: string|null, is_old: bool, levels: array<string, int>, places: int, lacks: list<string>, held: bool}> */
    public function world(): array
    {
        $released = DB::table('geo_countries')->pluck('released_at', 'code');
        $levels = DB::table('geo_country_levels')->where('active', '>', 0)->get(['country_code', 'level', 'active'])->groupBy('country_code');
        $held = DB::table('geo_release_countries')->where('state', CountryState::Held->value)->distinct()->pluck('country_code')->flip();

        return array_map(function (array $country) use ($released, $levels, $held): array {
            $code = $country['code'];
            $counts = ($levels[$code] ?? collect())->pluck('active', 'level')->map(static fn (mixed $many): int => (int) $many)->except(PlaceLevel::Country->value)->all();

            return [
                'code' => $code, 'name' => $country['name'], 'released_at' => $released[$code] ?? null,
                'is_old' => isset($released[$code]) && now()->subMonths(self::FRESH_MONTHS)->greaterThan($released[$code]),
                'levels' => $counts, 'places' => array_sum($counts), 'lacks' => $this->lacks($code, $counts), 'held' => isset($held[$code]),
            ];
        }, $this->countries->countries());
    }

    /** @return list<array<string, mixed>> the levels of one country in their order, each with its figures and what is known of the number of all */
    public function country(string $country): array
    {
        $this->figures->renew($country);
        $rows = DB::table('geo_country_levels')->where('country_code', $country)->get()->keyBy('level');
        $template = array_column($this->forms->template($country)['levels'], null, 'code');

        $levels = [];
        foreach (PlaceLevel::codes() as $code) {
            $row = $rows->get($code);
            $about = $template[$code] ?? null;
            if ($code === PlaceLevel::Country->value || ($row === null && ($about === null || ($about['use'] ?? 'hidden') === 'hidden'))) {
                continue;
            }
            $known = isset($about['known_count'], $about['known_from']) ? (int) $about['known_count'] : null;
            $levels[] = ['code' => $code, 'names' => $about['names'] ?? null, 'use' => $about['use'] ?? 'hidden', 'known' => $known, 'known_from' => $known === null ? null : $about['known_from']] + (array) ($row ?? []) + ['active' => 0];
        }

        return $levels;
    }

    /** @return list<string> the countries that were never brought in, and those that lack a level their template names and were last brought in long ago: the same file again would say the same */
    public function lacking(): array
    {
        return array_values(array_map(static fn (array $country): string => $country['code'], array_filter($this->world(), static fn (array $country): bool => $country['released_at'] === null || ($country['lacks'] !== [] && $country['is_old']))));
    }

    /** @return list<string> the countries the shop sells in, first in every list of this directory */
    public function near(): array
    {
        return StorefrontCountry::served();
    }

    /** @return Collection<int, object> the releases of a country with their source, the newest first */
    public function releasesOf(string $country): Collection
    {
        return DB::table('geo_release_countries as c')->join('geo_releases as r', 'r.id', '=', 'c.release_id')->leftJoin('geo_sources as s', 's.code', '=', 'r.source_code')
            ->where('c.country_code', $country)->orderByDesc('c.id')->limit(20)
            ->get(['c.release_id', 'c.state', 'c.counts', 'c.problem', 'c.previous_id', 'c.published_at', 'c.approved_by', 'c.updated_at', 'r.version', 'r.kind', 'r.source_code', 'r.file', 'r.fingerprint', 'r.manifest', 's.name as source', 's.licence', 's.licence_url', 's.url', 's.attribution']);
    }

    /** @return Collection<string, Collection<int, object>> the first rows that were set apart, by what was wrong with them */
    public function problemsOf(int $releaseId, string $country): Collection
    {
        return DB::table('geo_release_problems')->where('release_id', $releaseId)->where('country_code', $country)->orderBy('id')->limit(1000)->get(['problem', 'ref', 'detail'])->groupBy('problem')
            ->map(static fn (Collection $rows): Collection => $rows->take(20));
    }

    /**
     * @param array<string, int> $counts
     * @return list<string>
     */
    private function lacks(string $country, array $counts): array
    {
        $template = $this->forms->template($country);
        if (!$template['is_its_own']) {
            return [];
        }

        return array_values(array_column(array_filter($template['levels'], static fn (array $level): bool => in_array($level['use'] ?? 'hidden', ['required', 'optional'], true) && !($level['does_not_exist'] ?? false)
            && $level['code'] !== PlaceLevel::Country->value && !isset($counts[$level['code']])), 'code'));
    }
}
