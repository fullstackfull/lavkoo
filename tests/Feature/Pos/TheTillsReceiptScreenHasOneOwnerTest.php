<?php

namespace Tests\Feature\Pos;

use App\Enums\ViewPaths\Vendor\POSOrder;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorPosOrders;
use Illuminate\Support\Facades\DB;
use ReflectionClass;

/**
 * The receipt screen of a past counter sale, which each panel has in exactly one place.
 *
 * `POST admin/pos/order-details/{id}` was the vendor's method copied whole, gate and all: it read `auth('seller')->id()`, looked a
 * VENDOR up by it, and refused when `$vendor['pos_status'] == 0`. On the admin panel that id is null, no vendor row matches, and
 * `null == 0` holds, so every reader was warned `access_denied!!` and sent away -- measured as a 302 to `/`, never a rendering. And
 * if it HAD been reached it could not have drawn the screen either: it passed `order` and nothing else, where
 * `admin-views.pos.order.order-details` reads `previousOrder`, `nextOrder` and `totalDelivered` as well, each of them an
 * `Undefined variable` the moment the view is rendered. Measured, in that order: 302 to `/` before, then
 * `Undefined variable $previousOrder` with the gate removed.
 *
 * The screen has an owner that fills it: `Admin\Order\OrderController::getView` at `admin/orders/details/{id}`, which composes the
 * twenty variables it reads and refuses an order that is not there with `Order_not_found`. So the till's route forwards there
 * rather than keeping a copy that cannot be drawn.
 *
 * The vendor's copy was worse and reached by nothing at all: `getOrderDetails()` was routed by no route and called by nothing but
 * its own `index()`, it named `POSOrder::ORDER_DETAILS[VIEW]` -- a constant that class does not declare -- and it read the order by
 * ID ALONE, where the panel's live screen asks `['id', 'seller_id', 'seller_is']`. It is deleted; `index()` stays because
 * `ControllerInterface` requires it of every controller, and forwards to the live screen the same way.
 */
class TheTillsReceiptScreenHasOneOwnerTest extends PosTillTestCase
{
    private const PRODUCT = 955;

    public function test_the_admin_till_sends_a_reader_of_a_past_sale_to_the_screens_owner(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: self::ADMIN_TILL, price: 100.0);
        $this->givenCartAtTill(self::ADMIN_TILL, [self::PRODUCT => ['quantity' => 1, 'price' => 100.0]]);
        $this->placeSaleAtTill(self::ADMIN_TILL, amount: 100.0);

        $orderId = (int) DB::table('orders')->orderByDesc('id')->value('id');

        $this->actingAtTill(self::ADMIN_TILL)
            ->post('/admin/pos/order-details/' . $orderId)
            ->assertRedirect('/admin/orders/details/' . $orderId);
    }

    /** The refusal that used to be the only answer this route ever gave. */
    public function test_no_reader_of_a_past_sale_is_refused_with_the_vendor_guards_warning(): void
    {
        $answer = $this->actingAtTill(self::ADMIN_TILL)->post('/admin/pos/order-details/1');

        $this->assertStringNotContainsString('access_denied', json_encode(session('laravel-toaster-magic::messages') ?? []),
            'the admin screen still refuses with the vendor guard\'s warning');
        $answer->assertRedirect('/admin/orders/details/1');
    }

    public function test_the_vendor_till_sends_a_reader_of_a_past_sale_to_its_own_scoped_screen(): void
    {
        $this->actingAtTill(self::VENDOR_TILL);

        $answer = app(VendorPosOrders::class)->index(null, '1');

        $this->assertSame(url('/vendor/orders/details/1'), $answer->headers->get('Location'));
    }

    /** The copy that could not have drawn anything: its view name was a constant the class does not declare. */
    public function test_the_vendor_tills_own_copy_of_the_screen_is_gone(): void
    {
        $this->assertFalse(method_exists(VendorPosOrders::class, 'getOrderDetails'),
            'the vendor till declares a receipt screen of its own again');
        $this->assertFalse((new ReflectionClass(POSOrder::class))->hasConstant('ORDER_DETAILS'),
            'ORDER_DETAILS is declared now, so the deleted copy would have to be read again before it is called a dead one');
    }

    /** Neither till composes the screen itself, which is how a second half-filled copy arrives. */
    public function test_neither_tills_order_controller_renders_the_receipt_screen_itself(): void
    {
        foreach ([
            'app/Http/Controllers/Admin/POS/POSOrderController.php' => 'admin-views.pos.order.order-details',
            'app/Http/Controllers/Vendor/POS/POSOrderController.php' => 'vendor-views.pos.order.order-details',
        ] as $till => $screen) {
            $this->assertStringNotContainsString("view('" . $screen . "'", (string) file_get_contents(base_path($till)),
                $till . ' renders the receipt screen itself again, where its owner composes it');
        }
    }
}
