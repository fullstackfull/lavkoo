<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A review the office took off the shop is still what its writer wrote: they read it, correct it and take its picture off, and nobody else does. */
class AReviewIsItsWritersToCorrectTest extends TestCase
{
    use OpensTheWholeShop;

    private const REVIEW = 881;

    private const ORDER = 77;

    private const ANOTHER_CUSTOMER = 987_654;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_writer_reads_and_corrects_a_review_that_is_not_shown(): void
    {
        $this->write(customer: $this->signIn()->id);

        $this->getJson($this->ofTheOrder())->assertOk()->assertJsonPath('id', self::REVIEW);
        $this->correct()->assertOk();

        $review = DB::table('reviews')->find(self::REVIEW);
        $this->assertSame(['Better on the second day', 5, 0], [$review->comment, (int) $review->rating, (int) $review->status]);
    }

    public function test_the_writer_takes_a_picture_off_it_in_the_app_and_on_the_site(): void
    {
        $this->write(customer: $this->signIn()->id);

        $this->deleteJson('/api/v1/products/review/delete-image', ['id' => self::REVIEW, 'name' => 'first.webp'])->assertOk();
        $this->assertSame(['second.webp'], json_decode(DB::table('reviews')->where('id', self::REVIEW)->value('attachment'), true));

        $this->postJson('/review-delete-image', ['id' => self::REVIEW, 'name' => 'second.webp'])->assertOk();
        $this->assertSame([], json_decode(DB::table('reviews')->where('id', self::REVIEW)->value('attachment'), true));
    }

    public function test_nobody_else_reads_or_corrects_it(): void
    {
        $this->signIn();
        $this->write(customer: self::ANOTHER_CUSTOMER);

        $this->assertSame([], $this->getJson($this->ofTheOrder())->assertOk()->json());
        $this->correct()->assertForbidden();
        $this->assertSame('Good', DB::table('reviews')->where('id', self::REVIEW)->value('comment'));
    }

    private function write(int $customer): void
    {
        DB::table('reviews')->insert([
            'id' => self::REVIEW, 'product_id' => WholeShop::PRODUCT, 'customer_id' => $customer, 'order_id' => self::ORDER, 'comment' => 'Good', 'rating' => 4,
            'attachment' => json_encode(['first.webp', 'second.webp']), 'status' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ofTheOrder(): string
    {
        return '/api/v1/products/review/' . WholeShop::PRODUCT . '/' . self::ORDER;
    }

    private function correct(): TestResponse
    {
        return $this->putJson('/api/v1/products/review/update', [
            'id' => self::REVIEW, 'product_id' => WholeShop::PRODUCT, 'order_id' => self::ORDER, 'comment' => 'Better on the second day', 'rating' => 5,
        ]);
    }
}
