<?php

namespace Tests\Feature\SellerV3;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerApiStaff;
use Tests\Support\BuildsSellerApiWorld;
use Tests\TestCase;

/**
 * A database error inside an AI helper is answered as the JSON refusal its catch block was written to return.
 *
 * Every handler of this module is a `try` around one AI call and a `catch` that hands the exception to
 * `Controller::errorResponse(string $message, int $status)`. Forty-eight of those catch blocks worked the status out
 * for themselves with `$e->getCode() > 0 ? $e->getCode() : 500`, and a `QueryException` carries its SQLSTATE -- a
 * STRING, '42S02' or 'HY000' -- as its code. A non-numeric string satisfies `> 0` under PHP's loose comparison, so the
 * ternary handed a string to a parameter declared `int` and the catch block raised a `TypeError` of its own. The
 * caller got a 500 naming `errorResponse(): Argument #2 ($status) must be of type int, string given` instead of the
 * refusal.
 *
 * Measured live on 2026-12-18 at what are now lines 74 and 157 of this controller, while the test beside this one was
 * being written. `setupAutoFill` builds `AuctionInfoTemplate`, which asks `AuctionResourceService::taxOptions()` for
 * the tax setups, and the world a seller API test builds has no `categories` table, so the read fails exactly as it
 * would on an installation whose tax tables have not been installed. The prompt is built before any provider call
 * (`AIContentGeneratorService.php:92` precedes the generate on the line after it), so nothing reaches a network here.
 *
 * The one reader is `Modules\AI\app\Traits\AnswersACaughtException`, whose own behaviour is pinned in
 * `tests/Unit/Http/TheStatusACaughtExceptionMeansTest.php`. This test drives the live seller route through it.
 */
class ADatabaseErrorInsideAnAiHelperIsAJsonRefusalTest extends TestCase
{
    use BuildsSellerApiWorld, BuildsSellerApiStaff;

    private const SETUP_AUTO_FILL = 'auction/product/setup-auto-fill';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();
        $this->createSellerApiStaffTables();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    public function test_the_tables_the_helper_reads_are_not_installed_in_this_world(): void
    {
        $this->assertFalse(Schema::hasTable('categories'), 'the read this test provokes has to be a real one');
        $this->assertFalse(Schema::hasTable('system_tax_setups'));
    }

    public function test_the_route_answers_a_json_refusal_rather_than_a_type_error(): void
    {
        $response = $this->sellerApi(
            method: 'POST',
            uri: self::SETUP_AUTO_FILL,
            data: ['name' => 'A sealed first edition', 'description' => 'Signed by the author'],
        );

        $response->assertStatus(500);
        $response->assertJsonPath('success', false);

        $this->assertStringNotContainsStringIgnoringCase(
            'must be of type int',
            (string) $response->json('message'),
            'the catch block must not be the thing that fails',
        );
    }

    /** It passed the statement on to the seller. Whoever asked is told that something went wrong, and the statement is kept where the shop reads it. */
    public function test_the_read_that_failed_is_reported_and_not_told(): void
    {
        Exceptions::fake();

        $message = (string) $this->sellerApi(
            method: 'POST',
            uri: self::SETUP_AUTO_FILL,
            data: ['name' => 'A sealed first edition'],
        )->json('message');

        $this->assertSame(translate('something_went_wrong'), $message);
        Exceptions::assertReported(static fn (QueryException $failure): bool => str_contains($failure->getSql(), 'select'));
    }
}
