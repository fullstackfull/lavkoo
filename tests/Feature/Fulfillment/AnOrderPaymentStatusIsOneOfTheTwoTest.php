<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Http\Controllers\Vendor\Order\OrderController as VendorOrderController;
use App\Models\Order;
use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffOrderWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * `orders.payment_status` holds one of two words, and the two screens that let a person change it checked neither.
 *
 * Both panels did `update(data: ['payment_status' => $request['payment_status']])` with no validation of any kind. Driven on this tree
 * before the fix:
 *
 *  - `payment_status=banana` was STORED as `banana` and answered `status: 1, status_change_successfully`;
 *  - a request carrying no `payment_status` at all reached the UPDATE with `null` and was a **500** --
 *    `NOT NULL constraint failed: orders.payment_status` -- after the lookup had already passed.
 *
 * The three API routes that change this status have asked `in:paid,unpaid` all along (seller v2, seller v3, and the courier's, which asks
 * for `paid` alone), so the panels were the only writers of the column that asked nothing. That is why the asymmetry net could not see
 * this: it compares the admin screen with its vendor twin, and here the two are equally unchecked.
 *
 * What it costs is not a bad word in a column. The platform reads this column by `== 'paid'` in dozens of places -- vendor earnings, the
 * due-payment flows, every transaction report, the refund eligibility -- so an order whose status is neither is permanently un-payable,
 * un-earnable and invisible, with no error anywhere to say so.
 *
 * The list lives on the model that owns the column (`Order::PAYMENT_STATUSES`) and the three API rule strings now read it, so there is one
 * definition and not five. The admin's own right to put a paid order back to unpaid is untouched: that is the role difference between the
 * two panels, and the vendor's refusal of it is asserted here so this change cannot be read as having removed it.
 */
class AnOrderPaymentStatusIsOneOfTheTwoTest extends TestCase
{
    use BuildsStaffOrderWorld;
    use RestoresLanguageFiles;

    private const ADMINS_ORDER = 101;

    private const SELLERS_ORDER = 102;

    private const SELLER = 7;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffOrderTables();
        $this->insertStaffOrder(id: self::ADMINS_ORDER, products: [1], extra: ['payment_status' => 'unpaid', 'is_guest' => 0]);
        $this->insertStaffOrder(id: self::SELLERS_ORDER, products: [1], extra: [
            'payment_status' => 'unpaid', 'is_guest' => 0, 'seller_is' => 'seller', 'seller_id' => self::SELLER,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function statusesThatAreNotAStatus(): iterable
    {
        yield 'a word of its own'        => [['payment_status' => 'banana']];
        yield 'the right word mis-cased' => [['payment_status' => 'Paid']];
        yield 'an empty string'          => [['payment_status' => '']];
        yield 'nothing at all'           => [[]];
        yield 'an array'                 => [['payment_status' => ['paid']]];
    }

    #[DataProvider('statusesThatAreNotAStatus')]
    public function test_the_admin_panel_refuses_a_payment_status_that_is_not_one_of_the_two(array $posted): void
    {
        $response = app(AdminOrderController::class)->updatePaymentStatus(
            Request::create('/admin/orders/payment-status', 'POST', $posted + ['id' => self::ADMINS_ORDER]),
        );

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, $response->getData(true)['status']);
        $this->assertSame('unpaid', DB::table('orders')->where('id', self::ADMINS_ORDER)->value('payment_status'));
    }

    #[DataProvider('statusesThatAreNotAStatus')]
    public function test_the_vendor_panel_refuses_a_payment_status_that_is_not_one_of_the_two(array $posted): void
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER, 'f_name' => 'Shop']), 'seller');

        $response = app(VendorOrderController::class)->updatePaymentStatus(
            Request::create('/vendor/orders/payment-status', 'POST', $posted + ['id' => self::SELLERS_ORDER]),
        );

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, $response->getData(true)['status']);
        $this->assertSame('unpaid', DB::table('orders')->where('id', self::SELLERS_ORDER)->value('payment_status'));
    }

    public function test_both_words_are_still_written_by_the_admin_panel(): void
    {
        foreach (Order::PAYMENT_STATUSES as $status) {
            $response = app(AdminOrderController::class)->updatePaymentStatus(
                Request::create('/admin/orders/payment-status', 'POST', ['id' => self::ADMINS_ORDER, 'payment_status' => $status]),
            );

            $this->assertSame(1, $response->getData(true)['status'], $status . ' is one of the two');
            $this->assertSame($status, DB::table('orders')->where('id', self::ADMINS_ORDER)->value('payment_status'));
        }
    }

    public function test_the_vendor_panel_still_writes_paid_and_still_refuses_to_take_it_back(): void
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER, 'f_name' => 'Shop']), 'seller');

        $paid = app(VendorOrderController::class)->updatePaymentStatus(
            Request::create('/vendor/orders/payment-status', 'POST', ['id' => self::SELLERS_ORDER, 'payment_status' => 'paid']),
        );

        $this->assertSame(1, $paid->getData(true)['status']);
        $this->assertSame('paid', DB::table('orders')->where('id', self::SELLERS_ORDER)->value('payment_status'));

        $back = app(VendorOrderController::class)->updatePaymentStatus(
            Request::create('/vendor/orders/payment-status', 'POST', ['id' => self::SELLERS_ORDER, 'payment_status' => 'unpaid']),
        );

        $this->assertSame(0, $back->getData(true)['status'], 'a vendor may not put a paid order back to unpaid');
        $this->assertSame('paid', DB::table('orders')->where('id', self::SELLERS_ORDER)->value('payment_status'));
    }

    public function test_the_three_api_routes_read_the_same_list_as_the_panels(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v3/seller/OrderController.php',
            'app/Http/Controllers/RestAPI/v2/seller/OrderController.php',
        ] as $path) {
            $source = (string) file_get_contents(base_path($path));

            $this->assertStringContainsString('Rule::in(Order::PAYMENT_STATUSES)', $source, $path . ' asks the model, not a string of its own');
            $this->assertStringNotContainsString('in:paid,unpaid', $source, $path . ' holds no second copy of the list');
        }

        $this->assertSame(['paid', 'unpaid'], Order::PAYMENT_STATUSES);
    }
}
