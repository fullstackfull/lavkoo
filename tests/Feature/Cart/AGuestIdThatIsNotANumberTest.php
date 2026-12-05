<?php

namespace Tests\Feature\Cart;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * A REPRODUCER, not a repair: the mobile API accepts any `guest_id` a caller names, and `carts.customer_id` is an integer column.
 *
 * `APIGuestMiddleware::handle()` lets a request through on nothing but the presence of `guest_id` -- its own docblock says so, "the mobile
 * API accepts any guest id a caller names" -- and `CartManager` takes that value as the owner of the row it writes
 * (`$guestId = session('guest_id') ?? ($request->guest_id ?? 0)`, written as `customer_id`).
 * `database/migrations/2021_10_02_185124_create_carts_table.php` declares that column `bigInteger('customer_id')->nullable()`.
 *
 * So a non-numeric guest id is **coerced by the engine**, and two things follow:
 *
 *  1. `guest-1` and `guest-2` are both stored as owner **0**, so two callers with different guest ids hold each other's cart rows. Guest
 *     ids issued by the WEBSITE are row ids of `guest_users` and are never zero, so this is reachable from the API and not the browser.
 *  2. `7-whatever` is stored as whatever the engine makes of it, which is a number the website does issue to a real guest.
 *
 * **How it was found, and the end-to-end evidence this file does not repeat.** `tests/Feature/Security` under `DB_STRICT_TESTS=1` on
 * MariaDB 10.11.14: 49 of its 4,480 tests fail, and 12 of them are the engine refusing exactly this write through the real route --
 * `1366 Incorrect integer value: 'guest-1' for column pharmacy_testing_m.carts.customer_id`, from `POST /api/v1/cart/add` in
 * `HiddenProductExposureTest` and `SellerApiSearchScopeTest`. That is the proof that the application reaches this insert with a
 * non-numeric id. What this file adds is the measurement of what the COLUMN does with it, which a lenient server does silently.
 *
 * **What it does NOT do is change any of it.** Refusing a non-numeric `guest_id`, or widening the column, changes which requests are
 * accepted and which cart a caller reaches. `tests/Feature/Cart/CartRowOwnershipTest` -- the file that settled who may change a cart row --
 * pins the NUMERIC cases only (a guest id that is a customer's id, and a guest who shares a customer's number), so this is the case nobody
 * pinned. It is pinned here as it behaves today, written up with a recommendation in
 * docs/gcc/audits/2026-11-30-strict-sql-staff-scope/README.md, and the decision is the owner's.
 */
class AGuestIdThatIsNotANumberTest extends ApiAddressTestCase
{
    private const MIGRATION = 'database/migrations/2021_10_02_185124_create_carts_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
    }

    private function skipUnlessTheColumnCoerces(): void
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('SQLite keeps the text of an integer column, so there is no coercion here to measure');
        }

        if (getenv('DB_STRICT_TESTS') === '1') {
            $this->markTestSkipped('a strict server refuses the write (1366) rather than coercing it: that is the case below');
        }
    }

    private function aGuestCartRowOwnedBy(string $guestId): void
    {
        DB::table('carts')->insert([
            'customer_id' => $guestId,
            'is_guest' => 1,
            'cart_group_id' => 'group-' . $guestId,
            'product_id' => 1,
            'quantity' => 1,
            'price' => 100,
            'seller_id' => 1,
            'seller_is' => 'admin',
            'is_checked' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------- the source: who may name an owner, and what the column holds

    public function test_the_api_lets_a_request_through_on_a_guest_id_it_does_not_check(): void
    {
        $this->assertMatchesRegularExpression(
            '/if \(\$request->guest_id\) \{\s*return \$next\(\$request\);/',
            (string) file_get_contents(base_path('app/Http/Middleware/APIGuestMiddleware.php')),
            'the API guest middleware passes a request on the PRESENCE of guest_id; if it has started checking what it is, this file is '
            . 'stale and the defect may be closed',
        );
    }

    public function test_the_cart_takes_that_value_as_the_owner_of_the_row_and_the_column_is_an_integer(): void
    {
        $cartManager = (string) file_get_contents(base_path('app/Utils/CartManager.php'));

        $this->assertSame(
            2,
            preg_match_all("/\\\$guestId = session\\('guest_id'\\) \\?\\? \\(\\\$request->guest_id \\?\\? 0\\);/", $cartManager),
            'both cart writers take the owner of the row from the request when there is no session, which is the API path',
        );
        $this->assertStringContainsString(
            "'customer_id' => (\$user == 'offline' ? \$guestId : \$user['id'])",
            $cartManager,
            'and write it into customer_id',
        );
        $this->assertStringContainsString(
            "\$table->bigInteger('customer_id')->nullable();",
            (string) file_get_contents(base_path(self::MIGRATION)),
            'the column a caller-named guest id is written into is an integer, which is the whole of this defect',
        );
    }

    // ---------------------------------------------------------------- what the engine then stores

    public function test_two_guests_with_different_ids_that_are_not_numbers_are_stored_as_one_owner(): void
    {
        $this->skipUnlessTheColumnCoerces();

        $this->aGuestCartRowOwnedBy('guest-1');
        $this->aGuestCartRowOwnedBy('guest-2');

        $owners = DB::table('carts')->where('is_guest', 1)->pluck('customer_id')->map(static fn ($id): int => (int) $id)->all();

        $this->assertSame(
            [0, 0],
            $owners,
            'THE DEFECT: two different guest ids are stored as the same owner, so each of those callers holds the other\'s cart rows',
        );
    }

    /** The same coercion read the other way: what a guest id beginning with digits becomes is the engine's answer, and it is recorded. */
    public function test_what_a_guest_id_beginning_with_digits_becomes_is_recorded_rather_than_assumed(): void
    {
        $this->skipUnlessTheColumnCoerces();

        $this->aGuestCartRowOwnedBy('7-whatever');

        $this->assertContains(
            (int) DB::table('carts')->where('is_guest', 1)->value('customer_id'),
            [0, 7],
            'whichever of the two the engine chooses, the caller does not own what they asked for: 7 is a real website guest\'s number and '
            . '0 is the shared owner of every other non-numeric id. Measured on MariaDB 10.11.14: 0',
        );
    }

    /** And what a strict server does instead, which is the reading that found this: the write is refused and no row exists to share. */
    public function test_a_strict_server_refuses_the_write_rather_than_coercing_it(): void
    {
        if (getenv('DB_STRICT_TESTS') !== '1' || !in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('only the strict-mode run of a real engine can show the refusal');
        }

        $this->expectException(QueryException::class);
        $this->aGuestCartRowOwnedBy('guest-1');
    }
}
