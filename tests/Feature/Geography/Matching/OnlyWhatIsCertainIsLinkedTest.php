<?php

namespace Tests\Feature\Geography\Matching;

use App\Models\CarrierPlaceQuestion;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\Geography\Matching\LinkChecks;
use App\Services\Geography\Matching\PlaceNames;
use Illuminate\Support\Facades\DB;

/** What links by itself, what becomes one question, and what holds a link that stood. */
class OnlyWhatIsCertainIsLinkedTest extends CarrierPlacesTestCase
{
    public function test_two_numbers_of_riyadh_are_a_question_and_no_link(): void
    {
        $this->aListWithRegions([ScriptedCarrier::city('36189', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('230194', 'الرياض', 'Riyadh', '1')]);
        $this->anAddressIn('riyadh');
        $scope = $this->scope();
        $this->read($scope);

        $this->assertNull($this->linkOf($scope, 'riyadh'));
        $question = CarrierPlaceQuestion::query()->sole();
        $this->assertSame([$this->ids['riyadh'], CarrierPlaceQuestion::AMBIGUOUS], [$question->place_id, $question->reason]);
    }

    public function test_the_rival_on_the_last_page_is_found(): void
    {
        $filler = array_map(static fn (int $n): array => ScriptedCarrier::city((string) $n, "اسم {$n}", "Name {$n}", '2'), range(100, 1400));
        $this->aListWithRegions([ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('2', 'جدة', 'Jeddah', '2'), ...$filler, ScriptedCarrier::city('9999', 'مدينة الرياض', 'Riyadh City', '1')]);
        $this->carrier->pageSize = 100;
        $scope = $this->scope();
        $this->assertSame('full', $this->read($scope)->verdict);

        $this->assertNull($this->linkOf($scope, 'riyadh'));
        $this->assertNotNull($this->linkOf($scope, 'jeddah'));
    }

    public function test_a_name_in_two_governorates_goes_by_its_linked_parent_only_where_it_is_the_only_one_of_the_list(): void
    {
        $this->aListWithRegions([ScriptedCarrier::city('1', 'الهفوف', 'Al Hofuf', '3'), ScriptedCarrier::city('2', 'الهفوف', 'Al Hafuf', '1')]);
        $this->anAddressIn('hafuf_eas');
        $scope = $this->scope();
        $this->read($scope);

        // Two of ours and two of theirs, each under another parent: a person sees both and confirms.
        $this->assertNull($this->linkOf($scope, 'hafuf_eas'));
        $this->assertSame(1, CarrierPlaceQuestion::query()->open()->count());

        $this->aListWithRegions([ScriptedCarrier::city('1', 'الهفوف', 'Al Hofuf', '3')]);
        $other = $this->scope(environment: 'test');
        $this->read($other);
        $this->assertNotNull($this->linkOf($other, 'hafuf_eas'));
        $this->assertNull($this->linkOf($other, 'hafuf_ruh'), 'the one under another parent is not meant');
    }

    public function test_an_article_a_transliteration_or_a_likeness_links_nothing_alone(): void
    {
        $this->aListWithRegions([
            ScriptedCarrier::city('1', 'رياض', 'Ar Riyadh', '1'),
            ScriptedCarrier::city('2', 'جده الجديدة', 'New Jeddah', '2'),
            ScriptedCarrier::city('3', 'طايف', 'Taif', '2'),
        ]);
        $scope = $this->scope();
        $this->read($scope);

        $this->assertSame([], ProviderCityMapping::query()->where('provider', $scope->listKey())->where('level', 'city')->where('status', 'approved')->pluck('address_city_id')->all());
    }

    public function test_marks_hamza_digits_case_and_dashes_are_one_writing_and_words_are_kept(): void
    {
        $this->assertSame(PlaceNames::exact('الرِّيـاض'), PlaceNames::exact(' الرياض '));
        $this->assertSame(PlaceNames::exact('أم سليم ١'), PlaceNames::exact('ام سليم 1'));
        $this->assertSame(PlaceNames::exact('AL-Khobar'), PlaceNames::exact('al khobar'));
        $this->assertNotSame(PlaceNames::exact('الرحاب'), PlaceNames::exact('الرحاب الجديدة'));
        $this->assertNotSame(PlaceNames::exact('الرياض'), PlaceNames::exact('رياض'));
        $this->assertNotSame(PlaceNames::exact('النسيم 1'), PlaceNames::exact('النسيم 2'));
        $this->assertNotSame(PlaceNames::exact('شمال جدة'), PlaceNames::exact('جنوب جدة'));
    }

    public function test_a_parent_that_disagrees_or_is_unknown_links_nothing(): void
    {
        $this->aListWithRegions([ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '2'), ScriptedCarrier::city('2', 'جدة', 'Jeddah'), ScriptedCarrier::city('3', 'الدمام', 'Dammam', '77')]);
        $scope = $this->scope();
        $this->read($scope);

        foreach (['riyadh', 'jeddah', 'dammam'] as $handle) {
            $this->assertNull($this->linkOf($scope, $handle), $handle);
        }
    }

    public function test_a_carrier_without_numbers_is_linked_by_name_and_state_and_is_sent_what_it_wrote(): void
    {
        $this->carrier->places = ['city' => [
            ['id' => null, 'name' => 'Riyadh', 'names' => ['ar' => 'الرياض'], 'parent' => 'Riyadh', 'fields' => ['city' => 'Riyadh', 'state' => 'Riyadh Province']],
            ['id' => null, 'name' => 'Jeddah', 'parent' => 'Makkah', 'fields' => ['city' => 'Jeddah', 'state' => 'Makkah']],
        ]];
        $scope = $this->scope();
        $this->assertSame('full', $this->read($scope)->verdict);

        $link = $this->linkOf($scope, 'riyadh');
        $row = ProviderCity::query()->where('provider', $scope->listKey())->where('external_id', $link->external_city_id)->sole();
        $this->assertNull($row->external_ref);
        $this->assertSame(['city' => 'Riyadh', 'state' => 'Riyadh Province'], $row->fields);
    }

    public function test_an_official_conversion_comes_before_the_name(): void
    {
        $this->aListWithRegions([
            ScriptedCarrier::city('1', 'العاصمة', 'The Capital', '1', ['our_place_id' => $this->ids['riyadh']]),
            ScriptedCarrier::city('2', 'الرياض', 'Riyadh', '1'),
        ]);
        $scope = $this->scope();
        $this->read($scope);

        $this->assertSame('official_conversion', $this->linkOf($scope, 'riyadh')->rule_name);
        $this->assertSame($this->row($scope, '1')->external_id, $this->linkOf($scope, 'riyadh')->external_city_id);
    }

    public function test_two_of_ours_that_mean_one_of_theirs_are_not_linked(): void
    {
        $this->aListWithRegions([ScriptedCarrier::city('1', 'أم سليم', 'Umm Sulaym', '1')]);
        $scope = $this->scope();
        $this->read($scope);

        $this->assertSame(0, ProviderCityMapping::query()->where('provider', $scope->listKey())->where('level', 'city')->where('status', 'approved')->count());
    }

    /** @return array<string, array{0: callable(): array<int, array<string, mixed>>, 1: string}> */
    public static function whatHoldsALink(): array
    {
        $rest = static fn (): array => [ScriptedCarrier::city('2', 'جدة', 'Jeddah', '2'), ScriptedCarrier::city('3', 'الخبر', 'Khobar', '3')];

        return [
            'another number for the name' => [static fn (): array => [ScriptedCarrier::city('50', 'الرياض', 'Riyadh', '1'), ...$rest()], LinkChecks::NEW_NUMBER],
            'the name is gone' => [static fn (): array => [ScriptedCarrier::city('51', 'الدرعية', 'Ad Diriyah', '1'), ...$rest()], LinkChecks::GONE],
            'the number stands for another place' => [static fn (): array => [ScriptedCarrier::city('1', 'الدرعية', 'Ad Diriyah', '1'), ...$rest()], LinkChecks::REUSED_NUMBER],
            'another parent' => [static fn (): array => [ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '2'), ...$rest()], LinkChecks::OTHER_PARENT],
            'it may not be chosen any more' => [static fn (): array => [ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '1', ['selectable' => false]), ...$rest()], LinkChecks::NOT_SELECTABLE],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('whatHoldsALink')]
    public function test_a_link_whose_place_changed_is_held_and_says_why_and_never_comes_back_by_itself(callable $later, string $reason): void
    {
        $first = [ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('2', 'جدة', 'Jeddah', '2'), ScriptedCarrier::city('3', 'الخبر', 'Khobar', '3')];
        $this->aListWithRegions($first);
        $this->anAddressIn('riyadh');
        $scope = $this->scope();
        $this->read($scope);
        $link = $this->linkOf($scope, 'riyadh');

        $this->aListWithRegions($later());
        $this->assertSame('full', $this->read($scope)->verdict);
        $link->refresh();
        $this->assertSame(['held', $reason, null], [$link->status->value, $link->held_reason, $link->approved_slot]);
        $this->assertSame(CarrierPlaceQuestion::HELD, CarrierPlaceQuestion::query()->open()->where('place_id', $this->ids['riyadh'])->sole()->reason);
        $this->assertNotNull($this->linkOf($scope, 'jeddah'), 'the others stand');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'provider_city_mapping.held')->count());

        $this->aListWithRegions($first);
        $this->read($scope);
        $this->assertSame('held', $link->refresh()->status->value);
        $this->assertNull($this->linkOf($scope, 'riyadh'));
    }

    public function test_another_account_behind_the_number_holds_every_link(): void
    {
        $this->aListWithRegions([ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '1')]);
        $scope = $this->scope();
        $this->read($scope);

        $this->account(settings: ['merchant_id' => 'M-2']);
        $this->read($scope);
        $this->assertSame(0, ProviderCityMapping::query()->where('provider', $scope->listKey())->where('status', 'approved')->count());
        $this->assertSame([LinkChecks::OTHER_ACCOUNT], ProviderCityMapping::query()->where('status', 'held')->distinct()->pluck('held_reason')->all());
    }

    public function test_two_accounts_two_environments_and_two_countries_share_neither_list_nor_link(): void
    {
        $this->aListWithRegions([ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '1')]);
        $one = $this->scope();
        $two = $this->scope(accountId: $this->account(country: 'KW'));
        $test = $this->scope(environment: 'test');
        $kuwait = $this->scope(country: 'KW');
        $this->read($one);

        $this->assertNotNull($this->linkOf($one, 'riyadh'));
        foreach ([$two, $test, $kuwait] as $other) {
            $this->assertSame(0, ProviderCity::query()->where('provider', $other->listKey())->count());
            $this->assertNull($this->linkOf($other, 'riyadh'));
        }
        $this->read($kuwait);
        $this->assertSame(0, ProviderCityMapping::query()->where('provider', $kuwait->listKey())->where('status', 'approved')->count(), 'a Saudi city is never linked in the scope of Kuwait');
    }

    public function test_a_carrier_that_is_taken_off_and_put_back_keeps_its_links(): void
    {
        $this->aListWithRegions([ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '1')]);
        $scope = $this->scope();
        $this->read($scope);
        app(\App\Services\Geography\Matching\CarrierScopes::class)->close($scope);
        $this->assertNull($this->read($scope));

        $again = $this->scope();
        $this->assertSame($scope->id, $again->id);
        $this->assertNotNull($this->linkOf($again, 'riyadh'));
    }

    public function test_only_what_is_needed_becomes_a_question_and_only_once(): void
    {
        $this->aListWithRegions([ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '1')]);
        $this->anAddressIn('taif');
        $this->anAddressIn('taif');
        $scope = $this->scope();
        $this->read($scope);
        $this->read($scope);

        $question = CarrierPlaceQuestion::query()->sole();
        $this->assertSame([$this->ids['taif'], CarrierPlaceQuestion::MISSING], [$question->place_id, $question->reason]);

        DB::table('shipping_addresses')->delete();
        $this->read($scope);
        $this->assertNotNull($question->refresh()->answered_at);
    }
}
