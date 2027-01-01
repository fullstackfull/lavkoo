<?php

namespace App\Services\Geography\Directory;

use App\Services\Geography\Editing\PlaceEditor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** All that the directory knows of one place, for the page a person changes it on. */
final class PlaceFile
{
    private const MOST_LINES = 50;

    public function __construct(private readonly PlaceReader $reader, private readonly PlaceEditor $editor)
    {
    }

    /** @return array<string, mixed>|null */
    public function of(int $placeId): ?array
    {
        $row = DB::table('geo_places')->where('id', $placeId)->first();
        if ($row === null) {
            return null;
        }
        $into = $row->merged_into_id === null ? null : DB::table('geo_places')->where('id', $row->merged_into_id)->first(['id', 'name']);

        return [
            'place' => $this->reader->places([$placeId], $row->country_code)[0],
            'row' => $row,
            'kept' => KeptByAPerson::read($row->kept),
            'into' => $into,
            'source' => $row->source_id === null ? null : DB::table('geo_sources')->where('id', $row->source_id)->first(),
            'names' => DB::table('geo_place_names as n')->leftJoin('geo_sources as s', 's.id', '=', 'n.source_id')->where('n.place_id', $placeId)->orderBy('n.is_refused')->orderByDesc('n.is_preferred')->orderBy('n.language')->orderBy('n.id')
                ->get(['n.id', 'n.language', 'n.name', 'n.kind', 'n.is_refused', 'n.written_by', 's.name as source'])->groupBy('language'),
            'refs' => DB::table('geo_place_refs as r')->join('geo_sources as s', 's.id', '=', 'r.source_id')->where('r.place_id', $placeId)->limit(self::MOST_LINES)->get(['r.ref', 'r.record_type', 'r.missing_since', 's.name as source']),
            'postcodes' => DB::table('geo_place_postcodes as l')->join('geo_postcodes as c', 'c.id', '=', 'l.postcode_id')->where('l.place_id', $placeId)->orderBy('c.code')->limit(self::MOST_LINES)->get(['c.code', 'c.is_prefix', 'l.found_by']),
            'changes' => $this->changes($placeId),
            'effect' => $this->editor->effect($placeId),
        ];
    }

    /** @return Collection<int, object> */
    private function changes(int $placeId): Collection
    {
        return DB::table('geo_place_changes as c')->leftJoin('admins as a', 'a.id', '=', 'c.admin_id')->leftJoin('geo_releases as r', 'r.id', '=', 'c.release_id')->where('c.place_id', $placeId)->orderByDesc('c.id')->limit(self::MOST_LINES)
            ->get(['c.action', 'c.before', 'c.after', 'c.reason', 'c.created_at', 'a.name as by', 'r.version']);
    }
}
