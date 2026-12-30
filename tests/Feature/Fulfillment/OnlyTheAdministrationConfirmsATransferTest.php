<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Http\Controllers\RestAPI\v2\delivery_man\DeliveryManController;
use App\Http\Controllers\RestAPI\v2\seller\OrderController as SellerApiV2OrderController;
use App\Http\Controllers\RestAPI\v3\seller\OrderController as SellerApiV3OrderController;
use App\Http\Controllers\RestAPI\v3\seller\OrderEditController;
use App\Http\Controllers\Vendor\Order\OrderController as VendorOrderController;
use App\Models\Admin;
use App\Models\Seller;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * Decision 3 of the owner: the money of a transfer or an online order is in when the gateway or the administration says so. No door of a shop
 * and no door of a rider writes it, whichever way they come; the cash of a cash-on-delivery order is theirs to write, as it always was.
 */
class OnlyTheAdministrationConfirmsATransferTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsReferralRewardWorld;

    private const ORDER = 610;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $this->theBalanceOfAnEditIsKeptAsTheShopKeepsIt();
        $this->buildAuditLogTable();
        DB::table('audit_logs')->delete();
        AuditLogger::forget();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    private function theBalanceOfAnEditIsKeptAsTheShopKeepsIt(): void
    {
        Schema::dropIfExists('order_edit_histories');
        (require base_path('database/migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
    }

    private function anOrder(array $attributes = []): void
    {
        $this->makeOrder(id: self::ORDER, attributes: $attributes + [
            'order_status' => 'confirmed',
            'payment_status' => 'unpaid',
            'payment_method' => 'offline_payment',
            'seller_id' => self::SELLER_ID,
            'seller_is' => 'seller',
            'delivery_man_id' => self::DELIVERY_MAN_ID,
            'order_amount' => 240,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function doorsOfTheShopAndTheRider(): array
    {
        return array_map(static fn (string $door): array => [$door], array_combine($doors = [
            'vendor payment status', 'vendor mark as paid', 'seller v2 payment status', 'seller v3 payment status', 'seller v3 saves the order as paid',
            'rider payment status',
            'vendor delivers', 'seller v2 delivers', 'seller v3 delivers', 'seller v3 saves the order as delivered', 'rider delivers',
        ], $doors));
    }

    private function goThrough(string $door): mixed
    {
        $v2 = ['HTTP_AUTHORIZATION' => 'Bearer ' . self::SELLER_V2_AUTH_TOKEN];
        $paid = ['order_id' => self::ORDER, 'id' => self::ORDER, 'payment_status' => 'paid'];

        return match ($door) {
            'vendor payment status' => $this->asTheVendor(fn () => app(VendorOrderController::class)->updatePaymentStatus(Request::create('/x', 'POST', $paid))),
            'vendor mark as paid' => $this->asTheVendor(fn () => app(VendorOrderController::class)->orderDueAmountMarkAsPaid(Request::create('/x', 'POST', $paid))),
            'seller v2 payment status' => app(SellerApiV2OrderController::class)->update_payment_status(Request::create('/x', 'PUT', $paid, server: $v2)),
            'seller v3 payment status' => app(SellerApiV3OrderController::class)->update_payment_status($this->asTheSellerApp(Request::create('/x', 'PUT', $paid))),
            'seller v3 saves the order as paid' => app(SellerApiV3OrderController::class)->updateOrderDetails($this->asTheSellerApp(Request::create('/x', 'POST', $paid))),
            'rider payment status' => app(DeliveryManController::class)->order_payment_status_update(
                Request::create('/x', 'PUT', $paid)->merge(['delivery_man' => ['id' => self::DELIVERY_MAN_ID, 'f_name' => 'Rami', 'l_name' => 'Rider']]),
            ),
            'vendor delivers' => $this->deliverThroughVendorPanel(self::ORDER),
            'seller v2 delivers' => $this->deliverThroughSellerApiV2(self::ORDER),
            'seller v3 delivers' => $this->deliverThroughSellerApiV3OrderDetailStatus(self::ORDER),
            'seller v3 saves the order as delivered' => $this->deliverThroughSellerApiV3UpdateOrderDetails(self::ORDER),
            'rider delivers' => $this->deliverThroughDeliveryManApp(self::ORDER),
        };
    }

    private function asTheVendor(callable $call): mixed
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor']), 'seller');

        return $call();
    }

    private function asTheSellerApp(Request $request): Request
    {
        $request['seller'] = Seller::find(self::SELLER_ID);

        return $request;
    }

    /** @return array{string, string, float, float} */
    private function theRecord(): array
    {
        $order = DB::table('orders')->where('id', self::ORDER)->first();

        return [$order->order_status, $order->payment_status, (float) $order->order_amount, (float) $order->edit_due_amount];
    }

    #[DataProvider('doorsOfTheShopAndTheRider')]
    public function test_no_door_of_the_shop_or_the_rider_confirms_a_transfer(string $door): void
    {
        $this->anOrder();

        $answer = $this->goThrough($door);

        $this->assertSame(['confirmed', 'unpaid', 240.0, 0.0], $this->theRecord(), $door);
        $this->assertSame(0, DB::table('seller_wallets')->where('total_earning', '>', 0)->count(), 'the shop earned a transfer nobody confirmed');
        $this->assertSame(0, DB::table('audit_logs')->count());
        if ($answer instanceof JsonResponse) {
            $this->assertNotEmpty($answer->getData(true)['message'], $door . ' refuses without a word the app can show');
        }
    }

    #[DataProvider('doorsOfTheShopAndTheRider')]
    public function test_no_door_of_the_shop_or_the_rider_confirms_an_online_payment(string $door): void
    {
        $this->anOrder(['payment_method' => 'paymob']);

        $this->goThrough($door);

        $this->assertSame(['confirmed', 'unpaid', 240.0, 0.0], $this->theRecord(), $door);
    }

    /** The sheet of the seller app saves the payment, the status and the delivery together, and one after the other. */
    public function test_an_online_order_is_not_first_called_paid_and_then_delivered(): void
    {
        $this->anOrder(['payment_method' => 'paymob']);

        $said = $this->goThrough('seller v3 saves the order as paid');
        $this->goThrough('seller v3 saves the order as delivered');

        $this->assertSame([403, 'The administration confirms this payment. Please wait for it.'], [$said->status(), $said->getData(true)['errors'][0]['message']]);
        $this->assertSame(['confirmed', 'unpaid', 240.0, 0.0], $this->theRecord());
    }

    public function test_the_sheet_of_the_seller_app_still_saves_everything_else_of_an_order_that_waits_for_its_payment(): void
    {
        $this->anOrder(['payment_method' => 'paymob', 'deliveryman_charge' => 0]);
        $save = fn (array $sent): JsonResponse => app(SellerApiV3OrderController::class)->updateOrderDetails(
            $this->asTheSellerApp(Request::create('/x', 'POST', ['order_id' => self::ORDER] + $sent)),
        );

        $this->assertSame(200, $save(['payment_status' => 'unpaid', 'deliveryman_charge' => 12])->status());
        $this->assertSame(12.0, (float) DB::table('orders')->where('id', self::ORDER)->value('deliveryman_charge'));

        DB::table('orders')->where('id', self::ORDER)->update(['payment_status' => 'paid']);
        $this->assertSame(200, $save(['payment_status' => 'paid', 'deliveryman_charge' => 15])->status(), 'a status that does not change is no question');
        $this->assertSame(15.0, (float) DB::table('orders')->where('id', self::ORDER)->value('deliveryman_charge'));
    }

    public function test_cash_recorded_on_the_sheet_of_the_seller_app_leaves_its_line(): void
    {
        $this->anOrder(['payment_method' => 'cash_on_delivery']);

        $this->goThrough('seller v3 saves the order as paid');

        $this->assertSame('paid', $this->theRecord()[1]);
        $this->assertSame('order.payment_recorded_by_hand', DB::table('audit_logs')->sole()->action);
    }

    /** "Confirm the payment first" is a task the shop cannot do. */
    #[DataProvider('doorsOfTheShopAndTheRider')]
    public function test_who_waits_for_the_administration_is_told_so(string $door): void
    {
        $this->anOrder();
        $answer = $this->goThrough($door);

        $said = $answer instanceof JsonResponse ? $answer->getData(true)['message'] : (string) json_encode(session()->all());

        $this->assertStringContainsString('The administration confirms this payment', $said, $door);
    }

    /** An order that is paid, was edited, and whose balance the customer says they transferred. */
    public function test_a_balance_that_is_not_cash_waits_for_the_administration_too(): void
    {
        foreach (['rider payment status', 'rider delivers'] as $door) {
            DB::table('orders')->delete();
            DB::table('order_edit_histories')->delete();
            $this->anOrder(['payment_status' => 'paid', 'edit_due_amount' => 50]);
            $this->aBalance(['order_due_payment_method' => 'offline_payment']);

            $this->goThrough($door);

            $this->assertSame(['confirmed', 'paid', 240.0, 50.0], $this->theRecord(), $door);
            $this->assertSame('unpaid', DB::table('order_edit_histories')->value('order_due_payment_status'), $door);
        }
    }

    /** Turned to cash by the shop, a transfer the customer says they made would leave the administration's list and be asked for again at the door. */
    public function test_a_shop_does_not_turn_a_transfer_that_waits_to_be_confirmed_into_cash(): void
    {
        $this->anOrder(['payment_status' => 'paid', 'edit_due_amount' => 50]);
        $this->aBalance(['order_due_payment_method' => 'offline_payment']);
        $asked = Request::create('/x', 'POST', ['order_id' => self::ORDER, 'order_due_amount' => 50]);

        $this->asTheVendor(fn () => app(VendorOrderController::class)->orderDueAmountSwitchToCOD($asked));
        $answer = app(OrderEditController::class)->assignOrderInCOD($this->asTheSellerApp(clone $asked));

        $this->assertSame('offline_payment', DB::table('order_edit_histories')->value('order_due_payment_method'));
        $this->assertSame(403, $answer->status());
        $this->assertNotEmpty($answer->getData(true)['errors'][0]['message']);

        DB::table('order_edit_histories')->update(['order_due_payment_method' => null]);
        app(OrderEditController::class)->assignOrderInCOD($this->asTheSellerApp(clone $asked));
        $this->assertSame('cash_on_delivery', DB::table('order_edit_histories')->value('order_due_payment_method'), 'a balance nobody claimed is still the shop\'s to collect');
    }

    public function test_the_rider_writes_a_balance_the_customer_pays_in_cash_and_his_name_stands_beside_it(): void
    {
        $this->anOrder(['payment_status' => 'paid', 'edit_due_amount' => 50]);
        $this->aBalance(['order_due_payment_method' => 'cash_on_delivery']);

        $this->goThrough('rider payment status');

        $this->assertSame(['confirmed', 'paid', 290.0, 0.0], $this->theRecord());
        $line = DB::table('audit_logs')->sole();
        $this->assertSame(['delivery_man', self::DELIVERY_MAN_ID, 'Rami Rider'], [$line->actor_type, (int) $line->actor_id, $line->actor_name]);
        $this->assertEquals(['payment_status' => 'paid', 'edit_due_amount' => 50], json_decode($line->before, true), 'MySQL keeps the keys of a JSON column in its own order');
        $this->assertEquals(['payment_status' => 'paid', 'edit_due_amount' => 0], json_decode($line->after, true), 'MySQL keeps the keys of a JSON column in its own order');
    }

    public function test_cash_on_delivery_is_written_and_delivered_as_it_was(): void
    {
        foreach (['vendor payment status', 'vendor mark as paid', 'seller v2 payment status', 'rider payment status', 'vendor delivers', 'seller v3 delivers', 'rider delivers'] as $door) {
            DB::table('orders')->delete();
            DB::table('order_transactions')->delete();
            DB::table('order_edit_histories')->delete();
            $this->anOrder(['payment_method' => 'cash_on_delivery']);

            $this->goThrough($door);

            $this->assertSame('paid', $this->theRecord()[1], $door);
        }
    }

    public function test_the_administration_confirms_the_transfer_once_and_its_name_stands_beside_it(): void
    {
        $this->anOrder(['edit_due_amount' => 0]);
        $this->actingAs((new Admin())->forceFill(['id' => 9, 'name' => 'The payments desk']), 'admin');
        $confirm = fn () => app(AdminOrderController::class)->orderDueAmountMarkAsPaid(Request::create('/x', 'POST', ['order_id' => self::ORDER]));

        $confirm();
        $confirm();

        $this->assertSame(['confirmed', 'paid', 240.0, 0.0], $this->theRecord());
        $line = DB::table('audit_logs')->sole();
        $this->assertSame(['admin', 9, 'The payments desk'], [$line->actor_type, (int) $line->actor_id, $line->actor_name]);
        $this->assertSame('order.payment_recorded_by_hand', $line->action);
        $this->assertSame((string) self::ORDER, $line->subject_id);
        $this->assertSame([['payment_status' => 'unpaid'], ['payment_status' => 'paid']], [json_decode($line->before, true), json_decode($line->after, true)]);
        $this->assertNotNull($line->created_at);

        $this->deliverThroughAdminPanel(self::ORDER);
        $this->assertSame('delivered', $this->theRecord()[0], 'and the confirmed order goes its way');
    }

    private function aBalance(array $attributes): void
    {
        DB::table('order_edit_histories')->insert($attributes + [
            'u_id' => (string) Str::uuid(), 'order_id' => self::ORDER, 'order_amount' => 290, 'order_due_amount' => 50, 'order_due_payment_status' => 'unpaid', 'order_return_amount' => 0,
            'order_return_payment_status' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
