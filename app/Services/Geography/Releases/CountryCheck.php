<?php

namespace App\Services\Geography\Releases;

use App\Enums\Geography\PlaceStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Sets what was laid beside the directory against what stands in it: what is new, says something else, came back, or is no longer named. It changes no place. */
final class CountryCheck
{
    public const NEW = 'new';

    public const CHANGED = 'changed';

    public const SAME = 'same';

    /** @return array<string, int> */
    public function compare(string $country, int $sourceId, bool $isWhole, ReleaseProblems $problems): array
    {
        $staged = static fn (): Builder => DB::table('geo_staged_places')->where('country_code', $country);
        $known = static fn (): Builder => DB::table('geo_place_refs as r')->where('r.source_id', $sourceId)->where('r.country_code', $country)->where('r.record_type', 'place')
            ->whereColumn('r.ref', 'geo_staged_places.ref');

        $staged()->update(['place_id' => null, 'change' => self::NEW]);
        $isFirst = !DB::table('geo_place_refs as r')->join('geo_places as p', 'p.id', '=', 'r.place_id')->where('p.country_code', $country)->where('r.source_id', $sourceId)->exists();
        if (!$isFirst) {
            $staged()->update(['place_id' => $known()->selectRaw('min(r.place_id)')]);
            $staged()->whereNotNull('place_id')->update(['change' => self::CHANGED]);
            $staged()->whereNotNull('place_id')->whereExists($known()->selectRaw('1')->whereNull('r.missing_since')->whereColumn('r.fingerprint', 'geo_staged_places.fingerprint'))->update(['change' => self::SAME]);
        }
        $this->setApartWhatIsInAnotherCountry($country, $sourceId, $problems);

        $counts = $staged()->groupBy('change')->selectRaw('geo_staged_places.change as what, count(*) as many')->pluck('many', 'what')->map(static fn (mixed $number): int => (int) $number)->all();
        $counts += [self::NEW => 0, self::CHANGED => 0, self::SAME => 0];
        $counts['before'] = $isFirst ? 0 : DB::table('geo_places')->where('country_code', $country)->where('status', PlaceStatus::Active->value)->count();
        $counts['missing'] = $isFirst || !$isWhole ? 0 : $this->missing($country, $sourceId)->count();

        return $counts;
    }

    /** What this source named before and no longer does. Places that were put away already are not counted again. */
    public function missing(string $country, int $sourceId): Builder
    {
        return DB::table('geo_places as p')->where('p.country_code', $country)->where('p.source_id', $sourceId)
            ->join('geo_place_refs as r', static fn ($join) => $join->on('r.place_id', '=', 'p.id')->where('r.source_id', $sourceId)->where('r.country_code', $country)->where('r.record_type', 'place')->whereNull('r.missing_since'))
            ->whereNotExists(static fn (Builder $query) => $query->selectRaw('1')->from('geo_staged_places as s')->where('s.country_code', $country)->whereColumn('s.ref', 'r.ref'));
    }

    /** Why this country may not be published without a person, or null. @param array<string, int> $counts */
    public function reasonToHold(array $counts, int $rows): ?string
    {
        if ($rows === 0) {
            return 'empty';
        }
        $missing = $counts['missing'];

        return $missing > (int) config('geography.install.missing_at_least') && $missing > $counts['before'] * (float) config('geography.install.missing_part') ? 'many_missing' : null;
    }

    /** One number of a source is one place. While another country still has it, the row waits; it comes in by itself once that country's file no longer names it. */
    private function setApartWhatIsInAnotherCountry(string $country, int $sourceId, ReleaseProblems $problems): void
    {
        do {
            $elsewhere = DB::table('geo_staged_places as s')->where('s.country_code', $country)->where('s.change', self::NEW)
                ->join('geo_place_refs as r', static fn ($join) => $join->on('r.ref', '=', 's.ref')->where('r.source_id', $sourceId)->where('r.record_type', 'place')->where('r.country_code', '<>', $country)->whereNull('r.missing_since'))
                ->limit(1000)->get(['s.position', 's.ref', 'r.country_code']);
            foreach ($elsewhere as $row) {
                $problems->add('in_another_country', $row->ref, $row->country_code);
            }
            if ($elsewhere->isNotEmpty()) {
                DB::table('geo_staged_places')->where('country_code', $country)->whereIn('position', $elsewhere->pluck('position')->all())->delete();
            }
        } while ($elsewhere->isNotEmpty());
    }
}
