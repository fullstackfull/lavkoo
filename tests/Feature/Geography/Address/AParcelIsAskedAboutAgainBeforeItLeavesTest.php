<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\BusinessSetting;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\FulfillmentTestCase;

/** The address of a paid order is changed to a place the carrier cannot be sure of: the parcel waits for a person, and nothing else happens. */
class AParcelIsAskedAboutAgainBeforeItLeavesTest extends FulfillmentTestCase
{
    private function switchOn(): void
    {
        BusinessSetting::query()->updateOrCreate(['type' => AddressAbility::CoverageInFourAnswers->value], ['value' => '1']);
        clearWebConfigCacheKeys();
    }

    private function aPaidOrderThen(string $country, ?string $city): ProviderFulfillment
    {
        $this->enableProvider(ProviderCode::M5azn);
        $shipment = $this->routeSingleProviderOrder(provider: ProviderCode::M5azn);
        DB::table('products')->update(['fulfillment_provider' => ProviderCode::M5azn->value]);
        $address = json_decode((string) DB::table('orders')->where('id', 100)->value('shipping_address_data'), associative: true);
        DB::table('orders')->where('id', 100)->update(['shipping_address_data' => json_encode(['country' => $country, 'city' => $city] + $address)]);

        return $shipment;
    }

    /** @return list<string> */
    private function sent(): array
    {
        return array_values(array_filter($this->m5azn->calls, static fn (string $call): bool => str_starts_with($call, 'submit:')));
    }

    public function test_switched_off_a_parcel_leaves_as_it_did(): void
    {
        $shipment = $this->aPaidOrderThen(country: 'SA', city: null);

        app(ProviderOrderDispatcher::class)->dispatch($shipment->id);

        $this->assertCount(1, $this->sent());
    }

    public function test_a_parcel_to_a_place_nobody_confirmed_waits_and_nothing_is_charged_sent_or_given_back(): void
    {
        $this->switchOn();
        $shipment = $this->aPaidOrderThen(country: 'SA', city: null);
        $order = DB::table('orders')->where('id', 100)->first(['payment_status', 'order_amount', 'paid_amount', 'order_status']);

        foreach (range(1, 10) as $ignored) {
            app(ProviderOrderDispatcher::class)->dispatch($shipment->id);
        }

        $held = $shipment->fresh();
        $this->assertSame(FulfillmentStatus::Held, $held->status);
        $this->assertSame(HoldReason::ROUTE_UNSUPPORTED, $held->hold_reason);
        $this->assertSame([], $this->sent());
        $this->assertSame(1, ProviderFulfillment::query()->where('order_id', 100)->count(), 'no second parcel');
        $this->assertEquals($order, DB::table('orders')->where('id', 100)->first(['payment_status', 'order_amount', 'paid_amount', 'order_status']));
    }

    public function test_it_leaves_once_when_the_address_is_right_again(): void
    {
        $this->switchOn();
        $shipment = $this->aPaidOrderThen(country: 'SA', city: null);
        app(ProviderOrderDispatcher::class)->dispatch($shipment->id);

        $address = json_decode((string) DB::table('orders')->where('id', 100)->value('shipping_address_data'), associative: true);
        DB::table('orders')->where('id', 100)->update(['shipping_address_data' => json_encode(['city' => 'An invented town'] + $address)]);
        foreach (range(1, 3) as $ignored) {
            app(ProviderOrderDispatcher::class)->dispatch($shipment->id);
        }

        $this->assertCount(1, $this->sent());
    }
}
