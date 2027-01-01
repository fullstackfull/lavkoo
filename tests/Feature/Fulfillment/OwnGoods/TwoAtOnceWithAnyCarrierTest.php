<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Models\CarrierParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\SeveralHandsAtOnce;

/** One order, several hands and two ways out of the shop at the same moment. */
class TwoAtOnceWithAnyCarrierTest extends OwnGoodsTestCase
{
    use SeveralHandsAtOnce;

    public function test_the_same_units_asked_for_directly_and_through_oto_go_into_one_parcel(): void
    {
        $this->needsARealServer();
        $order = $this->orderOf([1 => [2, 80.0]]);
        $through = $this->planOf($order, $this->accountThatSends());
        $direct = $this->directPlan($order, $this->runningAccount());

        $made = $this->atOnce(static fn (): bool => (getmypid() % 2 === 0 ? app(OtoParcels::class)->make($through) : app(ParcelsOfOwnGoods::class)->make($direct))->exists);

        $this->assertSame(1, $made);
        $this->assertSame([1, 2], [ProviderFulfillment::count(), (int) DB::table('oto_parcel_units')->sum('quantity') + (int) CarrierParcelUnit::sum('quantity')]);
    }

    public function test_a_parcel_released_by_several_queues_is_booked_once(): void
    {
        $this->needsARealServer();
        $shipment = $this->direct($this->orderOf([1 => [1, 40.0]]), $this->runningAccount());

        $sent = $this->atOnce(function () use ($shipment): bool {
            app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $shipment->id, manual: true);

            return count($this->swift->asked) === 1;
        });

        $this->assertSame([1, 1], [$sent, (int) $shipment->refresh()->attempts]);
    }
}
