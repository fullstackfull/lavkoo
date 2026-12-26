<?php

namespace Tests\Feature\Customer;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsWhatOrderAnswersRead;

/** A review that the shop took off its pages is still the one review of that order and product: writing it again is not a second row with the same number. */
class AHiddenReviewIsWrittenOverTest extends ApiAddressTestCase
{
    use BuildsWhatOrderAnswersRead;

    private const PRODUCT = 41;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createCartTables();
        $this->addWhatTheOrderAnswersRead();
        Schema::table('reviews', function (Blueprint $table): void {
            $table->text('comment')->nullable();
            $table->json('attachment')->nullable();
        });
    }

    public function test_a_review_that_the_shop_hid_is_written_over_and_stays_hidden(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrder(customer: $customer, orderId: 904);
        $this->review(customer: $customer, orderId: 904, comment: 'First')->assertOk();
        DB::table('reviews')->update(['status' => 0]);

        $this->review(customer: $customer, orderId: 904, comment: 'Second')->assertOk();

        $this->assertSame([['comment' => 'Second', 'status' => 0]], DB::table('reviews')->get(['comment', 'status'])->map(fn (object $row): array => ['comment' => $row->comment, 'status' => (int) $row->status])->all());
    }

    private function anOrder(User $customer, int $orderId): void
    {
        DB::table('orders')->insert(['id' => $orderId, 'customer_id' => $customer->id, 'is_guest' => 0, 'order_status' => 'delivered', 'payment_status' => 'paid']);
        DB::table('order_details')->insert(['order_id' => $orderId, 'product_id' => self::PRODUCT]);
    }

    private function review(User $customer, int $orderId, string $comment): TestResponse
    {
        return $this->asCustomer($customer)->postJson('/api/v1/products/reviews/submit', ['product_id' => self::PRODUCT, 'order_id' => $orderId, 'rating' => 4, 'comment' => $comment]);
    }
}
