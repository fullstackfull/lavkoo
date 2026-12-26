<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\RestAPI\v2\delivery_man\DeliveryManController;
use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsWhatOrderAnswersRead;
use Tests\Support\MethodSource;

/**
 * The review of the courier who delivered an order, as the signed-in customer: their own delivery is theirs to rate, a guest's is not (A2-10).
 *
 * A guest checkout files its order under an id from `guest_users`' own auto-increment counter, which starts at 1 exactly as the customers'
 * does, so the same integer names a registered customer and a guest, and `is_guest = 0` is the only column telling the two apart. Both
 * halves of this screen -- the review the app reads back and the rating it posts -- found the order by `customer_id` and
 * `payment_status = 'paid'` alone, so customer N could read, write and overwrite the courier's review of guest N's delivery. The courier's
 * rating is an average over these rows, so a stranger's stars landed on a real delivery man.
 *
 * Both now ask {@see \App\Services\Retention\ReviewEligibilityService::customersPaidOrder()}, which is where the PRODUCT review's own
 * eligibility already lived; that rule asks `Order::ownedByCustomer()` rather than spelling `is_guest` out a second time.
 *
 * There is a FOURTH screen of the same family, found after the first three were closed: `POST deliveryman-reviews/submit`, which the app
 * posts a new rating to and which lives in the v1 PRODUCT controller rather than beside the others. It held a fifth copy of the same query
 * and now asks the same rule.
 *
 * The other three reads of this family have no route a test can drive cheaply -- the website's two review screens render a profile page
 * that wants most of the settings table, and the app's recommendation list is a paginated catalogue query over five relations -- so the
 * last section reads their method bodies instead. That is weaker than driving them and is what holds them.
 */
class AGuestsDeliveryIsNotTheCustomersToRateTest extends ApiAddressTestCase
{
    use BuildsWhatOrderAnswersRead;

    private const THE_REVIEW = '/api/v1/customer/order/deliveryman-review';

    private const RATE_IT = '/api/v1/customer/order/deliveryman-review/update';

    /** The FOURTH screen of this family, in the v1 product controller rather than beside the three in ReviewController. */
    private const SUBMIT_IT = '/api/v1/customer/order/deliveryman-reviews/submit';

    private const COURIER_ID = 4;

    protected function setUp(): void
    {
        parent::setUp();

        // `reviews` is built with the cart's catalogue tables rather than with the store tables the base class builds.
        $this->createCartTables();
        $this->addWhatTheOrderAnswersRead();
        // What this screen writes. Declared here because only this screen writes it: `reviews` is built by the API world from what the
        // catalogue reads, and a rating of a courier carries a COMMENT rather than a product. The stars themselves are the shared
        // fixture's `rating`, which the website's seller panel averages.
        Schema::table('reviews', function (Blueprint $table): void {
            $table->text('comment')->nullable();
        });

        DB::table('delivery_men')->insert(['id' => self::COURIER_ID, 'f_name' => 'Courier', 'l_name' => 'One', 'phone' => '+966500000000']);
    }

    public function test_the_customer_reads_the_review_of_their_own_delivery(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 801);
        $this->theReviewOnRecord(orderId: 801, customerId: $customer->id, comment: 'On time');

        $this->asCustomer($customer)->getJson(self::THE_REVIEW . '?order_id=801')
            ->assertOk()
            ->assertJsonPath('comment', 'On time');
    }

    public function test_the_customer_does_not_read_the_review_of_a_guests_delivery_filed_under_their_id(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 802, isGuest: true);
        $this->theReviewOnRecord(orderId: 802, customerId: $customer->id, comment: 'A STRANGERS WORDS');

        $this->asCustomer($customer)->getJson(self::THE_REVIEW . '?order_id=802')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Invalid order');
    }

    public function test_the_customer_rates_the_courier_of_their_own_delivery(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 803);

        $this->rate(customer: $customer, orderId: 803, rating: 5)->assertOk();

        $review = DB::table('reviews')->where('order_id', 803)->first();
        $this->assertNotNull($review, 'the review of their own delivery is written');
        $this->assertSame(self::COURIER_ID, (int) $review->delivery_man_id);
        $this->assertSame((int) $customer->id, (int) $review->customer_id);
        $this->assertSame(5, (int) $review->rating);
    }

    public function test_the_customer_does_not_rate_the_courier_of_a_guests_delivery_filed_under_their_id(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 804, isGuest: true);

        $this->rate(customer: $customer, orderId: 804, rating: 1)
            ->assertStatus(403)
            ->assertJsonPath('message', 'The review is not valid');

        $this->assertSame(0, DB::table('reviews')->where('order_id', 804)->count(), 'and no star of theirs reaches the courier');
    }

    public function test_the_customer_does_not_overwrite_the_review_of_a_guests_delivery(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 805, isGuest: true);
        $this->theReviewOnRecord(orderId: 805, customerId: $customer->id, comment: 'What the guest wrote');

        $this->rate(customer: $customer, orderId: 805, rating: 1)->assertStatus(403);

        $this->assertSame('What the guest wrote', DB::table('reviews')->where('order_id', 805)->value('comment'));
        $this->assertSame(5, (int) DB::table('reviews')->where('order_id', 805)->value('rating'));
    }

    // ---- the fourth screen: the app's own submit endpoint, which asked the same half-question ---------------------------------------

    public function test_the_customer_submits_a_rating_for_their_own_delivery(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 811);

        $this->submit(customer: $customer, orderId: 811, rating: 4)->assertOk();

        $review = DB::table('reviews')->where('order_id', 811)->first();
        $this->assertNotNull($review, 'their own delivery is theirs to rate through this endpoint too');
        $this->assertSame(self::COURIER_ID, (int) $review->delivery_man_id);
        $this->assertSame(4, (int) $review->rating);
    }

    public function test_the_customer_does_not_submit_a_rating_for_a_guests_delivery_filed_under_their_id(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 812, isGuest: true);

        $this->submit(customer: $customer, orderId: 812, rating: 1)
            ->assertStatus(403)
            ->assertJsonPath('message', 'The review is not valid');

        $this->assertSame(0, DB::table('reviews')->where('order_id', 812)->count(), 'and the courier keeps the stars they earned');
    }

    /**
     * `Review::updateOrCreate()` keyed on courier, customer and order, so the guest's own row was the row this endpoint would have
     * UPDATED -- the same overwrite the update endpoint allowed, through a different door.
     */
    public function test_the_submit_endpoint_does_not_overwrite_the_review_of_a_guests_delivery(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 813, isGuest: true);
        $this->theReviewOnRecord(orderId: 813, customerId: $customer->id, comment: 'What the guest wrote');

        $this->submit(customer: $customer, orderId: 813, rating: 1)->assertStatus(403);

        $this->assertSame('What the guest wrote', DB::table('reviews')->where('order_id', 813)->value('comment'));
        $this->assertSame(5, (int) DB::table('reviews')->where('order_id', 813)->value('rating'));
    }

    public function test_an_unpaid_delivery_of_their_own_is_not_submitted_either(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 814, paid: false);

        $this->submit(customer: $customer, orderId: 814, rating: 5)->assertStatus(403);
        $this->assertSame(0, DB::table('reviews')->where('order_id', 814)->count());
    }

    public function test_an_unpaid_delivery_of_their_own_is_not_rated_either(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderDeliveredTo($customer->id, orderId: 806, paid: false);

        $this->rate(customer: $customer, orderId: 806, rating: 5)->assertStatus(403);
        $this->asCustomer($customer)->getJson(self::THE_REVIEW . '?order_id=806')->assertStatus(403);
    }

    // ---- the courier's own search, which matched customers by name and orders by id -------------------------------------------------

    /**
     * The courier searches their deliveries by the buyer's name: the ids of the customers whose name matches are plucked, and the orders of
     * those ids are listed. A guest's order whose guest id equalled one of them was listed under a name that was not the buyer's -- and the
     * courier was looking at the right parcel under the wrong person, which is how a parcel is handed to the wrong door.
     *
     * Driven by calling the method with the courier the middleware puts on the request, as the referral characterization does.
     */
    public function test_the_couriers_search_lists_the_order_of_the_customer_whose_name_matched_and_not_a_guests(): void
    {
        $customer = $this->makeCustomer(['f_name' => 'Noura', 'l_name' => 'Alqahtani']);
        $this->anOrderDeliveredTo($customer->id, orderId: 811);
        $this->anOrderDeliveredTo($customer->id, orderId: 812, isGuest: true);

        $listed = $this->theCouriersSearchFor('Noura');

        $this->assertSame([811], $listed, "the guest's order of the same id is not this customer's to be listed under their name");
    }

    /** @return array<int, int> the ids of the orders the courier's search answered with */
    private function theCouriersSearchFor(string $search): array
    {
        $request = Request::create('/api/v2/delivery-man/search', 'GET', ['search' => $search]);
        // The courier the auth middleware puts on the request: the model itself, which is what every read of it expects.
        $request['delivery_man'] = DeliveryMan::find(self::COURIER_ID);

        $answer = app(DeliveryManController::class)->search($request);

        return array_map(static fn (array $order): int => (int) $order['id'], $answer->getData(true));
    }

    // ---- the four reads of this family that no route here drives --------------------------------------------------------------------

    /**
     * Each asks the question through the rule its own screen reaches it by: the website's rating asks the eligibility service, as the two
     * routes above do, and the others ask the scope where they stand. The last row is the PRODUCT review's own eligibility, which asked
     * both halves already but spelled `is_guest` out itself; it reads the scope now, so the rule is in one place rather than two.
     *
     * Read of the method body with its comments taken out: each comment describes the matching it replaced, so a rule that read the prose
     * would be answered by the description of the defect.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function theUndrivenReads(): array
    {
        return [
            'the website rates the courier' => ['app/Http/Controllers/Web/ReviewController.php', 'addDeliveryManReview', 'customersPaidOrder('],
            'the website opens the review form' => ['app/Http/Controllers/Web/UserProfileController.php', 'submit_review', 'ownedByCustomer('],
            'the app recommends by what was bought' => ['app/Http/Controllers/RestAPI/v1/ProductController.php', 'just_for_you', 'ownedByCustomer('],
            'the product review asks whose order it was' => ['app/Services/Retention/ReviewEligibilityService.php', 'customerMayReview', 'ownedByCustomer('],
        ];
    }

    #[DataProvider('theUndrivenReads')]
    public function test_a_read_this_file_cannot_drive_still_asks_whose_order_it_is(string $file, string $method, string $theRule): void
    {
        $body = MethodSource::withoutComments(MethodSource::bodyOf($file, $method));

        $this->assertNotSame('', trim($body), "{$file} has no {$method}() to read: the screen has been renamed or removed.");
        $this->assertStringContainsString(
            $theRule,
            $body,
            "{$file}::{$method}() reads a customer's orders without the rule that leaves a guest's order out.",
        );
    }

    private function anOrderDeliveredTo(int|string $customerId, int $orderId, bool $isGuest = false, bool $paid = true): void
    {
        $this->insertOrder($orderId, [
            'customer_id' => $customerId,
            'is_guest' => $isGuest ? 1 : 0,
            'customer_type' => 'customer',
            'order_status' => 'delivered',
            'payment_status' => $paid ? 'paid' : 'unpaid',
            'payment_method' => 'cash_on_delivery',
            'delivery_man_id' => self::COURIER_ID,
            'order_amount' => 100,
        ]);
    }

    private function theReviewOnRecord(int $orderId, int|string $customerId, string $comment): void
    {
        DB::table('reviews')->insert([
            'order_id' => $orderId,
            'customer_id' => $customerId,
            'delivery_man_id' => self::COURIER_ID,
            'comment' => $comment,
            'rating' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function rate(User $customer, int $orderId, int $rating): TestResponse
    {
        return $this->asCustomer($customer)->postJson(self::RATE_IT, [
            'order_id' => $orderId,
            'comment' => 'My own words',
            'rating' => $rating,
        ]);
    }

    private function submit(User $customer, int $orderId, int $rating): TestResponse
    {
        return $this->asCustomer($customer)->postJson(self::SUBMIT_IT, [
            'order_id' => $orderId,
            'comment' => 'My own words',
            'rating' => $rating,
        ]);
    }
}
