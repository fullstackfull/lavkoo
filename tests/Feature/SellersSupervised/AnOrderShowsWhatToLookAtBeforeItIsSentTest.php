<?php

namespace Tests\Feature\SellersSupervised;

use App\Models\Order;
use App\Services\Orders\MarksOfAnOrder;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** The marks of an order are what the owner asked for and nothing more: they hold no order, and a person writes down what they decided. */
class AnOrderShowsWhatToLookAtBeforeItIsSentTest extends SupervisedSellersTestCase
{
    private const ORDER = 7001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->layAnOrder(self::ORDER, 'pending');
    }

    public function test_as_shipped_no_order_is_marked(): void
    {
        $this->layAnOrder(7002, 'failed');
        $this->layAnOrder(7003, 'returned');

        $this->assertSame([], $this->marks());
    }

    public function test_the_parcels_a_phone_did_not_take_are_counted_as_far_back_as_the_owner_said(): void
    {
        $this->say(['mark_refused_parcels_of_a_phone' => 2, 'marks_look_back_days' => 30]);
        $this->layAnOrder(7002, 'failed');
        $this->layAnOrder(7003, 'delivered');
        $this->layAnOrder(7004, 'returned', daysAgo: 60);
        $this->assertSame([], $this->marks(), 'one that failed, one that arrived and one of long ago');

        $this->layAnOrder(7005, 'returned', phone: '0' . substr(self::phone(), 4));
        $this->assertSame([MarksOfAnOrder::REFUSED_PARCELS => 2], $this->marks(), 'a phone is the same however it is written');

        $this->layAnOrder(7006, 'failed', phone: '+966511111111', buyer: 'somebody@marks.test');
        $this->assertSame([MarksOfAnOrder::REFUSED_PARCELS => 2], $this->marks(), 'the parcel of somebody else');

        DB::table('orders')->where('id', self::ORDER)->update(['order_status' => 'out_for_delivery']);
        $this->assertSame([], $this->marks(), 'nothing is left to decide once it is on its way');
    }

    public function test_a_large_first_order_and_a_seller_who_buys_from_their_shop_are_marked(): void
    {
        $this->say(['mark_first_cash_order_amount' => 100]);
        $this->assertSame([MarksOfAnOrder::LARGE_FIRST_ORDER], array_keys($this->marks()));
        $this->layAnOrder(7002, 'delivered');
        $this->assertSame([], $this->marks(), 'a customer who bought before');

        $this->say(['mark_a_seller_who_buys_from_their_shop' => 1]);
        $this->assertSame([], $this->marks());
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['phone' => self::phone()]);
        $this->assertSame([MarksOfAnOrder::SELLER_IS_THE_BUYER], array_keys($this->marks()));
    }

    public function test_the_page_of_the_order_shows_them_and_keeps_what_was_decided(): void
    {
        $this->say(['mark_first_cash_order_amount' => 100]);
        $this->asTheOwner()->get(route('admin.orders.details', ['id' => self::ORDER]))->assertOk()->assertSee(translate('look_at_this_before_you_send_the_parcel'));

        $this->asTheOwner()->post(route('admin.orders.marks', ['id' => self::ORDER]), ['decision' => MarksOfAnOrder::CONFIRMED_BY_PHONE])->assertRedirect();
        $this->assertSame(['decision' => MarksOfAnOrder::CONFIRMED_BY_PHONE, 'marks' => [MarksOfAnOrder::LARGE_FIRST_ORDER]], $this->trailOf('order.marks_answered')->sole()->after);
        $this->assertSame('pending', DB::table('orders')->where('id', self::ORDER)->value('order_status'), 'a mark moves no order');
        $this->asTheOwner()->get(route('admin.orders.details', ['id' => self::ORDER]))->assertSee(translate('the_customer_confirmed_it_by_phone'));
    }

    /** @return array<string, int|float|string> */
    private function marks(): array
    {
        return app(MarksOfAnOrder::class)->of(Order::query()->withoutGlobalScopes()->findOrFail(self::ORDER));
    }

    private static function phone(): string
    {
        return '+966555123456';
    }

    private function layAnOrder(int $id, string $status, int $daysAgo = 1, ?string $phone = null, string $buyer = 'buyer@marks.test'): void
    {
        $phone ??= self::phone();
        $ownPhone = '+9665' . substr((string) crc32($buyer), 0, 8);
        $buyer = (int) DB::table('users')->where('email', $buyer)->value('id') ?: DB::table('users')->insertGetId(['name' => 'Buyer', 'f_name' => 'Buyer', 'l_name' => 'One', 'email' => $buyer, 'phone' => $ownPhone, 'password' => 'x']);
        $address = DB::table('shipping_addresses')->insertGetId(['customer_id' => $buyer, 'is_guest' => 0, 'contact_person_name' => 'Buyer', 'phone' => $phone, 'address' => 'Street 1', 'city' => 'Riyadh', 'created_at' => now()]);
        DB::table('orders')->insert([
            'id' => $id, 'customer_id' => $buyer, 'is_guest' => 0, 'customer_type' => 'customer', 'payment_status' => 'unpaid', 'order_status' => $status, 'payment_method' => 'cash_on_delivery', 'order_amount' => 500,
            'seller_id' => WholeShop::SHOP_ID, 'seller_is' => 'seller', 'order_type' => 'default_type', 'shipping_address' => $address, 'shipping_address_data' => json_encode(['id' => $address, 'contact_person_name' => 'Buyer', 'phone' => $phone, 'address' => 'Street 1', 'city' => 'Riyadh', 'country' => 'Saudi Arabia', 'email' => 'buyer@marks.test']),
            'created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo),
        ]);
    }
}
