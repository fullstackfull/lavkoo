<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\Coupon;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\Seller;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * The other half of {@see NothingPrivateReachesAPublicAnswerTest}: what is withheld from everybody is still read by whose it is, and the doors that
 * named no reader now ask for one.
 */
class EachOwnerStillReadsTheirOwnFieldsTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{class-string<Model>, int, list<string>}> */
    public static function rowsOfAShop(): array
    {
        return [
            'the account' => [Seller::class, WholeShop::SHOP_ID, ['email', 'phone', 'country_code', 'gst', 'stock_limit']],
            'the shop' => [Shop::class, WholeShop::SHOP_ID, ['tax_identification_number', 'tin_certificate']],
            'an order' => [Order::class, WholeShop::CUSTOMERS_ORDER, ['admin_commission', 'deliveryman_charge']],
        ];
    }

    /** @param class-string<Model> $model @param list<string> $fields */
    #[DataProvider('rowsOfAShop')]
    public function test_a_shop_and_the_staff_read_the_row_whole_and_nobody_else_does(string $model, int $id, array $fields): void
    {
        $row = (array) DB::table((new $model())->getTable())->find($id);

        $this->actingAs((new Seller())->forceFill(['id' => WholeShop::SHOP_ID]), 'seller');
        $this->assertReads(expected: $row, model: $model, id: $id, fields: $fields, at: '/vendor/dashboard');

        $this->actingAs((new Seller())->forceFill(['id' => WholeShop::OTHER_SHOP_ID]), 'seller');
        $this->assertReads(expected: [], model: $model, id: $id, fields: $fields, at: '/vendor/dashboard');

        $this->actingAs((new Admin())->forceFill(['id' => 1]), 'admin');
        $this->assertReads(expected: $row, model: $model, id: $id, fields: $fields, at: '/admin/dashboard');
        $this->assertReads(expected: [], model: $model, id: $id, fields: $fields, at: '/');
    }

    public function test_a_coupon_tells_its_budget_to_its_shop_and_not_to_who_uses_it(): void
    {
        $id = DB::table('coupons')->where('seller_id', WholeShop::SHOP_ID)->value('id');
        $row = (array) DB::table('coupons')->find($id);

        $this->actingAs((new Seller())->forceFill(['id' => WholeShop::SHOP_ID]), 'seller');
        $this->assertReads(expected: $row, model: Coupon::class, id: $id, fields: ['budget', 'total_uses_limit', 'shop_share_percent'], at: '/vendor/coupon/index');
        $this->assertReads(expected: [], model: Coupon::class, id: $id, fields: ['budget', 'total_uses_limit', 'shop_share_percent'], at: '/api/v1/coupon/list');
    }

    public function test_the_app_of_a_shop_reads_its_own_account_and_registration(): void
    {
        $seller = DB::table('sellers')->find(WholeShop::SHOP_ID);
        $shop = DB::table('shops')->where('seller_id', WholeShop::SHOP_ID)->first();

        $account = $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/seller-info')->assertOk();
        $this->assertSame([$seller->email, $seller->phone], [$account->json('email'), $account->json('phone')]);
        $this->assertSame([getCurrencyCode()], $account->json('wallet.currencies'), 'the balance says which money it is');
        $this->assertSame($shop->tax_identification_number, $this->getJson('/api/v3/seller/shop-info')->assertOk()->json('tax_identification_number'));
    }

    public function test_an_order_opened_on_the_phone_is_no_longer_counted_as_new(): void
    {
        DB::table('orders')->where('id', WholeShop::CUSTOMERS_ORDER)->update(['checked' => 0]);
        $asked = $this->withToken(WholeShop::SHOP_TOKEN);
        $new = $asked->getJson('/api/v3/seller/seller-center/analytics/activities')->assertOk()->json('new_order_count');

        $asked->getJson('/api/v3/seller/orders/' . WholeShop::CUSTOMERS_ORDER)->assertOk();

        $this->assertSame($new - 1, $asked->getJson('/api/v3/seller/seller-center/analytics/activities')->assertOk()->json('new_order_count'));
    }

    public function test_a_rider_reads_their_own_account_what_they_earn_and_the_telephone_of_the_shop(): void
    {
        $rider = DB::table('delivery_men')->find(WholeShop::RIDER_ID);
        $this->withToken(WholeShop::RIDER_TOKEN);

        $account = $this->getJson('/api/v2/delivery-man/info')->assertOk();
        $this->assertSame([$rider->bank_name, $rider->account_no, $rider->identity_number], [$account->json('bank_name'), $account->json('account_no'), $account->json('identity_number')]);

        $order = $this->getJson('/api/v2/delivery-man/order-details?order_id=' . WholeShop::CUSTOMERS_ORDER)->assertOk();
        $this->assertSame(DB::table('sellers')->find(WholeShop::SHOP_ID)->phone, $order->json('0.order.seller.phone'));
        $this->assertNull($order->json('0.order.seller.email'));
    }

    public function test_the_buyer_reads_who_brings_the_order_and_not_where_they_bank(): void
    {
        $rider = DB::table('delivery_men')->find(WholeShop::RIDER_ID);
        app()->instance('request', Request::create('/api/v1/customer/order/details'));
        $read = DeliveryMan::find(WholeShop::RIDER_ID)->toArray();

        $this->assertSame([$rider->f_name, $rider->phone], [$read['f_name'], $read['phone']]);
        $this->assertSame([null, null, null, []], [$read['bank_name'], $read['identity_number'], $read['fcm_token'], $read['identity_images_full_url']]);
    }

    /** It answered with the conversations of every customer of the shop. */
    public function test_the_conversations_with_a_shop_are_asked_for_by_a_customer(): void
    {
        $messages = DB::table('chattings')->where('seller_id', WholeShop::SHOP_ID)->pluck('message', 'user_id');
        $this->assertArrayHasKey(WholeShop::STRANGER_ID, $messages);

        $guest = $this->get('/message?vendor_id=' . WholeShop::SHOP_ID);
        $guest->assertRedirect();
        foreach ($messages as $message) {
            $this->assertStringNotContainsString($message, $guest->getContent());
        }

        $own = $this->actingAs(User::find(WholeShop::CUSTOMER_ID), 'customer')->get('/message?vendor_id=' . WholeShop::SHOP_ID)->assertOk();
        $this->assertStringContainsString($messages[WholeShop::CUSTOMER_ID], $own->getContent());
        $this->assertStringNotContainsString($messages[WholeShop::STRANGER_ID], $own->getContent());
    }

    /** It answered with where any order was last seen, for any number a rider asked. */
    public function test_a_rider_is_told_where_an_order_is_only_when_they_carry_it(): void
    {
        $this->withToken(WholeShop::RIDER_TOKEN);

        $this->assertSame(WholeShop::CUSTOMERS_ORDER, $this->getJson('/api/v2/delivery-man/last-location?order_id=' . WholeShop::CUSTOMERS_ORDER)->assertOk()->json('order_id'));
        $this->assertTrue(DB::table('delivery_histories')->where('order_id', WholeShop::STRANGERS_ORDER)->exists());
        $this->getJson('/api/v2/delivery-man/last-location?order_id=' . WholeShop::STRANGERS_ORDER)->assertNotFound()->assertJsonMissingPath('longitude');
    }

    /**
     * @param array<string, mixed> $expected the row, or nothing where the fields are withheld
     * @param class-string<Model> $model
     * @param list<string> $fields
     */
    private function assertReads(array $expected, string $model, int $id, array $fields, string $at): void
    {
        app()->instance('request', Request::create($at));
        $read = $model::withoutGlobalScopes()->find($id)->toArray();

        foreach ($fields as $field) {
            $this->assertArrayHasKey($field, $read, 'a released app looks for the key');
            $this->assertEquals($expected[$field] ?? null, $read[$field] ?: null, "$field at $at");
        }
    }
}
