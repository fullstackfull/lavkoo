<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\ParcelsOnTheRoad;
use App\Services\Fulfillment\RoadOfAParcel;

/** The road over the list of parcels counts each of them where its own road puts it, and a stop that is pressed lists exactly those. */
class ParcelsOnTheRoadTest extends AdminPagesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $order = 700;
        foreach (FulfillmentStatus::cases() as $status) {
            $this->shipment(orderId: $order++, provider: ProviderCode::TorodPoint, status: $status);
        }
        foreach ([['submitted_at' => now()], ['submitted_at' => now(), 'shipped_at' => now()]] as $days) {
            $this->shipment(orderId: $order++, provider: ProviderCode::TorodPoint, status: FulfillmentStatus::NeedsAttention, overrides: $days);
        }
    }

    public function test_every_parcel_is_counted_at_the_stop_its_own_road_puts_it(): void
    {
        $onTheRoad = ProviderFulfillment::all()->reject(static fn (ProviderFulfillment $parcel): bool => RoadOfAParcel::of(parcel: $parcel)['tone'] === 'gone');
        $byStop = $onTheRoad->countBy(static fn (ProviderFulfillment $parcel): int => RoadOfAParcel::of(parcel: $parcel)['at']);
        $counts = app(ParcelsOnTheRoad::class)->counts(parcels: ProviderFulfillment::query());

        $this->assertSame(array_map(static fn (int $stop): int => $byStop[$stop] ?? 0, array_keys(RoadOfAParcel::STOPS)), $counts['stops']);
        $this->assertSame([1, 1], [$counts['cancelled'], $counts['returned']]);
        $this->assertSame($counts['all'], array_sum($counts['stops']) + $counts['cancelled'] + $counts['returned']);
    }

    public function test_a_stop_that_is_pressed_lists_its_parcels_and_a_word_that_is_no_stop_lists_all(): void
    {
        $listed = fn (array $asked): array => $this->get(route('admin.fulfillment-providers.fulfillments.index', $asked))->assertOk()->viewData('fulfillments')->getCollection()
            ->map(static fn (ProviderFulfillment $parcel): string => $parcel->status->value)->sort()->values()->all();

        $this->assertSame(['in_transit', 'needs_attention'], $listed(['stop' => 3]));
        $this->assertSame(['delivered'], $listed(['stop' => 5]));
        $this->assertCount(20, $listed(['stop' => 'here']));
        $this->assertCount(20, $listed(['stop' => 9]));
    }
}
