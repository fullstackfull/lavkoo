<?php

namespace Tests\Feature\Fulfillment;

use App\Events\RefundEvent;
use App\Events\OrderStatusEvent;
use App\Http\Controllers\RestAPI\v2\seller\RefundController as SellerApiV2RefundController;
use App\Http\Controllers\RestAPI\v3\seller\RefundController as SellerApiV3RefundController;
use App\Models\RefundRequest;
use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * `refund_requests.status` holds one of four words, and the two routes the seller app takes checked none.
 *
 * Both panels have asked `in:pending,approved,rejected,refunded` since the counts were added in 2024 -- `Admin\RefundStatusRequest`
 * and `Vendor\RefundStatusRequest` -- and the vendor panel then indexes a four-key `$statusMapping` with the word, so an unknown one
 * would be an undefined array key there. The two API routes the seller app calls, `RestAPI/v2/seller/RefundController` and
 * `RestAPI/v3/seller/RefundController`, asked `'refund_status' => 'required'` and nothing else.
 *
 * What an unknown word costs, measured on this fixture before the bound was added:
 *
 *  - `refund_requests.status` is written with it, and `refund_statuses` gets a trail row carrying it;
 *  - none of the three `if`/`elseif` branches match, so `order_details.refund_request` is LEFT WHERE IT WAS -- the request says one
 *    thing and the line it is about says another, and the customer app reads the line;
 *  - the seller is answered `refund status updated successfully!` with a 200;
 *  - and `$refund->change_by` becomes `seller`, which is what both panels and both routes read to decide whether the decision may
 *    still be changed: the refund is now pinned at a word nothing in the shop understands.
 *
 * The vocabulary is not invented here. It is what both panels' FormRequests have always asked for, what the vendor panel's
 * `$statusMapping` maps, and what `RefundStatusService::getRefundStatusProcessData()` branches on.
 *
 * Two gaps this test left to a commit of their own, because each is a decision and not a bound, and both are now closed by
 * `Tests\Feature\Refund\TheRefundedWordSettlesTheLineAndItsPointsTest`: neither API route had the `'refunded' => 4` branch both
 * panels have, so a seller marking a line refunded through the app left `order_details.refund_request` at 2; and neither returned the
 * loyalty points the vendor panel returns on that same word. This test still owns the vocabulary -- that the word must be one of the
 * four -- and that one owns what each of the four words then does.
 */
class ARefundRequestsStatusIsOneOfTheFourTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const SELLERS_ORDER = 301;

    private const REFUND = 301;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $this->createRefundTables();

        Event::fake([OrderStatusEvent::class, RefundEvent::class]);

        $this->makeOrder(self::SELLERS_ORDER, $this->undeliveredVendorOrder());
        $this->makeRefundRequest(self::REFUND, self::SELLERS_ORDER);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** Words a caller can post that are not one of the four. */
    public static function wordsThatAreNotARefundStatus(): iterable
    {
        yield 'a word of its own'            => ['banana'];
        yield 'a real word mis-cased'        => ['Approved'];
        yield 'a real word with a space'     => ['pending '];
        yield 'a status of another column'   => ['delivered'];
        yield 'a word with the right start'  => ['approved_today'];
    }

    #[DataProvider('wordsThatAreNotARefundStatus')]
    public function test_the_seller_apps_refund_route_refuses_a_word_that_is_not_one_of_the_four(string $word): void
    {
        $response = $this->decideThroughSellerApiV3($word);

        $this->assertSame('refund_status', $this->refusalCodeOf($response));
        $this->assertSame('pending', $this->statusOfTheRefund(), 'and the refund did not move');
        $this->assertSame(1, $this->refundRequestOnTheLine(), 'nor did the line it is about');
        $this->assertNull($this->whoChangedTheRefund(), 'and nobody is recorded as having decided it');
        $this->assertSame(0, DB::table('refund_statuses')->count(), 'and no trail row was written');
        Event::assertNotDispatched(RefundEvent::class);
    }

    #[DataProvider('wordsThatAreNotARefundStatus')]
    public function test_the_older_seller_apis_refund_route_refuses_it_too(string $word): void
    {
        $response = $this->decideThroughSellerApiV2($word);

        $this->assertSame('refund_status', $this->refusalCodeOf($response));
        $this->assertSame('pending', $this->statusOfTheRefund());
        $this->assertSame(1, $this->refundRequestOnTheLine());
        $this->assertNull($this->whoChangedTheRefund());
        $this->assertSame(0, DB::table('refund_statuses')->count());
        Event::assertNotDispatched(OrderStatusEvent::class);
    }

    public function test_an_empty_status_is_refused_by_both_routes(): void
    {
        $this->assertSame('refund_status', $this->refusalCodeOf($this->decideThroughSellerApiV3('')));
        $this->assertSame('refund_status', $this->refusalCodeOf($this->decideThroughSellerApiV2('')));

        $this->assertSame('pending', $this->statusOfTheRefund());
        $this->assertSame(1, $this->refundRequestOnTheLine());
    }

    public function test_both_routes_still_write_a_word_of_the_four(): void
    {
        foreach ([
            'the seller apps refund route'  => fn () => $this->decideThroughSellerApiV3('rejected'),
            'the older seller apis route'   => fn () => $this->decideThroughSellerApiV2('rejected'),
        ] as $surface => $decide) {
            $this->resetTheRefund();

            $response = $decide();

            $this->assertNull($this->refusalCodeOf($response), $surface . ' accepts a word of the four');
            $this->assertSame('rejected', $this->statusOfTheRefund(), $surface . ' wrote the word');
            $this->assertSame(3, $this->refundRequestOnTheLine(), $surface . ' moved the line with it');
            $this->assertSame('seller', $this->whoChangedTheRefund());
        }
    }

    public function test_the_pending_word_both_routes_have_always_taken_is_still_taken(): void
    {
        $this->resetTheRefund(['status' => 'approved', 'change_by' => 'seller']);
        DB::table('order_details')->where('id', self::REFUND)->update(['refund_request' => 2]);

        $this->assertNull($this->refusalCodeOf($this->decideThroughSellerApiV3('pending')));
        $this->assertSame('pending', $this->statusOfTheRefund());
        $this->assertSame(1, $this->refundRequestOnTheLine(), 'putting a decision back to pending puts the line back with it');
    }

    public function test_the_four_writers_read_one_list_and_hold_no_copy_of_it(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v2/seller/RefundController.php',
            'app/Http/Controllers/RestAPI/v3/seller/RefundController.php',
            'app/Http/Requests/Admin/RefundStatusRequest.php',
            'app/Http/Requests/Vendor/RefundStatusRequest.php',
        ] as $path) {
            $source = (string) file_get_contents(base_path($path));

            $this->assertStringContainsString('RefundRequest::STATUSES', $source, $path . ' asks the model that owns the column');
            $this->assertStringNotContainsString('in:pending,approved,rejected,refunded', $source,
                $path . ' holds no second copy of the vocabulary');
        }
    }

    public function test_the_list_is_the_vocabulary_the_shop_already_writes(): void
    {
        $this->assertSame(['pending', 'approved', 'rejected', 'refunded'], RefundRequest::STATUSES);

        $vendorPanel = (string) file_get_contents(base_path('app/Http/Controllers/Vendor/RefundController.php'));
        foreach (RefundRequest::STATUSES as $position => $word) {
            $this->assertStringContainsString("'" . $word . "' => " . ($position + 1), $vendorPanel,
                'the vendor panel maps ' . $word . ' to a number, and would be an undefined array key without the bound');
        }
    }

    public function test_the_admin_list_has_a_tab_for_each_of_the_four_and_no_other(): void
    {
        $list = (string) file_get_contents(base_path('resources/views/admin-views/refund/list.blade.php'));

        $this->assertSame(1, preg_match("/@foreach\\(\\[([^\\]]+)\\] as \\\$statusTab\\)/", $list, $matches),
            'the list builds its tabs from a literal array of status words');

        $tabs = array_map(static fn (string $word): string => trim($word, " '"), explode(',', $matches[1]));

        $this->assertSame([], array_diff($tabs, RefundRequest::STATUSES), 'every tab is one of the four');
        $this->assertSame([], array_diff(RefundRequest::STATUSES, $tabs),
            'and every one of the four has a tab: a refund holding a fifth word appears under none of them, and no operator can reach it again');
    }

    private function decideThroughSellerApiV3(string $word)
    {
        $request = Request::create('/api/v3/seller/refund-status-update', 'PUT', [
            'refund_status' => $word, 'refund_request_id' => self::REFUND, 'note' => 'the parcel came back',
        ]);
        $request['seller'] = Seller::find(5);

        return app(SellerApiV3RefundController::class)->refund_status_update($request);
    }

    private function decideThroughSellerApiV2(string $word)
    {
        $request = Request::create('/api/v2/seller/refund-status-update', 'PUT', [
            'refund_status' => $word, 'refund_request_id' => self::REFUND, 'note' => 'the parcel came back',
        ], server: ['HTTP_AUTHORIZATION' => 'Bearer characterization-fixture-seller-token-0001']);

        return app(SellerApiV2RefundController::class)->refund_status_update($request);
    }

    private function refusalCodeOf($response): ?string
    {
        return $response->getData(true)['errors'][0]['code'] ?? null;
    }

    private function statusOfTheRefund(): string
    {
        return (string) DB::table('refund_requests')->where('id', self::REFUND)->value('status');
    }

    private function whoChangedTheRefund(): ?string
    {
        return DB::table('refund_requests')->where('id', self::REFUND)->value('change_by');
    }

    private function refundRequestOnTheLine(): int
    {
        return (int) DB::table('order_details')->where('id', self::REFUND)->value('refund_request');
    }

    private function resetTheRefund(array $attributes = []): void
    {
        DB::table('refund_requests')->where('id', self::REFUND)->update($attributes + [
            'status' => 'pending', 'change_by' => null, 'approved_note' => null, 'rejected_note' => null,
        ]);
        DB::table('order_details')->where('id', self::REFUND)->update(['refund_request' => 1]);
        DB::table('refund_statuses')->delete();
    }
}
