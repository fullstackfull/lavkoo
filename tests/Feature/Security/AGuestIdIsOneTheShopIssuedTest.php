<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\APIGuestMiddleware;
use App\Models\GuestUser;
use App\Services\Identity\GuestIdentifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsGuestUsersTable;
use Tests\TestCase;

/**
 * What the mobile API accepts as a guest identity (A2-07, the half the minting change could not close).
 *
 * `App\Services\Identity\GuestIdentifier` made the id a guest is ISSUED unguessable. This is the other end: what the gate in front of
 * every guest route accepts as one. `App\Http\Middleware\APIGuestMiddleware` asked `if ($request->guest_id)`, which is true of any
 * non-empty string a caller cares to send, and the value then goes straight into `carts.customer_id`, `orders.customer_id` and
 * `shipping_addresses.customer_id` -- columns `2021_10_02_185124_create_carts_table` and its fellows declare `bigInteger`. So:
 *
 *  - a guest id of `guest-1` is refused by a server in strict mode (MySQL 1366, an HTTP 500 to the caller) and SILENTLY COERCED TO 0 by a
 *    lenient one, which gives every caller who sends a non-numeric id the SAME cart -- one shopper's basket shown to another;
 *  - a guest id of a number the shop never issued is a guest with no history, which is harmless in itself, and is also exactly the probe
 *    an id-guessing attempt is made of. Refusing it is what makes the unguessable id worth having: a wrong guess is now an answer of
 *    `Unauthorized` and not an empty cart to keep guessing from.
 *
 * The gate now asks `GuestIdentifier` -- the one place that decides what an identifier is -- rather than asking whether a string is
 * non-empty.
 */
class AGuestIdIsOneTheShopIssuedTest extends TestCase
{
    use BuildsGuestUsersTable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createGuestUsersTable();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('guest_users');

        parent::tearDown();
    }

    // ---- the id the shop issued is accepted, however it was minted -------------------------------------------------------------

    public function test_the_id_the_shop_issued_is_accepted(): void
    {
        $guest = app(GuestIdentifier::class)->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame('passed', $this->gate(['guest_id' => $guest->id]));
    }

    public function test_an_unguessable_id_the_shop_issued_is_accepted_too(): void
    {
        config(['gcc.identity.guest_id.unguessable' => true]);
        $guest = app(GuestIdentifier::class)->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertGreaterThan(1000, $guest->id, 'an unguessable id is not the counter it would otherwise be');
        $this->assertSame('passed', $this->gate(['guest_id' => $guest->id]));
    }

    /** The app sends the number back as JSON, and a JSON number read out of a query string is a string. */
    public function test_the_id_is_accepted_as_the_string_a_query_carries(): void
    {
        $guest = app(GuestIdentifier::class)->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame('passed', $this->gate(['guest_id' => (string) $guest->id]));
    }

    // ---- what is not a guest id the shop issued --------------------------------------------------------------------------------

    /**
     * The one that is a defect in itself, not only a probe: `carts.customer_id` is a `bigInteger`, so this value is refused by a strict
     * server and turned into 0 by a lenient one -- and every caller sending a non-numeric id then shares the cart of customer 0.
     */
    public function test_a_guest_id_that_is_not_a_number_is_refused(): void
    {
        $this->assertSame(401, $this->gate(['guest_id' => 'guest-1']));
    }

    /** Off as it ships: a number no guest holds is accepted, which is what the platform does today. */
    public function test_a_guest_id_the_shop_never_issued_is_accepted_while_the_requirement_is_off(): void
    {
        $issued = app(GuestIdentifier::class)->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame('passed', $this->gate(['guest_id' => $issued->id + 1]));
    }

    /** @return array<string, array{0: mixed}> */
    public static function shapesNoColumnHolds(): array
    {
        return [
            'nothing at all' => [null],
            'an empty string' => [''],
            'a number with a fraction' => ['1.5'],
            'a negative number' => ['-1'],
            'zero, which is what a lenient server makes of a word' => ['0'],
            'a number dressed as one' => [' 1 '],
            'hexadecimal' => ['0x1'],
            'scientific notation' => ['1e3'],
            'past the ceiling a JavaScript client can read back' => [(string) (GuestIdentifier::CEILING + 1)],
            'an array' => [['1']],
        ];
    }

    /** Refused whichever way `must_be_issued` is set: a shape no `customer_id` column holds is a defect and not a policy. */
    #[\PHPUnit\Framework\Attributes\DataProvider('shapesNoColumnHolds')]
    public function test_a_guest_id_of_a_shape_no_customer_id_column_holds_is_refused(mixed $guestId): void
    {
        app(GuestIdentifier::class)->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame(401, $this->gate(['guest_id' => $guestId]));

        config(['gcc.identity.guest_id.must_be_issued' => true]);

        $this->assertSame(401, $this->gate(['guest_id' => $guestId]));
    }

    // ---- a signed-in caller is unchanged ---------------------------------------------------------------------------------------

    public function test_a_request_with_no_guest_id_and_no_token_is_refused_as_it_always_was(): void
    {
        $this->assertSame(401, $this->gate([]));
    }

    // ---- the escape hatch ------------------------------------------------------------------------------------------------------

    /**
     * With the requirement on -- which is how it is turned on, together with the unguessable minting it goes with -- the number after a
     * real id is answered `Unauthorized`, and that is the whole of a guessing attempt.
     */
    public function test_with_the_requirement_on_a_guest_id_the_shop_never_issued_is_refused(): void
    {
        config(['gcc.identity.guest_id.must_be_issued' => true]);
        $issued = app(GuestIdentifier::class)->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame(401, $this->gate(['guest_id' => $issued->id + 1]));
        $this->assertSame(0, GuestUser::query()->where('id', $issued->id + 1)->count(), 'and the gate does not create the guest it was asked about');
        $this->assertSame('passed', $this->gate(['guest_id' => $issued->id]), 'the one the shop did issue still passes');
    }

    public function test_with_the_requirement_on_an_unguessable_id_is_still_read_as_the_identity_it_is(): void
    {
        config(['gcc.identity.guest_id.must_be_issued' => true, 'gcc.identity.guest_id.unguessable' => true]);
        DB::table('guest_users')->insert(['id' => 1]);
        $guest = app(GuestIdentifier::class)->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame('passed', $this->gate(['guest_id' => (string) $guest->id]));
        $this->assertSame(401, $this->gate(['guest_id' => (string) ($guest->id - 1)]));
    }

    /** Older builds name guest 1 with their calls for the catalogue. A shop that gave out random ids from its first day has no such guest, and is closed to neither. */
    public function test_the_guest_older_builds_name_passes_whether_or_not_there_is_one_and_no_other_does(): void
    {
        config(['gcc.identity.guest_id.must_be_issued' => true, 'gcc.identity.guest_id.unguessable' => true]);
        $guest = app(GuestIdentifier::class)->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame('passed', $this->gate(['guest_id' => '1']));
        $this->assertSame(401, $this->gate(['guest_id' => (string) ($guest->id - 1)]));

        DB::table('guest_users')->insert(['id' => 1]);
        $this->app->instance('request', Request::create('/'));

        $this->assertSame('passed', $this->gate(['guest_id' => '1']));
        $this->assertSame(401, $this->gate(['guest_id' => (string) ($guest->id - 1)]));
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------------------

    /** Runs the real gate over a request carrying this input, and answers 'passed' or the status it refused with. */
    // ---- and the id a website read may act as, where the caller names one -------------------------------------------------------

    /**
     * The website's reads fall back to `guest_id` in the request when the session holds none, and that fallback is a caller naming a
     * shopper: `idNamedByTheCaller()` is where those reads ask instead of taking the value. 0 is nobody -- the floor is 1.
     */
    public function test_the_id_a_caller_names_is_theirs_only_when_the_shop_issued_it(): void
    {
        $identifiers = app(GuestIdentifier::class);
        $guest = $identifiers->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame((int) $guest->id, $identifiers->idNamedByTheCaller($guest->id));
        $this->assertSame((int) $guest->id, $identifiers->idNamedByTheCaller((string) $guest->id), 'a query string carries it as a string');

        foreach (['guest-1', '', '0', '-1', '1e3', ' 1 ', null, GuestIdentifier::CEILING + 1] as $notAnIdentifier) {
            $this->assertSame(0, $identifiers->idNamedByTheCaller($notAnIdentifier), 'read as nobody: ' . var_export($notAnIdentifier, true));
        }
    }

    public function test_with_the_requirement_on_a_number_the_shop_never_issued_is_nobody(): void
    {
        config(['gcc.identity.guest_id.must_be_issued' => true]);
        $identifiers = app(GuestIdentifier::class);
        $guest = $identifiers->create(['ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->assertSame((int) $guest->id, $identifiers->idNamedByTheCaller($guest->id));
        $this->assertSame(0, $identifiers->idNamedByTheCaller((int) $guest->id + 1));
    }

    private function gate(array $input): string|int
    {
        $request = Request::create('/api/v1/cart', 'GET', $input);

        $answer = app(APIGuestMiddleware::class)->handle($request, static fn (): string => 'passed');

        return is_string($answer) ? $answer : $answer->getStatusCode();
    }
}
