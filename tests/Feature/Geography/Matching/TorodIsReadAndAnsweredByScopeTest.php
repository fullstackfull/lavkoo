<?php

namespace Tests\Feature\Geography\Matching;

use App\Enums\Geography\PlaceService;
use App\Models\CarrierPlaceQuestion;
use App\Models\CarrierPlaceScope;
use App\Models\IntegrationSetting;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\Fulfillment\Providers\TorodPoint\TorodCityResolver;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Matching\Decider;
use App\Services\Geography\Matching\PlaceDecisions;
use Illuminate\Support\Facades\Http;

/** Torod Point through its scope: the list and the links that stood are the same rows, whoever reads or decides. */
class TorodIsReadAndAnsweredByScopeTest extends CarrierPlacesTestCase
{
    public function test_its_scope_reads_the_list_that_stood_page_by_page_and_never_asks_for_all_at_once(): void
    {
        $this->fakeLastmileList([...$this->realNames(), ...$this->lastmileDirectory(1100)], ['first' => 10]);
        $scope = $this->torod();
        $run = $this->read($scope);

        $this->assertSame(['full', 1106, '', 0], [$run->verdict, $run->distinct_ids, $run->country, $run->scope_id]);
        Http::assertNotSent(static fn ($request): bool => str_contains($request->url(), 'returnAll'));
        $this->assertSame('36189', (string) ProviderCity::query()->where('external_ref', '36189')->sole()->external_id);
        $this->assertSame('41126', app(ProviderCityMappingService::class)->approvedFor('torod_point', $this->ids['jeddah'])->external_city_id, 'the standing screens see the link');
        $this->assertNull(app(ProviderCityMappingService::class)->approvedFor('torod_point', $this->ids['riyadh']), 'two numbers of Riyadh');
    }

    public function test_ten_cities_whatever_is_asked_are_not_its_list(): void
    {
        $this->fakeLastmileList($this->lastmileDirectory(10), ['pages' => false, 'total' => true]);
        $scope = $this->torod();
        $before = ProviderCity::query()->whereNotNull('missing_since')->count();
        $run = $this->read($scope);

        $this->assertSame('partial', $run->verdict);
        $this->assertSame($before, ProviderCity::query()->whereNotNull('missing_since')->count());
        $this->assertSame(0, ProviderCityMapping::query()->where('status', 'approved')->count());
    }

    public function test_it_is_answered_with_its_two_numbers_and_no_village(): void
    {
        $this->addressAndApproval();
        $answer = app(ResolvesPlacesForCarriers::class)->resolve($this->torod()->asked(), $this->ids['riyadh']);

        $this->assertSame(['cityId' => '36189', 'regionId' => '1204'], $answer->fields);
    }

    public function test_a_parcel_is_prepared_by_the_decision_of_the_centre(): void
    {
        $scope = $this->torod();
        $decisions = app(PlaceDecisions::class);
        $this->addressAndApproval();
        $this->assertSame('36189', (string) app(TorodCityResolver::class)->resolveForAddress($this->unifiedSnapshot('riyadh'))->city->external_id);

        $decisions->notServed(scope: $scope, placeId: $this->ids['riyadh'], mark: $decisions->mark($scope, $this->ids['riyadh']), by: new Decider(1), replaces: true);
        $resolution = app(TorodCityResolver::class)->resolveForAddress($this->unifiedSnapshot('riyadh'));
        $this->assertFalse($resolution->isResolved());
        $this->assertStringStartsWith('not_served|', $resolution->holdDetail());
    }

    public function test_an_order_that_waits_makes_one_question_with_its_count_and_a_decision_sends_nothing(): void
    {
        Http::fake();
        $shipments = [];
        foreach ([100, 101] as $orderId) {
            $shipments[] = $shipment = $this->torodFulfillment(['shipping_address_data' => $this->snapshotJson('riyadh')], $orderId);
            $shipment->forceFill(['status' => 'held', 'hold_reason' => 'hold_city_unmapped'])->save();
        }
        $scope = $this->torod();
        \App\Models\ProviderCitySyncRun::create(['provider' => 'torod_point', 'country' => '', 'verdict' => 'full', 'request' => ['evidence' => 'empty_page']]);
        app(\App\Services\Geography\Matching\PlaceQuestions::class)->refresh($scope);

        $question = CarrierPlaceQuestion::query()->sole();
        $this->assertSame([$this->ids['riyadh'], 2, 'ambiguous'], [$question->place_id, $question->orders_waiting, $question->reason]);

        $this->addressAndApproval();
        $this->assertNotNull($question->refresh()->answered_at);
        foreach ($shipments as $shipment) {
            $this->assertSame('held', $shipment->refresh()->status->value, 'the sweep that has always done it lets it go, with its own approvals');
        }
        Http::assertNothingSent();
    }

    public function test_switched_off_a_parcel_is_prepared_as_it_was(): void
    {
        $this->torod();
        $this->addressAndApproval();
        ProviderCityMapping::query()->update(['status' => 'not_served']);
        $this->switchThePlaces(on: false);

        $this->assertStringStartsWith('no_mapping|', app(TorodCityResolver::class)->resolveForAddress($this->unifiedSnapshot('taif'))->holdDetail());
        $this->assertStringStartsNotWith('not_served|', app(TorodCityResolver::class)->resolveForAddress($this->unifiedSnapshot('riyadh'))->holdDetail());
    }

    private function torod(): CarrierPlaceScope
    {
        return $this->scope(accountId: (int) IntegrationSetting::query()->where('provider', 'torod_point')->sole()->id, carrier: 'torod_point');
    }

    private function addressAndApproval(): void
    {
        $scope = $this->torod();
        $decisions = app(PlaceDecisions::class);
        $decisions->approve(scope: $scope, placeId: $this->ids['riyadh'], externalId: '36189', mark: $decisions->mark($scope, $this->ids['riyadh']), by: new Decider(1, 'Example Employee'));
    }

    /** @return list<array<string, mixed>> */
    private function realNames(): array
    {
        return ProviderCity::query()->whereIn('external_id', ['36189', '230194', '41126', '50001', '50005', '50006'])->get()
            ->map(static fn (ProviderCity $city): array => $city->raw + ['regionName' => $city->region_name_en, 'arabicRegionName' => $city->region_name_ar, 'isSelected' => true])->all();
    }
}
