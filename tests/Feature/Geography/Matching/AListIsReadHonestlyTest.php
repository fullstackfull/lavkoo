<?php

namespace Tests\Feature\Geography\Matching;

use App\Models\CarrierPlaceArrival;
use App\Models\CarrierPlaceQuestion;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;

/** How the reading of a list ends, and that only a whole one links, marks as gone or asks. */
class AListIsReadHonestlyTest extends CarrierPlacesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->aListWithRegions([
            ScriptedCarrier::city('1', 'الرياض', 'Riyadh', '1'),
            ScriptedCarrier::city('2', 'جدة', 'Jeddah', '2'),
            ScriptedCarrier::city('3', 'الطائف', 'Taif', '2'),
            ScriptedCarrier::city('4', 'الدمام', 'Dammam', '3'),
        ]);
    }

    public function test_a_proven_list_is_whole_and_links_from_the_region_down(): void
    {
        $scope = $this->scope();
        $run = $this->read($scope);

        $this->assertSame(['full', 7, 7, 'proven_end'], [$run->verdict, $run->distinct_ids, $run->fetched, $run->request['evidence']]);
        $link = $this->linkOf($scope, 'riyadh');
        $this->assertSame('one_exact_name', $link->rule_name);
        $this->assertSame(2, $link->rule_version);
        $this->assertSame($run->id, $link->evidence['sync_run_id']);
        $this->assertSame((string) $this->row($scope, '1')->external_id, $link->external_city_id);
        $this->assertSame(3, ProviderCityMapping::query()->where('provider', $scope->listKey())->where('level', 'region')->count());
        $this->assertSame(0, CarrierPlaceArrival::query()->count(), 'what was kept aside is cleared');
    }

    public function test_the_numbers_of_two_levels_are_not_one_number(): void
    {
        $scope = $this->scope();
        $this->read($scope);

        $this->assertNotSame($this->row($scope, '1', 'region')->external_id, $this->row($scope, '1', 'city')->external_id);
    }

    public function test_a_list_cut_in_the_middle_links_nothing_and_takes_nothing_away(): void
    {
        $scope = $this->scope();
        $this->read($scope);
        $before = ProviderCity::query()->where('provider', $scope->listKey())->orderBy('id')->get()->toArray();

        $this->carrier->places['city'][0] = ScriptedCarrier::city('1', 'اسم آخر', 'Another name', '2');
        $this->carrier->places['city'][] = ScriptedCarrier::city('5', 'الخبر', 'Khobar', '3');
        $this->carrier->places['city'][] = ScriptedCarrier::city('6', 'الدرعية', 'Ad Diriyah', '1');
        $this->carrier->places['city'][] = ScriptedCarrier::city('7', 'الهفوف', 'Hofuf', '1');
        $this->carrier->breaksOnPage = 2;
        $run = $this->read($scope);

        $this->assertSame('stopped', $run->verdict);
        $this->assertSame('The answer was cut off.', $run->reason);
        $this->assertSame($before, ProviderCity::query()->where('provider', $scope->listKey())->orderBy('id')->get()->toArray(), 'not a row of the list in use is changed');
        $this->assertSame(0, CarrierPlaceQuestion::query()->open()->count());
        $this->assertSame(1, $scope->refresh()->failures);
        $this->assertTrue($scope->next_read_at->between(now()->addMinutes(50), now()->addMinutes(70)));
    }

    public function test_a_first_page_that_fails_is_a_failure_and_asks_about_no_place(): void
    {
        $this->carrier->breaksOnPage = 1;
        $this->anAddressIn('riyadh');
        $run = $this->read($this->scope());

        $this->assertSame('failed', $run->verdict);
        $this->assertSame(3, $this->carrier->asked, 'a page is tried three times');
        $this->assertSame(0, CarrierPlaceQuestion::query()->count());
    }

    public function test_a_page_that_fails_once_is_asked_for_again(): void
    {
        $this->carrier->breaksOnPage = 2;
        $this->carrier->breaksTimes = 1;

        $this->assertSame('full', $this->read($this->scope())->verdict);
    }

    public function test_a_page_that_comes_twice_proves_nothing(): void
    {
        $this->carrier->places = ['city' => array_map(static fn (int $n): array => ScriptedCarrier::city((string) $n, "اسم {$n}", "Name {$n}"), range(1, 9))];
        $this->carrier->repeatsPage = 2;
        $run = $this->read($this->scope());

        $this->assertSame('partial', $run->verdict);
        $this->assertStringStartsWith('list_page_came_twice', $run->reason);
        $this->assertSame(3, $run->repeated);
    }

    public function test_ten_places_out_of_a_server_that_honours_no_pages_are_not_a_whole_list_though_it_declares_ten(): void
    {
        $this->carrier->places = ['city' => array_map(static fn (int $n): array => ScriptedCarrier::city((string) $n, "اسم {$n}", "Name {$n}"), range(1, 20))];
        $this->carrier->pageSize = 10;
        $this->carrier->repeatsPage = 2;
        $this->carrier->totals = [1 => 10, 2 => 10];

        $this->assertSame('partial', $this->read($this->scope())->verdict);
    }

    public function test_a_total_that_changes_or_is_not_reached_is_not_a_whole_list(): void
    {
        $this->carrier->totals = [1 => 4, 2 => 5];
        $scope = $this->scope();
        $this->carrier->places = ['city' => $this->carrier->places['city']];
        $this->assertStringStartsWith('list_total_changed', $this->read($scope)->reason);

        $this->carrier->totals = [1 => 9, 2 => 9];
        $run = $this->read($scope);
        $this->assertSame(['partial', 9], [$run->verdict, $run->expected_total]);
        $this->assertStringStartsWith('list_total_not_reached', $run->reason);
    }

    public function test_an_end_nobody_confirms_is_not_the_end(): void
    {
        $this->carrier->provesTheEnd = false;
        $run = $this->read($this->scope());

        $this->assertSame('partial', $run->verdict);
        $this->assertStringStartsWith('list_end_not_confirmed', $run->reason);
        $this->assertSame(0, ProviderCityMapping::query()->where('status', 'approved')->count());
    }

    public function test_one_number_on_two_places_is_not_believed(): void
    {
        $this->carrier->places['city'][] = ScriptedCarrier::city('1', 'الخبر', 'Khobar', '3');

        $this->assertStringStartsWith('list_one_number_on_two_places', $this->read($this->scope())->reason);
    }

    public function test_a_list_that_shrank_to_less_than_half_is_not_believed(): void
    {
        $scope = $this->scope();
        $this->read($scope);
        $this->carrier->places = ['region' => [], 'city' => array_slice($this->carrier->places['city'], 0, 3)];
        $run = $this->read($scope);

        $this->assertSame('partial', $run->verdict);
        $this->assertStringStartsWith('list_much_shorter_than_before (3/7)', $run->reason);
        $this->assertSame(0, ProviderCity::query()->where('provider', $scope->listKey())->whereNotNull('missing_since')->count());
    }

    public function test_a_carrier_that_lists_nothing_says_so_and_what_stood_stays(): void
    {
        $scope = $this->scope();
        $this->read($scope);
        $this->carrier->places = ['region' => [], 'city' => []];

        $this->assertSame('lists_nothing', $this->read($scope)->verdict);
        $this->assertNotNull($this->linkOf($scope, 'riyadh'));
    }

    public function test_a_carrier_that_takes_names_is_never_read(): void
    {
        $this->carrier->places = [];

        $this->assertNull($this->read($this->scope()));
        $this->assertSame(0, $this->carrier->asked);
    }

    public function test_a_long_list_goes_on_where_the_last_run_stopped(): void
    {
        config(['carrier_places.seconds_of_a_run' => 0]);
        $scope = $this->scope();
        $this->assertSame('reading', $this->read($scope)->verdict);
        $this->assertSame(0, $this->carrier->asked);

        config(['carrier_places.seconds_of_a_run' => 50]);
        $run = $this->read($scope);
        $this->assertSame('full', $run->verdict);
        $this->assertSame(1, $run->newQuery()->where('provider', $scope->listKey())->count(), 'one reading, whatever number of runs it took');
    }

    public function test_the_same_list_ten_times_changes_nothing_after_the_first(): void
    {
        $scope = $this->scope();
        $this->read($scope);
        $links = ProviderCityMapping::query()->orderBy('id')->get()->toArray();
        foreach (range(1, 9) as $ignored) {
            $this->assertSame('full', $this->read($scope)->verdict);
        }

        $this->assertSame($links, ProviderCityMapping::query()->orderBy('id')->get()->toArray());
        $this->assertSame(7, ProviderCity::query()->where('provider', $scope->listKey())->count());
    }

    public function test_switched_off_nothing_is_read_and_no_row_is_written(): void
    {
        $scope = $this->scope();
        $this->switchThePlaces(on: false);

        $this->assertNull($this->read($scope));
        $this->artisan('geography:carrier-places')->assertSuccessful();
        $this->assertSame(0, $this->carrier->asked);
        $this->assertSame(0, ProviderCity::query()->where('provider', $scope->listKey())->count());
    }
}
