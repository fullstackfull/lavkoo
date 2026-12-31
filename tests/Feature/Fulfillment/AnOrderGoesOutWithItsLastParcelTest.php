<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\OrderFulfillment;
use App\Services\Marketplace\OrderFollowsItsParcel;
use App\Services\Marketplace\ParcelsBeingPacked;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** An order is packed in one parcel or in several, by the unit, and where the shop switched it on it goes out with the last of them. */
final class AnOrderGoesOutWithItsLastParcelTest extends TestCase
{
    use OpensTheWholeShop;

    private int $line;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        DB::table('order_fulfillments')->delete();
        DB::table('order_fulfillment_lines')->delete();
        DB::table('provider_fulfillments')->delete();
        DB::table('orders')->where('id', WholeShop::CUSTOMERS_ORDER)->update(['order_status' => 'processing', 'order_type' => 'default_type', 'payment_method' => 'cash_on_delivery', 'edit_due_amount' => 0, 'edit_return_amount' => 0]);
        DB::table('order_details')->where('order_id', WholeShop::CUSTOMERS_ORDER)->update(['qty' => 3]);
        $this->line = (int) DB::table('order_details')->where('order_id', WholeShop::CUSTOMERS_ORDER)->value('id');
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Layan', 'admin_role_id' => 1, 'status' => 1]), 'admin');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_units_of_an_order_lie_in_one_parcel_each_and_never_in_more_than_there_are(): void
    {
        $this->pack(units: 4);
        $this->assertSame(0, OrderFulfillment::count());
        $this->pack(units: 2);
        $this->pack();
        $this->pack();

        $parcels = OrderFulfillment::orderBy('id')->get();
        $this->get(route('admin.marketplace.fulfillments.index'))->assertOk()->assertSee($parcels[0]->reference);
        $this->assertSame([2, 1], array_column(ParcelsBeingPacked::of(parcels: $parcels), 'pieces'));

        $this->post(route('admin.marketplace.fulfillments.cancel', $parcels[1]))->assertRedirect();
        $this->pack(units: 1);
        $this->assertSame(3, OrderFulfillment::count());
    }

    public function test_as_shipped_a_parcel_that_leaves_changes_nothing_of_the_order(): void
    {
        $before = DB::table('orders')->find(WholeShop::CUSTOMERS_ORDER);
        $this->pack();
        $this->send(parcel: OrderFulfillment::sole(), number: 'T1');

        $this->assertSame('shipped', OrderFulfillment::sole()->status);
        $this->assertEquals($before, DB::table('orders')->find(WholeShop::CUSTOMERS_ORDER));
    }

    public function test_switched_on_the_order_goes_out_with_the_last_parcel_and_knows_both_numbers(): void
    {
        $this->switchOn();
        $this->pack(units: 2);
        $this->send(parcel: OrderFulfillment::sole(), number: 'T1');
        $this->assertSame(['processing', 'T1'], $this->order());

        $this->pack();
        $this->send(parcel: OrderFulfillment::latest('id')->first(), number: 'T2');
        $this->assertSame(['out_for_delivery', 'T1, T2'], $this->order());
    }

    public function test_what_the_panel_refuses_keeps_the_parcel_on_the_table(): void
    {
        $this->switchOn();
        $this->pack();
        DB::table('orders')->where('id', WholeShop::CUSTOMERS_ORDER)->update(['payment_method' => 'offline_payment', 'payment_status' => 'unpaid', 'third_party_delivery_tracking_id' => null]);

        $this->send(parcel: OrderFulfillment::sole(), number: 'T1');
        $this->assertSame(['processing', null], $this->order());
        $this->assertSame(['pending', null], [OrderFulfillment::sole()->status, OrderFulfillment::sole()->tracking_number]);
    }

    private function pack(?int $units = null): void
    {
        $this->post(route('admin.marketplace.fulfillments.store'), ['order_id' => WholeShop::CUSTOMERS_ORDER] + ($units === null ? [] : ['units' => [$this->line => $units]]))->assertRedirect();
    }

    private function send(OrderFulfillment $parcel, string $number): void
    {
        $this->post(route('admin.marketplace.fulfillments.advance', $parcel), ['to_status' => 'shipped', 'carrier' => 'A carrier', 'tracking_number' => $number])->assertRedirect();
    }

    private function switchOn(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => OrderFollowsItsParcel::SWITCH], ['value' => '1']);
        cacheRemoveByType(type: 'business_settings');
    }

    /** @return array{0: string, 1: ?string} */
    private function order(): array
    {
        $order = DB::table('orders')->find(WholeShop::CUSTOMERS_ORDER);

        return [$order->order_status, $order->third_party_delivery_tracking_id];
    }
}
