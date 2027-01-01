<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Models\OtoAccount;
use App\Models\OtoCheckoutChoice;
use App\Models\OtoChoiceRule;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use App\Services\Fulfillment\Providers\Oto\OtoRefusal;

class AParcelFollowsWhatTheCustomerChoseTest extends OtoTestCase
{
    public function test_the_choice_comes_before_the_cheapest_and_the_hours_go_with_it(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [1, 40.0]]);
        $this->chosen($account, ['slot_day' => now()->addDay()->toDateString(), 'slot_from' => '5:30pm', 'slot_to' => '7:30pm']);

        $shipment = $this->release($this->parcelOf($order, $account));

        $this->assertSame('smsa', $this->factsOf($shipment)->carrier_code);
        $sent = $this->oto->lastTo('createOrder');
        $this->assertSame([now()->addDay()->format('d/m/Y'), '5:30pm', '7:30pm'], [$sent['deliverySlotDate'], $sent['deliverySlotFrom'], $sent['deliverySlotTo']]);
    }

    public function test_an_order_without_a_choice_and_a_day_that_is_over_send_no_hours(): void
    {
        $account = $this->accountThatSends();
        $this->assertSame('delivernow', $this->factsOf($this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]], orderId: 101), $account)))->carrier_code);
        $this->assertArrayNotHasKey('deliverySlotDate', $this->oto->lastTo('createOrder'));

        $order = $this->orderOf([1 => [1, 40.0]]);
        $this->chosen($account, ['slot_day' => now()->subDay()->toDateString(), 'slot_from' => '9am', 'slot_to' => '11am']);
        $this->release($this->parcelOf($order, $account));
        $this->assertArrayNotHasKey('deliverySlotDate', $this->oto->lastTo('createOrder'));
    }

    public function test_what_is_not_offered_now_is_never_changed_silently_and_a_person_may_decide(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [1, 40.0]]);
        $this->chosen($account);
        OtoChoiceRule::query()->update(['carriers' => json_encode(['delivernow'])]);

        try {
            $this->parcelOf($order, $account);
            $this->fail('another carrier was taken without a word');
        } catch (OtoRefusal) {
            $this->assertDatabaseCount('oto_parcels', 0);
        }
        $this->assertSame('delivernow', $this->factsOf($this->parcelOf($order, $account, optionId: 7109))->carrier_code);
    }

    public function test_a_service_that_got_another_number_is_the_same_service(): void
    {
        $account = $this->accountThatSends();
        $this->chosen($account, ['delivery_option_id' => 1]);

        $plan = app(OtoParcels::class)->plan($this->planOf($this->orderOf([1 => [1, 40.0]]), $account));
        $this->assertSame(2828, $plan['customers']->among($plan['allowed'])->optionId);
    }

    /** @param array<string, mixed> $more */
    private function chosen(OtoAccount $account, array $more = []): void
    {
        OtoCheckoutChoice::create($more + [
            'order_id' => 100, 'oto_account_id' => $account->id, 'delivery_option_id' => 2828, 'option_name' => 'SMSA Express', 'carrier_code' => 'smsa',
            'service_kind' => 'express', 'delivery_kind' => 'toCustomerDoorstep', 'contract' => 'oto',
        ]);
    }
}
