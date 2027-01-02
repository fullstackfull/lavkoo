<?php

namespace App\Services\Geography\Works;

use App\Enums\Geography\DirectoryWorkState;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The works a person sees: how far each is, and what it would change where it waits for them. */
final class WorksInThePanel
{
    private const SHOWN = 8;

    /** @return Collection<int, object> */
    public function latest(?string $country = null): Collection
    {
        $works = DB::table('geo_works as w')->leftJoin('admins as a', 'a.id', '=', 'w.asked_by')->leftJoin('geo_releases as r', 'r.id', '=', 'w.release_id')
            ->when($country !== null, static fn ($query) => $query->where('w.countries', 'like', "%\"{$country}\"%"))
            ->orderByRaw('case when w.state in (?, ?, ?, ?) then 0 else 1 end', [...DirectoryWorkState::open(), DirectoryWorkState::Looked->value])->orderByDesc('w.id')->limit(self::SHOWN)
            ->get(['w.*', 'a.name as asked_by_name', 'r.version']);
        $waiting = $works->where('state', DirectoryWorkState::Looked->value)->pluck('release_id')->filter()->all();
        $countries = $waiting === [] ? collect() : DB::table('geo_release_countries')->whereIn('release_id', $waiting)->whereIn('state', ['staged', 'held', 'failed'])->orderBy('country_code')->get(['release_id', 'country_code', 'state', 'counts', 'problem'])->groupBy('release_id');

        return $works->each(static function (object $work) use ($countries): void {
            $work->countries = json_decode($work->countries ?? '[]', true) ?? [];
            $work->about = json_decode($work->about ?? '[]', true) ?? [];
            $work->waiting = ($countries[$work->release_id] ?? collect())->map(static function (object $row): object {
                $row->counts = json_decode($row->counts ?? '[]', true) ?? [];

                return $row;
            });
        });
    }

    /** @return Collection<int, object> where the places come from, with the terms that have to be shown */
    public function sources(): Collection
    {
        return DB::table('geo_sources')->whereNotNull('attribution')->orderBy('id')->get(['name', 'url', 'licence', 'licence_url', 'attribution', 'terms_note']);
    }
}
