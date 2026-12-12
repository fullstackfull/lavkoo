<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Http\Requests\UploadDigitalFileAfterSellRequest;
use App\Services\DigitalProductFileService;
use App\Services\OrderStatusHistoryService;
use App\Services\Refund\RefundClaims;
use App\Services\DeliveryManWalletService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsStaffOrderWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Three actions of the admin order panel were given an order id and never asked whether an order of that id exists.
 *
 * The vendor panel asks, because there it is also a question of whose order it is; the admin panel may touch any order, so the question was
 * left out altogether, and what the three actions did with an id that matches nothing was worse than a refusal:
 *
 *  - `updateStatus` read `null` and answered `account_has_been_deleted_you_can_not_change_the_status`, which names a cause that is not the one:
 *    the account was not deleted, the order was never there.
 *  - `updatePaymentStatus` read `null`, fell through both of its guards (in PHP 8 `null == '0'` is false), updated no row and answered
 *    `status: 1, status_change_successfully` — a success for an order that does not exist.
 *  - `updateDeliverInfo` had no lookup at all. It wrote the third-party delivery fields against the posted id, which matched no row, and
 *    toasted `updated_successfully`.
 *  - `uploadDigitalFileAfterSell` stored the uploaded file BEFORE it knew the line existed, leaving a paid file on the disk attached to
 *    nothing, and then toasted the failure.
 *
 * Each now answers `Order_not_found`, the sentence the vendor panel's own refusal uses. The last clause of each test is the other half: an
 * order that IS there is still served, so the refusal is not a blanket one.
 */
class AnAdminOrderActionAnswersAnOrderThatIsNotThereTest extends TestCase
{
    use BuildsStaffOrderWorld;
    use RestoresLanguageFiles;

    private const ORDER = 101;

    private const NO_SUCH_ORDER = 9909;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffOrderTables();
        $this->insertStaffOrder(id: self::ORDER, products: [1], extra: ['payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery', 'is_guest' => 0]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function refusal(): string
    {
        return translate('Order_not_found');
    }

    private function toastTypes(): array
    {
        return array_column(session('laravel-toaster-magic::messages', []), 'type');
    }

    public function test_a_status_change_refuses_an_order_that_is_not_there_by_its_own_cause(): void
    {
        $response = app(AdminOrderController::class)->updateStatus(
            Request::create('/admin/orders/status', 'POST', ['id' => self::NO_SUCH_ORDER, 'order_status' => 'delivered']),
            app(DeliveryManWalletService::class),
            app(OrderStatusHistoryService::class),
            app(RefundClaims::class),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['status' => 0, 'message' => $this->refusal()], $response->getData(true));
        $this->assertStringNotContainsStringIgnoringCase('account', $response->getData(true)['message']);
    }

    public function test_a_payment_status_change_refuses_an_order_that_is_not_there(): void
    {
        $response = app(AdminOrderController::class)->updatePaymentStatus(
            Request::create('/admin/orders/payment-status', 'POST', ['id' => self::NO_SUCH_ORDER, 'payment_status' => 'paid']),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['status' => 0, 'message' => $this->refusal()], $response->getData(true));
    }

    public function test_a_payment_status_change_still_serves_an_order_that_is_there(): void
    {
        $response = app(AdminOrderController::class)->updatePaymentStatus(
            Request::create('/admin/orders/payment-status', 'POST', ['id' => self::ORDER, 'payment_status' => 'paid']),
        );

        $this->assertSame(1, $response->getData(true)['status']);
        $this->assertSame('paid', DB::table('orders')->where('id', self::ORDER)->value('payment_status'));
    }

    public function test_a_delivery_info_update_refuses_an_order_that_is_not_there_and_writes_nothing(): void
    {
        $before = DB::table('orders')->orderBy('id')->get()->toArray();

        app(AdminOrderController::class)->updateDeliverInfo(
            Request::create('/admin/orders/deliver-info', 'POST', [
                'order_id' => self::NO_SUCH_ORDER,
                'delivery_service_name' => 'A courier',
                'third_party_delivery_tracking_id' => 'TRK-1',
            ]),
        );

        $this->assertSame(['error'], $this->toastTypes());
        $this->assertSame($this->refusal(), session('laravel-toaster-magic::messages')[0]['message']);
        $this->assertEquals($before, DB::table('orders')->orderBy('id')->get()->toArray());
    }

    public function test_a_delivery_info_update_still_serves_an_order_that_is_there(): void
    {
        app(AdminOrderController::class)->updateDeliverInfo(
            Request::create('/admin/orders/deliver-info', 'POST', [
                'order_id' => self::ORDER,
                'delivery_service_name' => 'A courier',
                'third_party_delivery_tracking_id' => 'TRK-1',
            ]),
        );

        $this->assertSame(['success'], $this->toastTypes());
        $this->assertSame(
            ['third_party_delivery', 'A courier', 'TRK-1'],
            array_values((array) DB::table('orders')->where('id', self::ORDER)
                ->select('delivery_type', 'delivery_service_name', 'third_party_delivery_tracking_id')->first()),
        );
    }

    public function test_an_upload_against_a_line_that_is_not_there_stores_no_file(): void
    {
        Storage::fake('public');
        Storage::fake(DigitalProductFileService::PRIVATE_DISK);

        $request = UploadDigitalFileAfterSellRequest::create('/admin/orders/digital-file-upload', 'POST', ['order_id' => self::NO_SUCH_ORDER], files: [
            'digital_file_after_sell' => UploadedFile::fake()->create('manual.zip', 4),
        ]);
        $request->setContainer(app());

        app(AdminOrderController::class)->uploadDigitalFileAfterSell($request);

        $this->assertSame(['error'], $this->toastTypes());
        $this->assertSame($this->refusal(), session('laravel-toaster-magic::messages')[0]['message']);
        $this->assertSame([], Storage::disk('public')->allFiles(DigitalProductFileService::FOLDER));
        $this->assertSame([], Storage::disk(DigitalProductFileService::PRIVATE_DISK)->allFiles(DigitalProductFileService::FOLDER));
    }

    public function test_an_upload_against_a_line_that_is_there_still_stores_the_file(): void
    {
        Storage::fake('public');
        $lineId = $this->staffOrderLineIds(self::ORDER)[0];

        $request = UploadDigitalFileAfterSellRequest::create('/admin/orders/digital-file-upload', 'POST', ['order_id' => $lineId], files: [
            'digital_file_after_sell' => UploadedFile::fake()->create('manual.zip', 4),
        ]);
        $request->setContainer(app());

        app(AdminOrderController::class)->uploadDigitalFileAfterSell($request);

        $stored = DB::table('order_details')->where('id', $lineId)->value('digital_file_after_sell');
        $this->assertNotNull($stored, 'the line must record the file it was given');
        $this->assertTrue(Storage::disk('public')->exists(DigitalProductFileService::DIRECTORY . $stored));
    }
}
