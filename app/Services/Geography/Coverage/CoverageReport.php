<?php

namespace App\Services\Geography\Coverage;

use App\Enums\Geography\PlaceLevel;
use Illuminate\Support\Facades\DB;

/** Writes what the directory holds of every country and level as a page somebody can read and keep. A percentage of a whole is there only where the whole is known. */
final class CoverageReport
{
    public function __construct(private readonly Coverage $coverage)
    {
    }

    public function write(): string
    {
        $world = array_values(array_filter($this->coverage->world(), static fn (array $country): bool => $country['released_at'] !== null));
        $standing = DB::table('geo_countries as c')->join('geo_releases as r', 'r.id', '=', 'c.release_id')->join('geo_sources as s', 's.code', '=', 'r.source_code')
            ->distinct()->get(['r.version', 'r.fingerprint', 's.name', 's.licence', 's.attribution']);
        $totals = DB::table('geo_country_levels')->where('level', '<>', PlaceLevel::Country->value)->groupBy('level')
            ->selectRaw('level, sum(active) as active, sum(historic) as historic, sum(held) as held, sum(without_point) as without_point, sum(with_arabic) as with_arabic, sum(with_english) as with_english, sum(with_postcode) as with_postcode, sum(checked) as checked')
            ->get()->keyBy('level');
        $postcodes = DB::table('geo_postcodes')->groupBy('country_code')->selectRaw('country_code, count(*) as many')->pluck('many', 'country_code');
        $levels = array_values(array_filter(PlaceLevel::codes(), static fn (string $level): bool => $totals->has($level)));

        return implode("\n", [
            '# What the directory of places holds',
            '',
            'Written by `geography:status --report` from the tables of one directory. The releases that stand in it:',
            '',
            ...$standing->map(static fn (object $release): string => "- `{$release->version}`, fingerprint `{$release->fingerprint}`, {$release->name}, {$release->licence}. {$release->attribution}"),
            '',
            'A file that came in whole is not a country that is covered whole. How many there are in truth is said only where somebody who decides or records it was read.',
            '',
            '## By level',
            '',
            ...$this->table(
                ['Level', 'Active', 'Of old', 'Held', 'Without a point', 'With an Arabic name', 'With an English name', 'With a postcode', 'Looked at by a person'],
                array_map(static fn (string $level): array => [$level, ...array_map(self::number(...), [
                    $totals[$level]->active, $totals[$level]->historic, $totals[$level]->held, $totals[$level]->without_point, $totals[$level]->with_arabic, $totals[$level]->with_english, $totals[$level]->with_postcode, $totals[$level]->checked,
                ])], $levels),
            ),
            '',
            '## Where the number of all is known',
            '',
            ...$this->table(['Country', 'Level', 'Here', 'Known', 'Read at'], $this->known($world)),
            '',
            '## By country',
            '',
            'Active places. "Lacks" names the levels the form of the country has and this directory does not.',
            '',
            ...$this->table(
                ['Country', ...$levels, 'Postcodes', 'Lacks'],
                array_map(static fn (array $country): array => [
                    "{$country['code']} {$country['name']}", ...array_map(static fn (string $level): string => isset($country['levels'][$level]) ? self::number($country['levels'][$level]) : '', $levels),
                    isset($postcodes[$country['code']]) ? self::number($postcodes[$country['code']]) : '', implode(' ', $country['lacks']),
                ], $world),
            ),
            '',
        ]);
    }

    /**
     * @param list<array<string, mixed>> $world
     * @return list<list<string>>
     */
    private function known(array $world): array
    {
        $rows = [];
        foreach ($world as $country) {
            foreach ($this->coverage->country($country['code']) as $level) {
                if ($level['known'] !== null) {
                    $rows[] = [$country['code'], $level['code'], self::number($level['active']), self::number($level['known']), "[{$level['known_from']['name']}]({$level['known_from']['url']}), {$level['known_from']['read_on']}"];
                }
            }
        }

        return $rows;
    }

    /**
     * @param list<string> $heads
     * @param list<list<string>> $rows
     * @return list<string>
     */
    private function table(array $heads, array $rows): array
    {
        $line = static fn (array $cells): string => '| ' . implode(' | ', array_map(static fn (string $cell): string => str_replace('|', '\|', $cell), $cells)) . ' |';

        return [$line($heads), '|---|' . str_repeat('--:|', count($heads) - 1), ...array_map($line, $rows)];
    }

    private static function number(mixed $many): string
    {
        return number_format((int) $many);
    }
}
