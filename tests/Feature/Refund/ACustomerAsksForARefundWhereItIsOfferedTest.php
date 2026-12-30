<?php

namespace Tests\Feature\Refund;

use App\Events\RefundEvent;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\LoadsPassportKeys;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\TestCase;

/**
 * The pages of an order offer a return of what was delivered and is within its days; the doors behind them took a request for anything, so the money of
 * an order nobody had paid could be asked for, and the desk paid it into the wallet. The doors refuse now what is certainly wrong, and take whatever
 * the page offers.
 */
class ACustomerAsksForARefundWhereItIsOfferedTest extends TestCase
{
    use BuildsReferralRewardWorld;
    use LoadsPassportKeys;

    private const ORDER = 400;

    private const LINE = 401;

    private const CUSTOMER = 2;

    private const NOT_PAID = 'This order has not been paid yet, so there is nothing to refund';

    private const NOT_HERE = 'This item cannot be returned here. Please ask the shop';

    private const DAYS_OVER = 'Past its return period';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-30 12:00:00');
        $this->loadPassportKeys();
        $this->setUpReferralRewardWorld();
        $this->createRefundTables();
        LoyaltyTables::create();
        Event::fake([RefundEvent::class]);
        View::addLocation(resource_path('themes/default'));

        $this->setSetting(type: 'refund_day_limit', value: '14');
        $this->makeOrder(self::ORDER);
        DB::table('order_details')->insert([
            'id' => self::LINE, 'order_id' => self::ORDER, 'product_id' => 1, 'seller_id' => self::SELLER_ID, 'qty' => 1, 'price' => 200, 'refund_request' => 0,
            'delivery_status' => 'delivered', 'payment_status' => 'paid', 'refund_started_at' => now()->subDay(),
            'product_details' => json_encode(['id' => 1, 'name' => 'A dress', 'slug' => 'a-dress', 'product_type' => 'physical']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->restoreLanguageFiles();
        $this->removePassportKeys();

        parent::tearDown();
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string, string}> the order, its line, the days allowed, what the customer reads */
    public static function whatIsNotOffered(): array
    {
        return [
            'nobody paid it' => [['order_status' => 'pending', 'payment_status' => 'unpaid'], ['refund_started_at' => null], '14', self::NOT_PAID],
            'nobody paid it, in a shop that set no days' => [['order_status' => 'pending', 'payment_status' => 'unpaid'], ['refund_started_at' => null], '0', self::NOT_PAID],
            'paid and cancelled' => [['order_status' => 'canceled'], [], '14', self::NOT_HERE],
            'paid and never handed over' => [['order_status' => 'failed'], [], '14', self::NOT_HERE],
            'paid and already back in the shop' => [['order_status' => 'returned'], [], '14', self::NOT_HERE],
            'the days are over' => [[], ['refund_started_at' => '2026-12-15 11:59:00'], '14', self::DAYS_OVER],
        ];
    }

    #[DataProvider('whatIsNotOffered')]
    public function test_what_the_page_does_not_offer_no_door_takes(array $order, array $line, string $days, string $said): void
    {
        $this->theOrderIs($order, $line, $days);

        $this->assertStringNotContainsString('refundModal' . self::LINE, $this->thePage());

        $this->askInTheApp()->assertStatus(302)->assertContent(json_encode($said));
        $this->askOnTheWebsite();

        $this->assertSame([$said], array_column(session('toastr::messages'), 'message'));
        $this->assertSame(0, DB::table('refund_requests')->count());
        $this->assertSame(0, (int) DB::table('order_details')->where('id', self::LINE)->value('refund_request'));
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function whatIsOffered(): array
    {
        return [
            'delivered yesterday' => [[], []],
            'the last day begins' => [[], ['refund_started_at' => '2026-12-16 12:00:00']],
            'delivered and still said to be unpaid' => [['payment_status' => 'unpaid'], ['payment_status' => 'unpaid']],
            'a digital good' => [[], ['product_details' => '{"id":1,"name":"A pattern","slug":"a-pattern","product_type":"digital","digital_product_type":"ready_product"}']],
        ];
    }

    #[DataProvider('whatIsOffered')]
    public function test_what_the_page_offers_the_app_may_ask_for(array $order, array $line): void
    {
        $this->theOrderIs($order, $line);
        $this->assertStringContainsString('refundModal' . self::LINE, $this->thePage());

        $this->askInTheApp()->assertOk();

        $this->assertSame('pending', DB::table('refund_requests')->where('order_details_id', self::LINE)->value('status'));
    }

    #[DataProvider('whatIsOffered')]
    public function test_what_the_page_offers_the_website_takes(array $order, array $line): void
    {
        $this->theOrderIs($order, $line);

        $this->askOnTheWebsite();

        $this->assertSame('pending', DB::table('refund_requests')->where('order_details_id', self::LINE)->value('status'));
    }

    /** @return array<string, array{array<string, mixed>, string}> the line and the days allowed */
    public static function whatTheShopLeavesOpen(): array
    {
        return ['a shop that set no days' => [[], '0'], 'a line that does not say when it arrived' => [['refund_started_at' => null], '14']];
    }

    #[DataProvider('whatTheShopLeavesOpen')]
    public function test_what_the_shop_leaves_open_is_taken_as_before(array $line, string $days): void
    {
        $this->theOrderIs([], $line, $days);

        $this->askInTheApp()->assertOk();

        $this->assertSame(1, DB::table('refund_requests')->count());
    }

    public function test_both_doors_take_a_request_through_the_last_day_as_the_app_offers_it(): void
    {
        $this->theOrderIs([], ['refund_started_at' => '2026-12-15 12:01:00']);
        $this->askInTheApp()->assertOk();

        DB::table('refund_requests')->delete();
        $this->theOrderIs([], ['refund_request' => 0]);
        $this->askOnTheWebsite();

        $this->assertSame(1, DB::table('refund_requests')->count());
    }

    public function test_a_second_request_is_answered_as_it_always_was(): void
    {
        $this->askInTheApp()->assertOk();

        $this->askInTheApp()->assertStatus(302);
        $this->assertStringNotContainsString('refundModal' . self::LINE, $this->thePage());
        $this->assertSame(1, DB::table('refund_requests')->count());
    }

    private function theOrderIs(array $order, array $line, string $days = '14'): void
    {
        $this->setSetting(type: 'refund_day_limit', value: $days);
        DB::table('orders')->where('id', self::ORDER)->update($order + ['updated_at' => now()]);
        DB::table('order_details')->where('id', self::LINE)->update($line + ['updated_at' => now()]);
    }

    private function askInTheApp(): TestResponse
    {
        return $this->actingAs(User::query()->findOrFail(self::CUSTOMER), 'api')->withHeader('Authorization', 'Bearer test-token')
            ->postJson('/api/v1/customer/order/refund-store', $this->request());
    }

    private function askOnTheWebsite(): void
    {
        $this->actingAs(User::query()->findOrFail(self::CUSTOMER), 'customer')->post(route('refund-store'), $this->request())->assertRedirect();
    }

    /** @return array<string, mixed> */
    private function request(): array
    {
        return ['order_details_id' => self::LINE, 'amount' => 200, 'refund_reason' => 'Damaged on arrival'];
    }

    /** The things of the order as its page shows them, from the copies the lines keep of their products. */
    private function thePage(): string
    {
        $order = Order::query()->with('details')->findOrFail(self::ORDER);
        $order->details->each(static fn (OrderDetail $line) => $line->setRelation('product', null)->setRelation('productAllStatus', null));

        return view('web-views.users-profile.orders._things', ['order' => $order])->render();
    }
}
