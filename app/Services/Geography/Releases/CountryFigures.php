<?php

namespace App\Services\Geography\Releases;

use App\Enums\Geography\PlaceStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Counts a country once after it was published, so that no page counts millions of rows. */
final class CountryFigures
{
    public function count(string $country): void
    {
        $places = static fn (): Builder => DB::table('geo_places as p')->where('p.country_code', $country);
        $active = static fn (): Builder => $places()->where('p.status', PlaceStatus::Active->value);
        $state = static fn (PlaceStatus $status): string => "sum(case when p.status = '{$status->value}' then 1 else 0 end)";

        $levels = $places()->groupBy('p.level')->selectRaw(implode(', ', [
            'p.level', "{$state(PlaceStatus::Active)} as active", "{$state(PlaceStatus::Historic)} as historic", "{$state(PlaceStatus::Merged)} as merged", "{$state(PlaceStatus::Held)} as held",
            "sum(case when p.status = 'active' and p.is_selectable = 1 then 1 else 0 end) as selectable", "sum(case when p.status = 'active' and p.latitude is null then 1 else 0 end) as without_point",
            'sum(case when p.checked > 0 then 1 else 0 end) as checked',
        ]))->get()->keyBy('level');

        $of = static fn (Builder $found): array => $found->pluck('many', 'level')->all();
        $named = static fn (string $language): array => $of($active()->whereExists(static fn (Builder $name) => $name->selectRaw('1')->from('geo_place_names as n')->whereColumn('n.place_id', 'p.id')
            ->where('n.language', $language)->where('n.is_refused', false))->groupBy('p.level')->selectRaw('p.level, count(*) as many'));
        $arabic = $named('ar');
        $english = $named('en');
        $postcodes = $of($active()->whereExists(static fn (Builder $code) => $code->selectRaw('1')->from('geo_place_postcodes as c')->whereColumn('c.place_id', 'p.id'))->groupBy('p.level')->selectRaw('p.level, count(*) as many'));
        $twins = $of(DB::query()->fromSub($active()->groupBy('p.level', 'p.parent_id', 'p.name')->havingRaw('count(*) > 1')->selectRaw('p.level as level, count(*) as in_all'), 'twins')->groupBy('level')->selectRaw('level, sum(in_all) as many'));

        $now = now();
        $rows = $levels->map(static fn (object $row): array => ['country_code' => $country, 'counted_at' => $now] + (array) $row + [
            'with_arabic' => $arabic[$row->level] ?? 0, 'with_english' => $english[$row->level] ?? 0, 'with_postcode' => $postcodes[$row->level] ?? 0, 'of_one_name' => $twins[$row->level] ?? 0,
        ])->values()->all();
        DB::transaction(static function () use ($country, $rows): void {
            DB::table('geo_country_levels')->where('country_code', $country)->delete();
            DB::table('geo_country_levels')->insert($rows);
        });
    }

    /** A person changed a place of the country: its figures are counted again when the schedule next goes on, not while the page waits. */
    public function areOld(string $country): void
    {
        DB::table('geo_country_levels')->where('country_code', $country)->update(['counted_at' => null]);
    }

    public function someAreOld(): bool
    {
        return DB::table('geo_country_levels')->whereNull('counted_at')->exists();
    }

    public function renew(): void
    {
        DB::table('geo_country_levels')->whereNull('counted_at')->distinct()->pluck('country_code')->each(fn (string $country) => $this->count($country));
    }
}
