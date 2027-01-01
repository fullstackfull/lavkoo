<?php

namespace Tests\Feature\Geography\Directory;

use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceNameKind;
use App\Enums\Geography\PlaceStatus;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Editing\EditRefusedException;
use App\Services\Geography\Editing\PlaceEditor;
use Illuminate\Support\Facades\DB;

class APersonEditsAPlaceTest extends DirectoryTestCase
{
    private const BY = 7;

    private PlaceEditor $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inventAWorld();
        app()->setLocale('en');
        $this->editor = app(PlaceEditor::class);
    }

    public function test_a_place_is_renamed_and_still_found_by_what_it_was_called(): void
    {
        $this->editor->rename($this->places['village'], 'Green  Ramla ', self::BY);

        $this->assertSame('Green Ramla', DB::table('geo_places')->where('id', $this->places['village'])->value('name'));
        $this->assertSame([$this->places['village']], $this->found('Green Ramla'));
        $this->assertSame([$this->places['village']], $this->found('Umm Ramla'));
        $change = DB::table('geo_place_changes')->where('place_id', $this->places['village'])->first();
        $this->assertSame([self::BY, 'renamed', ['name' => 'Umm Ramla']], [(int) $change->admin_id, $change->action, json_decode($change->before, true)]);
    }

    public function test_a_translation_takes_the_place_of_the_one_before_it_and_a_wrong_name_is_refused(): void
    {
        $village = $this->places['village'];
        $this->editor->addName($village, 'ar', 'أم الرمل', PlaceNameKind::Translation, self::BY);
        $this->editor->addName($village, 'ar', 'أم الرمال', PlaceNameKind::Translation, self::BY);
        app()->setLocale('sa');
        $this->assertSame('أم الرمال', app(FindsPlaces::class)->find('XA', $village)->name);
        $this->assertSame([], $this->found('أم الرمل'));

        $wrong = DB::table('geo_place_names')->where('place_id', $village)->where('name', 'أم رملة')->value('id');
        $this->editor->refuseName($village, $wrong, self::BY);
        $this->assertSame([], $this->found('أم رملة'));
        $this->assertSame(1, DB::table('geo_place_names')->where('id', $wrong)->where('is_refused', true)->count());
        $this->refused('this_name_is_not_there_any_more', fn () => $this->editor->refuseName($village, $wrong, self::BY));
        $this->refused('this_is_not_the_code_of_a_language', fn () => $this->editor->addName($village, 'عربي', 'x', PlaceNameKind::Translation, self::BY));
    }

    public function test_what_lies_under_a_place_goes_with_it_when_it_is_moved(): void
    {
        $capital = $this->places['capital'];
        $this->refused('look_at_what_hangs_on_this_place_first', fn () => $this->editor->move($capital, $this->places['south'], self::BY, 'wrong side'));

        $effect = $this->editor->effect($capital);
        $this->assertSame(2, $effect->under);
        $this->editor->move($capital, $this->places['south'], self::BY, 'wrong side', $effect->mark());

        $this->assertSame([$this->places['XA'], $this->places['south'], $capital], array_column(app(FindsPlaces::class)->find('XA', $this->places['district-one'])->path, 'id'));
        $this->assertTreeIsTrue();
    }

    public function test_a_place_lies_under_a_larger_one_of_its_own_country_and_never_under_itself(): void
    {
        $this->refused('the_place_above_is_active_and_in_the_same_country', fn () => $this->editor->move($this->places['village'], $this->places['XB'], self::BY, null));
        $this->refused('a_place_lies_under_a_larger_one', fn () => $this->editor->move($this->places['north'], $this->places['village'], self::BY, null));
        $this->refused('a_place_lies_under_a_larger_one', fn () => $this->editor->move($this->places['north'], $this->places['south'], self::BY, null));
        $this->refused('a_place_cannot_lie_under_itself', fn () => $this->editor->move($this->places['village'], $this->places['village'], self::BY, null));
        $this->refused('the_place_above_is_active_and_in_the_same_country', fn () => $this->editor->move($this->places['village'], $this->places['held'], self::BY, null));
    }

    public function test_two_places_become_one_and_two_again(): void
    {
        $from = $this->places['capital'];
        $into = $this->places['harbour-south'];
        DB::table('geo_legacy_places')->insert(['kind' => 'city', 'legacy_id' => 5, 'place_id' => $from, 'found_by' => 'person']);
        DB::table('geo_postcodes')->insert(['id' => 1, 'country_code' => 'XA', 'code' => '1001', 'code_key' => '1001']);
        DB::table('geo_place_postcodes')->insert(['place_id' => $from, 'postcode_id' => 1]);
        $before = $this->standing();

        $effect = $this->editor->effect($from);
        $this->assertSame([2, 1, ['regions_and_cities_of_the_older_list' => 1]], [$effect->under, $effect->postcodes, $effect->uses]);
        $this->editor->merge($from, $into, self::BY, 'the same town', '2026-06-01', $effect->mark());

        $merged = app(FindsPlaces::class)->find('XA', $from);
        $this->assertSame(['merged', $into], [$merged->status, $merged->mergedIntoId]);
        $this->assertSame([$into], $this->found('Madar City'));
        $this->assertSame($into, app(FindsPlaces::class)->find('XA', $this->places['district-two'])->parentId);
        $this->assertSame(1, DB::table('geo_place_postcodes')->where('place_id', $into)->count());
        $this->assertSame($from, (int) DB::table('geo_legacy_places')->value('place_id'), 'Who kept the number goes on with it and is led on.');
        $this->assertTreeIsTrue();
        $this->refused('merge_into_another_active_place_of_the_same_country', fn () => $this->editor->merge($this->places['village'], $from, self::BY, 'x'));

        $this->editor->bringBack($from, self::BY, 'they are two');
        $this->assertSame($before, $this->standing());
        $this->assertTreeIsTrue();
        $this->assertSame([$from], $this->found('Madar City'));
    }

    public function test_a_merge_leads_on_what_was_merged_before(): void
    {
        $this->editor->merge($this->places['village'], $this->places['old-harbour'], self::BY, 'one');
        $this->assertSame($this->places['old-harbour'], app(FindsPlaces::class)->find('XA', $this->places['merged'])->mergedIntoId);
    }

    public function test_a_place_is_divided(): void
    {
        $capital = $this->places['capital'];
        $seen = $this->editor->effect($capital)->mark();
        $this->refused('what_goes_along_lies_under_the_place', fn () => $this->editor->split($capital, 'New Madar', [], [$this->places['village']], self::BY, 'grew', $seen));
        $new = $this->editor->split($capital, 'New Madar', ['ar' => 'المدار الجديدة'], [$this->places['district-two']], self::BY, 'grew', $seen);

        $this->assertSame([$new], $this->found('المدار الجديدة'));
        $this->assertSame($new, app(FindsPlaces::class)->find('XA', $this->places['district-two'])->parentId);
        $this->assertSame($capital, app(FindsPlaces::class)->find('XA', $this->places['district-one'])->parentId);
        $this->assertTreeIsTrue();
    }

    public function test_a_place_is_put_away_and_brought_back(): void
    {
        $village = $this->places['village'];
        $this->editor->putAway($village, PlaceStatus::Historic, self::BY, 'nobody lives there');
        $this->assertSame([], $this->found('Umm Ramla'));
        $this->assertSame('historic', app(FindsPlaces::class)->find('XA', $village)->status);
        $this->editor->bringBack($village, self::BY);
        $this->assertSame([$village], $this->found('Umm Ramla'));
        $this->refused('this_place_cannot_be_put_away', fn () => $this->editor->putAway($this->places['XA'], PlaceStatus::Held, self::BY, 'x'));
    }

    public function test_a_level_and_a_choice_of_a_person(): void
    {
        $this->editor->setLevel($this->places['centre'], PlaceLevel::Second, true, self::BY);
        $this->assertSame([$this->places['centre']], $this->found('Upper Centre'));
        $this->assertSame('choice,level', DB::table('geo_places')->where('id', $this->places['centre'])->value('kept'));
        $this->refused('a_country_stays_a_country', fn () => $this->editor->setLevel($this->places['XA'], PlaceLevel::First, null, self::BY));
        $this->refused('this_point_is_not_on_the_earth', fn () => $this->editor->setPoint($this->places['centre'], 91, 0, self::BY));
    }

    private function refused(string $why, callable $change): void
    {
        try {
            $change();
            $this->fail("Not refused: {$why}");
        } catch (EditRefusedException $refusal) {
            $this->assertSame($why, $refusal->getMessage());
        }
    }

    /** @return list<int> */
    private function found(string $words): array
    {
        return array_column(app(FindsPlaces::class)->search(country: 'XA', text: $words)->places, 'id');
    }

    /** Every way down from the country is the way of the place above and that place, and a place says rightly whether others lie under it. */
    private function assertTreeIsTrue(): void
    {
        $places = DB::table('geo_places')->get()->keyBy('id');
        $parents = $places->where('status', 'active')->pluck('parent_id')->filter()->flip();
        foreach ($places as $place) {
            $this->assertSame($place->parent_id === null ? '/' : $places[$place->parent_id]->path . $place->parent_id . '/', $place->path, $place->name);
            $this->assertSame($parents->has($place->id), (bool) $place->has_children, $place->name);
        }
    }

    /** @return array<string, mixed> */
    private function standing(): array
    {
        return [
            'places' => DB::table('geo_places')->orderBy('id')->get(['id', 'parent_id', 'path', 'name', 'status', 'merged_into_id', 'merged_from', 'has_children'])->map(static fn (object $row): array => (array) $row)->all(),
            'names' => DB::table('geo_place_names')->orderBy('id')->pluck('name', 'id')->all(),
            'keys' => DB::table('geo_place_keys')->orderBy('place_id')->orderBy('search_key')->get()->map(static fn (object $row): array => (array) $row)->all(),
            'codes' => DB::table('geo_place_postcodes')->orderBy('place_id')->get(['place_id', 'postcode_id'])->map(static fn (object $row): array => (array) $row)->all(),
        ];
    }
}
