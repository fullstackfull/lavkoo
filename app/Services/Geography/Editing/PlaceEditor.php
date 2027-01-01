<?php

namespace App\Services\Geography\Editing;

use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceNameKind;
use App\Enums\Geography\PlaceStatus;
use App\Services\Geography\Directory\ChosenLevels;
use App\Services\Geography\Directory\KeptByAPerson;
use App\Services\Geography\Directory\PlaceNumbers;
use App\Services\Geography\Directory\PlaceText;
use App\Services\Geography\Directory\PlaceTree;
use App\Services\Geography\Directory\PlaceUses;
use App\Services\Geography\Directory\PlaceWriter;
use App\Services\Geography\Directory\SelectablePlaces;
use App\Services\Geography\Releases\CountryFigures;
use App\Services\Geography\Releases\Sources;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What a person changes in the directory. The number of a place never changes and no place is deleted; each change is written into the history of the place
 * with what stood before, and an import does not write over it.
 */
final class PlaceEditor
{
    private const LOCK_WAIT_TIMEOUT = 1205;

    public function __construct(
        private readonly PlaceWriter $writer,
        private readonly PlaceNumbers $numbers,
        private readonly PlaceTree $tree,
        private readonly PlaceUses $uses,
        private readonly ChosenLevels $chosen,
        private readonly Sources $sources,
        private readonly CountryFigures $figures,
        private readonly SelectablePlaces $selectable,
    ) {
    }

    public function effect(int $placeId): PlaceEffect
    {
        $place = $this->place($placeId);
        $below = DB::table('geo_places')->where('country_code', $place->country_code)->where('path', 'like', "{$place->path}{$placeId}/%");
        $uses = $this->uses->of([$placeId]);
        $count = 0;
        foreach ((clone $below)->orderBy('id')->select('id')->lazy(1000)->chunk(1000) as $some) {
            $ids = $some->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            $count += count($ids);
            foreach ($this->uses->of($ids) as $what => $many) {
                $uses[$what] = ($uses[$what] ?? 0) + $many;
            }
        }
        ksort($uses);

        return new PlaceEffect(
            under: $count,
            names: DB::table('geo_place_names')->where('place_id', $placeId)->where('is_refused', false)->count(),
            postcodes: DB::table('geo_place_postcodes')->where('place_id', $placeId)->count(),
            uses: $uses,
        );
    }

    public function add(string $country, int $parentId, PlaceLevel $level, string $name, array $names, int $by, ?string $reason = null): int
    {
        return $this->change($country, function () use ($country, $parentId, $level, $name, $names, $by, $reason): int {
            $parent = $this->parentFor($parentId, $country, $level);
            $name = $this->name($name);
            $id = $this->numbers->take(PlaceNumbers::PLACES);
            DB::table('geo_places')->insert([
                'id' => $id, 'country_code' => $country, 'parent_id' => $parentId, 'path' => "{$parent->path}{$parentId}/", 'level' => $level->value, 'name' => $name, 'status' => PlaceStatus::Active->value,
                'is_selectable' => $this->chosen->isChosen($country, $level->value), 'source_id' => $this->sources->number(Sources::SHOP), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($names as $language => $translated) {
                if (trim((string) $translated) !== '') {
                    $this->insertName($id, (string) $language, $this->name($translated), PlaceNameKind::Translation, $by, isPreferred: true);
                }
            }
            $this->writer->rebuildKeys($id);
            $this->tree->noteChildren($parentId);
            $this->note($id, $country, 'added', [], ['name' => $name, 'level' => $level->value, 'parent_id' => $parentId], $by, $reason);

            return $id;
        });
    }

    public function rename(int $placeId, string $name, int $by): void
    {
        $this->with($placeId, function (object $place) use ($name, $by): void {
            $name = $this->name($name);
            if ($name === $place->name) {
                return;
            }
            $this->insertName((int) $place->id, '', $place->name, PlaceNameKind::Old, $by);
            $this->write($place, ['name' => $name], 'renamed', $by, null, KeptByAPerson::NAME);
        });
    }

    /** A translation, another name, or the name a place had before. One in a language that has one from a person already takes its place. */
    public function addName(int $placeId, string $language, string $name, PlaceNameKind $kind, int $by): void
    {
        $this->with($placeId, function (object $place) use ($language, $name, $kind, $by): void {
            $name = $this->name($name);
            $language = strtolower(trim($language));
            if ($language !== '' && preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $language) !== 1) {
                throw new EditRefusedException('this_is_not_the_code_of_a_language');
            }
            $standing = DB::table('geo_place_names')->where('place_id', $place->id)->where('language', $language)->whereNotNull('written_by');
            $isTheName = in_array($kind, [PlaceNameKind::Original, PlaceNameKind::Translation], true) && $language !== '';
            $before = $isTheName ? (clone $standing)->whereIn('kind', [PlaceNameKind::Original->value, PlaceNameKind::Translation->value])->first() : (clone $standing)->where('name', $name)->first();
            if ($before !== null && $before->name === $name && !$before->is_refused) {
                return;
            }
            if ($before !== null) {
                DB::table('geo_place_names')->where('id', $before->id)->delete();
            }
            $this->insertName((int) $place->id, $language, $name, $kind, $by, isPreferred: $isTheName);
            $this->writer->rebuildKeys((int) $place->id);
            $this->note((int) $place->id, $place->country_code, 'name_added', $before === null ? [] : ['language' => $language, 'name' => $before->name], ['language' => $language, 'name' => $name, 'kind' => $kind->value], $by);
        });
    }

    /** A wrong name is refused and not deleted, so that the next release of the source does not bring it back. What a person wrote goes. */
    public function refuseName(int $placeId, int $nameId, int $by): void
    {
        $this->with($placeId, function (object $place) use ($nameId, $by): void {
            $row = DB::table('geo_place_names')->where('id', $nameId)->where('place_id', $place->id)->where('is_refused', false)->first();
            if ($row === null) {
                throw new EditRefusedException('this_name_is_not_there_any_more');
            }
            $row->written_by === null ? DB::table('geo_place_names')->where('id', $nameId)->update(['is_refused' => true]) : DB::table('geo_place_names')->where('id', $nameId)->delete();
            $this->writer->rebuildKeys((int) $place->id);
            $this->note((int) $place->id, $place->country_code, 'name_refused', ['language' => $row->language, 'name' => $row->name], [], $by);
        });
    }

    public function move(int $placeId, int $parentId, int $by, ?string $reason, ?string $seen = null): void
    {
        $this->with($placeId, function (object $place) use ($parentId, $by, $reason, $seen): void {
            $parent = $this->parentFor($parentId, $place->country_code, PlaceLevel::from($place->level));
            if ($parentId === (int) $place->id || str_starts_with("{$parent->path}{$parentId}/", "{$place->path}{$place->id}/")) {
                throw new EditRefusedException('a_place_cannot_lie_under_itself');
            }
            if ($parentId === (int) $place->parent_id) {
                return;
            }
            $this->asSeen((int) $place->id, $seen);
            $this->write($place, ['parent_id' => $parentId, 'path' => "{$parent->path}{$parentId}/"], 'moved', $by, $reason, KeptByAPerson::PARENT);
        });
    }

    /** @param bool|null $isSelectable null leaves it to the template of the country */
    public function setLevel(int $placeId, PlaceLevel $level, ?bool $isSelectable, int $by, ?string $reason = null): void
    {
        $this->with($placeId, function (object $place) use ($level, $isSelectable, $by, $reason): void {
            if ($place->level === PlaceLevel::Country->value || $level === PlaceLevel::Country) {
                throw new EditRefusedException('a_country_stays_a_country');
            }
            $this->parentFor((int) $place->parent_id, $place->country_code, $level);
            $this->write($place, ['level' => $level->value, 'is_selectable' => $isSelectable ?? $this->chosen->isChosen($place->country_code, $level->value)], 'level_changed', $by, $reason, ...($isSelectable === null ? [KeptByAPerson::LEVEL] : [KeptByAPerson::LEVEL, KeptByAPerson::CHOICE]));
        });
    }

    public function setPoint(int $placeId, float $latitude, float $longitude, int $by): void
    {
        if (abs($latitude) > 90 || abs($longitude) > 180) {
            throw new EditRefusedException('this_point_is_not_on_the_earth');
        }
        $this->with($placeId, fn (object $place) => $this->write(
            $place, ['latitude' => $latitude, 'longitude' => $longitude, 'coordinates_source_id' => $this->sources->number(Sources::SHOP)], 'point_changed', $by, null, KeptByAPerson::POINT,
        ));
    }

    /**
     * Two places that are one: the first leads to the second from a day on, and what kept its number goes on finding it. What lay under it and its postcodes go
     * along, and its names find the second.
     */
    public function merge(int $placeId, int $intoId, int $by, string $reason, ?string $from = null, ?string $seen = null): void
    {
        $this->with($placeId, function (object $place) use ($intoId, $by, $reason, $from, $seen): void {
            $into = $this->place($intoId, isLocked: true);
            if ($intoId === (int) $place->id || $into->country_code !== $place->country_code || $into->status !== PlaceStatus::Active->value) {
                throw new EditRefusedException('merge_into_another_active_place_of_the_same_country');
            }
            if ($place->status === PlaceStatus::Merged->value || $place->level === PlaceLevel::Country->value || str_starts_with($into->path, "{$place->path}{$place->id}/")) {
                throw new EditRefusedException('this_place_cannot_be_merged_there');
            }
            $day = $from === null ? now()->toDateString() : Carbon::parse($from)->toDateString();
            if ($day > now()->toDateString()) {
                throw new EditRefusedException('the_day_of_a_merge_is_not_in_the_future');
            }
            $this->asSeen((int) $place->id, $seen);

            $children = DB::table('geo_places')->where('parent_id', $place->id)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            foreach (array_chunk($children, 500) as $some) {
                DB::table('geo_places')->whereIn('id', $some)->update(['parent_id' => $intoId, 'path' => "{$into->path}{$intoId}/", 'updated_at' => now()]);
            }
            foreach ($children as $childId) {
                $this->keep($childId, KeptByAPerson::PARENT);
                $this->tree->carryAlong($childId, $place->country_code, "{$place->path}{$place->id}/", "{$into->path}{$intoId}/");
            }
            $names = $this->lendNames((int) $place->id, $place->name, $intoId, $by);
            $codes = DB::table('geo_place_postcodes')->where('place_id', $place->id)->whereNotIn('postcode_id', DB::table('geo_place_postcodes')->where('place_id', $intoId)->select('postcode_id'))->get();
            $this->writer->insert('geo_place_postcodes', $codes->map(static fn (object $link): array => ['place_id' => $intoId, 'found_by' => 'merge'] + (array) $link)->all(), skipWhatIsThere: true);
            $forwarded = DB::table('geo_places')->where('merged_into_id', $place->id)->pluck('id')->all();
            DB::table('geo_places')->whereIn('id', $forwarded)->update(['merged_into_id' => $intoId]);

            $this->write(
                $place, ['status' => PlaceStatus::Merged->value, 'status_reason' => null, 'merged_into_id' => $intoId, 'merged_from' => $day], 'merged', $by, $reason, KeptByAPerson::STATUS,
                more: ['children' => $children, 'names' => $names, 'postcodes' => $codes->pluck('postcode_id')->all(), 'forwarded' => $forwarded],
            );
            $this->writer->rebuildKeys($intoId);
            $this->tree->noteChildren((int) $place->id, $intoId);
            $this->note($intoId, $place->country_code, 'took_in', [], ['merged' => (int) $place->id, 'name' => $place->name], $by, $reason);
        });
    }

    /**
     * One place that is two: a new one beside it, which takes what lies under the old one and is named here. What keeps the number of the old place stays with it.
     *
     * @param list<int> $childIds
     */
    public function split(int $placeId, string $name, array $names, array $childIds, int $by, string $reason, ?string $seen = null): int
    {
        return $this->with($placeId, function (object $place) use ($name, $names, $childIds, $by, $reason, $seen): int {
            if ($place->level === PlaceLevel::Country->value || $place->status !== PlaceStatus::Active->value) {
                throw new EditRefusedException('only_an_active_place_can_be_divided');
            }
            $children = DB::table('geo_places')->where('parent_id', $place->id)->whereIn('id', $childIds)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            if (count($children) !== count(array_unique($childIds))) {
                throw new EditRefusedException('what_goes_along_lies_under_the_place');
            }
            $this->asSeen((int) $place->id, $seen);
            $newId = $this->add($place->country_code, (int) $place->parent_id, PlaceLevel::from($place->level), $name, $names, $by, $reason);
            foreach ($children as $childId) {
                DB::table('geo_places')->where('id', $childId)->update(['parent_id' => $newId, 'path' => "{$place->path}{$newId}/", 'updated_at' => now()]);
                $this->keep($childId, KeptByAPerson::PARENT);
                $this->tree->carryAlong($childId, $place->country_code, "{$place->path}{$place->id}/", "{$place->path}{$newId}/");
            }
            $this->tree->noteChildren((int) $place->id, $newId);
            $this->note((int) $place->id, $place->country_code, 'divided', [], ['new' => $newId, 'children' => $children], $by, $reason);

            return $newId;
        });
    }

    public function putAway(int $placeId, PlaceStatus $as, int $by, string $reason, ?string $seen = null): void
    {
        if (!in_array($as, [PlaceStatus::Held, PlaceStatus::Historic], true)) {
            throw new EditRefusedException('a_place_is_put_away_as_held_or_as_historic');
        }
        $this->with($placeId, function (object $place) use ($as, $by, $reason, $seen): void {
            if ($place->level === PlaceLevel::Country->value || $place->status === PlaceStatus::Merged->value) {
                throw new EditRefusedException('this_place_cannot_be_put_away');
            }
            $this->asSeen((int) $place->id, $seen);
            $this->write($place, ['status' => $as->value, 'status_reason' => 'by_a_person'], 'put_away', $by, $reason, KeptByAPerson::STATUS);
            $this->tree->noteChildren((int) $place->parent_id);
        });
    }

    /** Brings back what was put away. What was merged gets back what went along with the merge, as far as nobody moved it on since. */
    public function bringBack(int $placeId, int $by, ?string $reason = null): void
    {
        $this->with($placeId, function (object $place) use ($by, $reason): void {
            if ($place->status === PlaceStatus::Active->value) {
                return;
            }
            $touched = [(int) $place->parent_id];
            if ($place->status === PlaceStatus::Merged->value) {
                $touched[] = (int) $place->id;
                $touched[] = $this->undoMerge($place);
            }
            $this->write($place, ['status' => PlaceStatus::Active->value, 'status_reason' => null, 'merged_into_id' => null, 'merged_from' => null], 'brought_back', $by, $reason, KeptByAPerson::STATUS);
            $this->tree->noteChildren(...array_filter($touched));
        });
    }

    /** Somebody looked at the place and its names and found them right. */
    public function confirm(int $placeId, int $by): void
    {
        $this->with($placeId, fn (object $place) => $this->write($place, ['checked' => 1], 'checked', $by, null));
    }

    private function undoMerge(object $place): int
    {
        $intoId = (int) $place->merged_into_id;
        $told = DB::table('geo_place_changes')->where('place_id', $place->id)->where('action', 'merged')->orderByDesc('id')->value('after');
        $went = json_decode((string) $told, true) ?? [];
        $into = $this->place($intoId, isLocked: true);
        foreach ($went['children'] ?? [] as $childId) {
            if (DB::table('geo_places')->where('id', $childId)->where('parent_id', $intoId)->update(['parent_id' => $place->id, 'path' => "{$place->path}{$place->id}/"]) === 1) {
                $this->tree->carryAlong($childId, $place->country_code, "{$into->path}{$intoId}/", "{$place->path}{$place->id}/");
            }
        }
        DB::table('geo_place_names')->where('place_id', $intoId)->whereIn('id', $went['names'] ?? [])->delete();
        DB::table('geo_place_postcodes')->where('place_id', $intoId)->where('found_by', 'merge')->whereIn('postcode_id', $went['postcodes'] ?? [])->delete();
        DB::table('geo_places')->whereIn('id', $went['forwarded'] ?? [])->where('merged_into_id', $intoId)->update(['merged_into_id' => $place->id]);
        $this->writer->rebuildKeys($intoId);

        return $intoId;
    }

    /** @return list<int> numbers of the names the other place has now */
    private function lendNames(int $fromId, string $name, int $intoId, int $by): array
    {
        $known = DB::table('geo_place_names')->where('place_id', $intoId)->pluck('name')->push(DB::table('geo_places')->where('id', $intoId)->value('name'))->flip();
        $lent = [];
        foreach (DB::table('geo_place_names')->where('place_id', $fromId)->where('is_refused', false)->pluck('name')->prepend($name)->unique() as $each) {
            if (!$known->has($each)) {
                $lent[] = $this->insertName($intoId, '', $each, PlaceNameKind::Common, $by);
            }
        }

        return $lent;
    }

    private function insertName(int $placeId, string $language, string $name, PlaceNameKind $kind, int $by, bool $isPreferred = false): int
    {
        return (int) DB::table('geo_place_names')->insertGetId([
            'place_id' => $placeId, 'language' => $language, 'name' => $name, 'kind' => $kind->value, 'is_preferred' => $isPreferred, 'source_id' => $this->sources->number(Sources::SHOP), 'written_by' => $by,
        ]);
    }

    /**
     * @param array<string, mixed> $columns
     * @param array<string, mixed> $more
     */
    private function write(object $place, array $columns, string $action, int $by, ?string $reason, string $kept = '', string $alsoKept = '', array $more = []): void
    {
        $changed = array_filter($columns, static fn (mixed $value, string $column): bool => $value !== $place->{$column}, ARRAY_FILTER_USE_BOTH);
        DB::table('geo_places')->where('id', $place->id)->update($changed + ['kept' => KeptByAPerson::with($place->kept, ...array_filter([$kept, $alsoKept])) ?: null, 'updated_at' => now()]);
        if (isset($changed['path'])) {
            $this->tree->carryAlong((int) $place->id, $place->country_code, $place->path, $changed['path']);
            $this->tree->noteChildren((int) $place->parent_id, (int) $columns['parent_id']);
        }
        $this->writer->rebuildKeys((int) $place->id);
        $told = array_diff_key($changed, ['path' => 1, 'coordinates_source_id' => 1]);
        $this->note((int) $place->id, $place->country_code, $action, array_intersect_key((array) $place, $told), $told + $more, $by, $reason);
    }

    private function keep(int $placeId, string $what): void
    {
        DB::table('geo_places')->where('id', $placeId)->update(['kept' => KeptByAPerson::with(DB::table('geo_places')->where('id', $placeId)->value('kept'), $what)]);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function note(int $placeId, string $country, string $action, array $before, array $after, int $by, ?string $reason = null): void
    {
        DB::table('geo_place_changes')->insert([
            'place_id' => $placeId, 'country_code' => $country, 'action' => $action, 'before' => json_encode($before, JSON_UNESCAPED_UNICODE), 'after' => json_encode($after, JSON_UNESCAPED_UNICODE),
            'reason' => $reason === null || trim($reason) === '' ? null : mb_substr(trim($reason), 0, 500), 'admin_id' => $by, 'created_at' => now(),
        ]);
        $this->figures->areOld($country);
    }

    private function asSeen(int $placeId, ?string $seen): void
    {
        $effect = $this->effect($placeId);
        if ($effect->isFelt() && !hash_equals($effect->mark(), (string) $seen)) {
            throw new EditRefusedException('look_at_what_hangs_on_this_place_first');
        }
    }

    private function parentFor(int $parentId, string $country, PlaceLevel $level): object
    {
        $parent = $this->place($parentId, isLocked: true);
        if ($parent->country_code !== $country || $parent->status !== PlaceStatus::Active->value) {
            throw new EditRefusedException('the_place_above_is_active_and_in_the_same_country');
        }
        $order = array_flip(PlaceLevel::codes());
        if ($level === PlaceLevel::Country || $order[$parent->level] > $order[$level->value] || ($parent->level === $level->value && !$level->isLivedIn())) {
            throw new EditRefusedException('a_place_lies_under_a_larger_one');
        }

        return $parent;
    }

    private function name(string $name): string
    {
        $name = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $name));
        if (PlaceText::key($name) === '' || mb_strlen($name) > 200) {
            throw new EditRefusedException('a_name_has_letters_and_at_most_200_of_them');
        }

        return $name;
    }

    private function place(int $placeId, bool $isLocked = false): object
    {
        return DB::table('geo_places')->where('id', $placeId)->when($isLocked, static fn ($query) => $query->lockForUpdate())->first() ?? throw new EditRefusedException('this_place_is_not_in_the_directory');
    }

    /**
     * @template T
     * @param callable(object): T $work
     * @return T
     */
    private function with(int $placeId, callable $work): mixed
    {
        return $this->change($this->place($placeId)->country_code, fn (): mixed => $work($this->place($placeId, isLocked: true)));
    }

    /**
     * Holds the row of the country, as a release does while it publishes, so that the two do not write over each other.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function change(string $country, callable $work): mixed
    {
        try {
            return DB::transaction(function () use ($country, $work): mixed {
                DB::table('geo_countries')->where('code', $country)->lockForUpdate()->first();
                $done = $work();
                if ($this->chosen->hasDivisions($country)) {
                    $this->selectable->settle($country);
                }

                return $done;
            });
        } catch (QueryException $fault) {
            throw ($fault->errorInfo[1] ?? null) === self::LOCK_WAIT_TIMEOUT ? new EditRefusedException('this_country_is_being_imported_try_again_later') : $fault;
        }
    }
}
