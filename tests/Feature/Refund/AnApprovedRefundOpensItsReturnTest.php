<?php

namespace Tests\Feature\Refund;

use App\Events\OrderStatusEvent;
use App\Events\RefundEvent;
use App\Http\Controllers\Admin\Order\RefundController as AdminRefundController;
use App\Http\Controllers\RestAPI\v2\seller\RefundController as SellerApiV2RefundController;
use App\Http\Controllers\RestAPI\v3\seller\RefundController as SellerApiV3RefundController;
use App\Http\Controllers\Vendor\RefundController as VendorRefundController;
use App\Http\Requests\Admin\RefundStatusRequest;
use App\Http\Requests\Vendor\RefundStatusRequest as VendorRefundStatusRequest;
use App\Models\Admin;
use App\Models\ReturnShipment;
use App\Models\Seller;
use App\Services\Refund\MarkingARefundRequestPaid;
use App\Services\RefundStatusService;
use App\Services\RefundTransactionService;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\BuildsReturnDumpTables;
use Tests\TestCase;

/**
 * Approving a refund on a physical product means goods are coming back. Two of the four surfaces recorded that; two did not.
 *
 * `ReturnLogisticsService::openForApprovedRefund()` exists for exactly this, and says so in its own docblock -- "from whichever
 * surface approved it", "written here rather than in either controller because it was in one of them and not the other, which meant
 * a refund approved at a desk lost the goods and the same refund approved on a phone did not". When that was written it reached two
 * callers: `Vendor/RefundController::updateStatus` and `RestAPI/v3/seller/RefundController`. The other two surfaces that decide the
 * same thing were never connected to it:
 *
 *  - `RestAPI/v2/seller/RefundController::refund_status_update`, the live route the older seller app builds call, and
 *  - `Admin/Order/RefundController::updateRefundStatus`, the panel -- the very desk the service's docblock describes.
 *
 * Measured on this fixture before either call was added: approving through those two wrote the refund's `approved` status and moved
 * the line to `refund_request = 2`, and `return_shipments` stayed EMPTY. With no return there is nothing for the receipt screen to
 * receive and nothing for `ReturnLogisticsService::receive()` to restock, so the units are gone from the books: the customer has the
 * money and the stock figure still says the goods were sold. Nothing reopens it afterwards either, because `change_by` is then set
 * and every surface refuses to re-decide a refund another actor decided.
 *
 * What is asserted here is the CONSEQUENCE and not the call: that one return exists for the refund, for its own order, line, product
 * and quantity, open and marked to restock. Reverting either new call turns this red.
 *
 * Three things deliberately NOT changed, each because the service already decides them and four surfaces agreeing is the point:
 * a digital line opens no return (there is nothing to send back); approving twice opens ONE (idempotent on the refund request); and
 * `rejected` and `refunded` open none -- `approved` is the word that means goods are in transit.
 */
class AnApprovedRefundOpensItsReturnTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsReferralRewardWorld;
    use BuildsReturnDumpTables;

    private const SELLERS_ORDER = 501;

    private const REFUND = 501;

    private const PRODUCT = 77;

    private const SELLER = 5;

    private const LINE_QTY = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $this->createRefundTables();
        $this->createReturnDumpTables();
        $this->buildAuditLogTable();
        $this->createTheAdministratorWhoDecides();

        Event::fake([OrderStatusEvent::class, RefundEvent::class]);

        $this->makeOrder(self::SELLERS_ORDER, $this->undeliveredVendorOrder());
        $this->makeRefundRequest(self::REFUND, self::SELLERS_ORDER, ['status' => 'pending', 'product_id' => self::PRODUCT]);

        DB::table('order_details')->where('id', self::REFUND)->update([
            'product_id' => self::PRODUCT,
            'qty' => self::LINE_QTY,
            'price' => 300,
            'refund_request' => 1,
            'product_details' => json_encode(['id' => self::PRODUCT, 'product_type' => 'physical']),
        ]);

        // The approved note the panel's own FormRequest requires once a refund is being approved.
        DB::table('refund_requests')->where('id', self::REFUND)->update(['approved_note' => 'the customer is sending it back']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function theFourSurfacesThatDecideARefund(): iterable
    {
        yield 'the admin panel' => ['admin'];
        yield 'the vendor panel' => ['vendor'];
        yield 'the seller app route' => ['v3'];
        yield 'the older seller API' => ['v2'];
    }

    /** @return iterable<string, array{string}> */
    public static function theTwoSurfacesThatOpenedNothing(): iterable
    {
        yield 'the admin panel' => ['admin'];
        yield 'the older seller API' => ['v2'];
    }

    #[DataProvider('theFourSurfacesThatDecideARefund')]
    public function test_approving_a_refund_opens_the_return_its_goods_need(string $surface): void
    {
        $this->assertSame(0, $this->returnsOpened(), 'the fixture starts with no return');

        $this->decideThrough($surface, 'approved');

        $this->assertSame(1, $this->returnsOpened(), 'the goods are coming back and nothing records it');
    }

    #[DataProvider('theFourSurfacesThatDecideARefund')]
    public function test_the_return_names_the_order_line_product_and_quantity_it_is_for(string $surface): void
    {
        $this->decideThrough($surface, 'approved');

        $return = $this->theReturn();

        $this->assertSame(self::SELLERS_ORDER, (int) $return->order_id);
        $this->assertSame(self::REFUND, (int) $return->order_details_id, 'a return without its line restocks against nothing');
        $this->assertSame(self::REFUND, (int) $return->refund_request_id);
        $this->assertSame(self::PRODUCT, (int) $return->product_id);
        $this->assertSame(self::LINE_QTY, (int) $return->qty, 'the whole line is coming back, not one unit of it');
        $this->assertSame(ReturnShipment::STATUS_AUTHORIZED, (string) $return->status);
        $this->assertSame(1, (int) $return->restock, 'whether the goods can be sold again is decided when the box is opened');
    }

    #[DataProvider('theFourSurfacesThatDecideARefund')]
    public function test_the_return_carries_the_reason_the_customer_gave(string $surface): void
    {
        $this->decideThrough($surface, 'approved');

        $this->assertSame('it arrived broken', (string) $this->theReturn()->reason);
    }

    #[DataProvider('theFourSurfacesThatDecideARefund')]
    public function test_approving_twice_opens_one_return_and_not_two(string $surface): void
    {
        $this->decideThrough($surface, 'approved');
        $this->allowAnotherDecisionBy($surface);
        $this->decideThrough($surface, 'approved');

        $this->assertSame(1, $this->returnsOpened(), 'the same goods have two returns open against them');
    }

    #[DataProvider('theFourSurfacesThatDecideARefund')]
    public function test_a_digital_line_opens_no_return_because_nothing_comes_back(string $surface): void
    {
        DB::table('order_details')->where('id', self::REFUND)->update([
            'product_details' => json_encode(['id' => self::PRODUCT, 'product_type' => 'digital']),
        ]);

        $this->decideThrough($surface, 'approved');

        $this->assertSame('approved', $this->statusOfTheRefund(), 'the refund itself is still approved');
        $this->assertSame(0, $this->returnsOpened(), 'a return that can never be received was opened for a download');
    }

    #[DataProvider('theFourSurfacesThatDecideARefund')]
    public function test_rejecting_a_refund_opens_no_return(string $surface): void
    {
        $this->decideThrough($surface, 'rejected');

        $this->assertSame('rejected', $this->statusOfTheRefund());
        $this->assertSame(0, $this->returnsOpened(), 'goods were asked for on a refund the shop refused');
    }

    /**
     * The missing call is what this closes, so it has to be the thing that fails: the two surfaces are driven with
     * `return_shipments` absent, which is how a shop stands before the installation dump is loaded, and the refund must still be
     * approved. `authorizeForRefund()` answers null on a missing table and `openForApprovedRefund()` swallows what it cannot do,
     * because the customer's money moving matters more than the paperwork about the goods.
     */
    #[DataProvider('theTwoSurfacesThatOpenedNothing')]
    public function test_the_new_call_never_fails_the_refund_it_follows(string $surface): void
    {
        $this->dropReturnDumpTables();

        $this->decideThrough($surface, 'approved');

        $this->assertSame('approved', $this->statusOfTheRefund(), 'a refund was lost to the return it could not record');
        $this->assertSame(2, $this->refundRequestOnTheLine());
    }

    public function test_all_four_surfaces_go_through_the_one_service_and_none_writes_its_own_return(): void
    {
        foreach ([
            'app/Http/Controllers/Admin/Order/RefundController.php',
            'app/Http/Controllers/Vendor/RefundController.php',
            'app/Http/Controllers/RestAPI/v2/seller/RefundController.php',
            'app/Http/Controllers/RestAPI/v3/seller/RefundController.php',
        ] as $path) {
            $source = (string) file_get_contents(base_path($path));

            $this->assertStringContainsString('openForApprovedRefund(', $source,
                $path . ' decides a refund and opens no return');
            $this->assertStringNotContainsString('ReturnShipment::create', $source,
                $path . ' writes its own return instead of asking the service that keeps it idempotent');
            $this->assertStringNotContainsString("table('return_shipments')", $source,
                $path . ' grew its own query of the table the service owns');
        }
    }

    /** The panel's own actor: the refund screen reads nothing off this row but the guard and the trail need one to exist. */
    private function createTheAdministratorWhoDecides(): void
    {
        Schema::dropIfExists('admins');
        Schema::create('admins', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('admin_role_id')->default(1);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        DB::table('admins')->insert([
            'id' => 1, 'name' => 'Admin', 'email' => 'master@example.test', 'admin_role_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function decideThrough(string $surface, string $word): void
    {
        match ($surface) {
            'admin' => $this->decideThroughTheAdminPanel($word),
            'vendor' => $this->decideThroughTheVendorPanel($word),
            'v3' => $this->decideThroughSellerApiV3($word),
            'v2' => $this->decideThroughSellerApiV2($word),
        };
    }

    private function decideThroughTheAdminPanel(string $word): void
    {
        $this->actingAs(Admin::find(1), 'admin');

        $request = RefundStatusRequest::createFrom(Request::create(
            '/admin/refund-section/refund/refund-status-update',
            'POST',
            [
                'id' => self::REFUND,
                'refund_status' => $word,
                'approved_note' => 'the customer is sending it back',
                'rejected_note' => 'the seals were broken',
            ],
        ));
        $request->setContainer(app())->setRedirector(app('redirect'));

        app(AdminRefundController::class)->updateRefundStatus(
            $request,
            app(RefundStatusService::class),
            app(RefundTransactionService::class),
            app(MarkingARefundRequestPaid::class),
        );
    }

    private function decideThroughTheVendorPanel(string $word): void
    {
        $this->actingAs(Seller::find(self::SELLER), 'seller');

        $request = VendorRefundStatusRequest::createFrom(Request::create(
            '/vendor-panel/refund/status-update',
            'POST',
            [
                'id' => self::REFUND,
                'refund_status' => $word,
                'approved_note' => 'the customer is sending it back',
                'rejected_note' => 'the seals were broken',
            ],
        ));
        $request->setContainer(app())->setRedirector(app('redirect'));

        app(VendorRefundController::class)->updateStatus($request);
    }

    private function decideThroughSellerApiV3(string $word): void
    {
        $request = Request::create('/api/v3/seller/refund-status-update', 'PUT', [
            'refund_status' => $word, 'refund_request_id' => self::REFUND, 'note' => 'the parcel is on its way back',
        ]);
        $request['seller'] = Seller::find(self::SELLER);

        app(SellerApiV3RefundController::class)->refund_status_update($request);
    }

    private function decideThroughSellerApiV2(string $word): void
    {
        $request = Request::create('/api/v2/seller/refund-status-update', 'PUT', [
            'refund_status' => $word, 'refund_request_id' => self::REFUND, 'note' => 'the parcel is on its way back',
        ], server: ['HTTP_AUTHORIZATION' => 'Bearer characterization-fixture-seller-token-0001']);

        app(SellerApiV2RefundController::class)->refund_status_update($request);
    }

    /**
     * Each surface refuses to decide a refund twice in its own way, and none of those refusals is what this is about: the question is
     * whether the SERVICE opens a second return for goods it has already authorised. So the row is put back to how it stood before
     * the first decision, and the surface asked again.
     */
    private function allowAnotherDecisionBy(string $surface): void
    {
        DB::table('refund_requests')->where('id', self::REFUND)->update([
            'status' => 'pending',
            'change_by' => null,
            'approved_count' => 0,
        ]);
    }

    private function returnsOpened(): int
    {
        if (!Schema::hasTable('return_shipments')) {
            return 0;
        }

        return DB::table('return_shipments')->where('refund_request_id', self::REFUND)->count();
    }

    private function theReturn(): object
    {
        $return = DB::table('return_shipments')->where('refund_request_id', self::REFUND)->first();

        $this->assertNotNull($return, 'no return was opened at all');

        return $return;
    }

    private function statusOfTheRefund(): string
    {
        return (string) DB::table('refund_requests')->where('id', self::REFUND)->value('status');
    }

    private function refundRequestOnTheLine(): int
    {
        return (int) DB::table('order_details')->where('id', self::REFUND)->value('refund_request');
    }
}
