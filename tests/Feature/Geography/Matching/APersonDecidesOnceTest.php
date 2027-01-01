<?php

namespace Tests\Feature\Geography\Matching;

use App\Enums\Geography\PlaceService;
use App\Models\CarrierPlaceQuestion;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCityMapping;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Matching\Decider;
use App\Services\Geography\Matching\PlaceDecisions;
use App\Services\Geography\Matching\PlacesForCarriers;
use App\Services\Geography\Matching\PlacesToLink;
use Illuminate\Support\Facades\DB;

/** A decision holds for its scope and every later reading, a page that is behind is refused, and the last one can be taken back. */
class APersonDecidesOnceTest extends CarrierPlacesTestCase
{
    private CarrierPlaceScope $scope;

    private PlaceDecisions $decisions;

    private int $riyadh;

    private string $first;

    private string $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aListWithRegions([ScriptedCarrier::city('36189', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('230194', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('5', 'جدة', 'Jeddah', '2')]);
        $this->anAddressIn('riyadh');
        $this->scope = $this->scope();
        $this->read($this->scope);
        $this->decisions = app(PlaceDecisions::class);
        $this->riyadh = $this->ids['riyadh'];
        $this->first = (string) $this->row($this->scope, '36189')->external_id;
        $this->second = (string) $this->row($this->scope, '230194')->external_id;
    }

    public function test_one_approval_answers_every_later_parcel_and_every_later_reading(): void
    {
        $this->approve($this->first);
        $this->read($this->scope);

        $this->assertNotNull(CarrierPlaceQuestion::query()->sole()->answered_at);
        $answer = $this->answer();
        $this->assertSame(PlaceService::Served, $answer->service);
        $this->assertSame(['city_code' => '36189', 'city_name' => 'Riyadh'], $answer->fields);
    }

    public function test_a_refusal_survives_every_reading_even_when_it_leaves_one_candidate(): void
    {
        $this->decisions->refuse(scope: $this->scope, placeId: $this->riyadh, externalId: $this->second, mark: $this->mark(), by: $this->by());
        $this->read($this->scope);
        $this->read($this->scope);

        $this->assertSame('rejected', $this->link($this->second)->status->value);
        $this->assertNull($this->linkOf($this->scope, 'riyadh'), 'somebody looks at this place, so nothing links it behind their back');
        $this->assertNull(CarrierPlaceQuestion::query()->sole()->answered_at);
    }

    public function test_a_page_that_is_behind_writes_over_nothing(): void
    {
        $seen = $this->mark();
        $this->approve($this->first);

        foreach (['approve', 'refuse'] as $decision) {
            $this->assertRefused('place_decided_meanwhile', fn () => $this->decisions->{$decision}($this->scope, $this->riyadh, $this->second, $seen, $this->by()));
        }
        $this->assertRefused('place_decided_meanwhile', fn () => $this->decisions->notServed(scope: $this->scope, placeId: $this->riyadh, mark: $seen, by: $this->by(), replaces: true));
        $this->assertSame($this->first, $this->linkOf($this->scope, 'riyadh')->external_city_id);
    }

    public function test_a_link_that_stands_is_replaced_only_when_it_is_said(): void
    {
        $this->approve($this->first);
        $this->assertRefused('city_mapping_city_already_approved', fn () => $this->approve($this->second));

        $this->approve($this->second, replaces: true);
        $this->assertSame($this->second, $this->linkOf($this->scope, 'riyadh')->external_city_id);
        $this->assertSame('retired', $this->link($this->first)->status->value);
    }

    public function test_the_last_decision_is_taken_back_and_what_stood_before_stands_again(): void
    {
        $this->approve($this->first);
        $this->approve($this->second, replaces: true);
        $this->decisions->undo(scope: $this->scope, placeId: $this->riyadh, mark: $this->mark(), by: $this->by());

        $this->assertSame($this->first, $this->linkOf($this->scope, 'riyadh')->external_city_id);
        $this->assertSame('pending', $this->link($this->second)->status->value);
        $this->assertRefused('place_nothing_to_undo', fn () => $this->decisions->undo(scope: $this->scope, placeId: $this->riyadh, mark: $this->mark(), by: $this->by()));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'provider_city_mapping.undone')->count());
    }

    public function test_not_served_is_an_answer_of_its_own_and_can_be_taken_back(): void
    {
        $this->decisions->notServed(scope: $this->scope, placeId: $this->riyadh, mark: $this->mark(), by: $this->by());
        $this->read($this->scope);
        $this->assertSame([PlaceService::NotServed, PlacesForCarriers::DECIDED], [$this->answer()->service, $this->answer()->reason]);
        $this->assertNotNull(CarrierPlaceQuestion::query()->sole()->answered_at);

        $this->decisions->undo(scope: $this->scope, placeId: $this->riyadh, mark: $this->mark(), by: $this->by());
        $this->assertSame(PlaceService::NeedsLink, $this->answer()->service);
        $this->assertNull(CarrierPlaceQuestion::query()->sole()->answered_at);
    }

    public function test_a_decision_moves_to_no_other_scope(): void
    {
        $this->approve($this->first);
        $other = $this->scope(environment: 'test');
        $this->read($other);

        $this->assertNull($this->linkOf($other, 'riyadh'));
        $this->assertSame(PlacesForCarriers::NO_SCOPE, app(ResolvesPlacesForCarriers::class)->resolve(new \App\Services\Geography\Data\CarrierScope('example', $this->scope->account_id, 'sandbox', 'SA'), $this->riyadh)->reason);
    }

    public function test_a_number_of_another_list_or_level_is_refused(): void
    {
        $region = (string) $this->row($this->scope, '1', 'region')->external_id;
        $this->assertRefused('city_mapping_city_not_in_provider_list', fn () => $this->approve($region));
        $this->assertRefused('city_mapping_city_not_in_provider_list', fn () => $this->approve('36189'));
    }

    public function test_another_name_counts_in_its_scope_alone(): void
    {
        $this->carrier->places['city'][] = ScriptedCarrier::city('77', 'عروس البحر', 'Bride of the sea', '2');
        unset($this->carrier->places['city'][2]);
        $this->carrier->places['city'] = array_values($this->carrier->places['city']);
        $jeddah = $this->ids['taif'];
        $this->decisions->addName(scope: $this->scope, placeId: $jeddah, name: 'عروس البحر', by: $this->by());
        $this->read($this->scope);

        $this->assertSame('approved_other_name', $this->linkOf($this->scope, 'taif')->rule_name);
        $other = $this->scope(environment: 'test');
        $this->read($other);
        $this->assertNull($this->linkOf($other, 'taif'));
        $this->assertSame(0, DB::table('address_city_aliases')->count(), 'the customers\' search does not hear of it');
    }

    public function test_the_four_answers_and_nothing_made_up(): void
    {
        $this->approve($this->first);
        $row = $this->row($this->scope, '36189');

        $row->forceFill(['coverage' => null])->save();
        $this->assertSame([PlaceService::Unknown, PlacesForCarriers::DOES_NOT_SAY], [$this->answer()->service, $this->answer()->reason]);
        $row->forceFill(['coverage' => 'not_served'])->save();
        $this->assertSame([PlaceService::NotServed, []], [$this->answer()->service, $this->answer()->fields]);
        $row->forceFill(['coverage' => 'served', 'missing_since' => now()])->save();
        $this->assertSame(PlaceService::NeedsLink, $this->answer()->service);

        $resolver = app(ResolvesPlacesForCarriers::class);
        $this->assertSame(PlacesForCarriers::PLACE_UNKNOWN, $resolver->resolve($this->scope->asked(), 999999)->reason);
        $this->assertSame(PlacesForCarriers::NO_PLACE_OF_THE_LEVEL, $resolver->resolve($this->scope->asked(), PlacesToLink::numberOfRegion($this->ids['region_RUH']))->reason);
        $asked = $this->carrier->asked;
        $this->switchThePlaces(on: false);
        $this->assertSame(PlacesForCarriers::SWITCHED_OFF, $resolver->resolve($this->scope->asked(), $this->riyadh)->reason);
        $this->assertSame($asked, $this->carrier->asked, 'the carrier is never asked for an answer');
    }

    private function approve(string $externalId, bool $replaces = false): ProviderCityMapping
    {
        return $this->decisions->approve(scope: $this->scope, placeId: $this->riyadh, externalId: $externalId, mark: $this->mark(), by: $this->by(), replaces: $replaces);
    }

    private function mark(): string
    {
        return $this->decisions->mark($this->scope, $this->riyadh);
    }

    private function by(): Decider
    {
        return new Decider(id: 1, name: 'Example Employee');
    }

    private function link(string $externalId): ProviderCityMapping
    {
        return ProviderCityMapping::query()->where('provider', $this->scope->listKey())->where('address_city_id', $this->riyadh)->where('external_city_id', $externalId)->sole();
    }

    private function answer(): \App\Services\Geography\Data\CarrierPlace
    {
        return app(ResolvesPlacesForCarriers::class)->resolve($this->scope->asked(), $this->riyadh);
    }

    private function assertRefused(string $key, callable $work): void
    {
        try {
            $work();
            $this->fail('It was not refused: ' . $key);
        } catch (CityMappingRefusedException $refused) {
            $this->assertSame($key, $refused->translationKey);
        }
    }
}
