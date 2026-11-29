<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\GuestMiddleware;
use App\Models\GuestUser;
use App\Services\Identity\GuestIdentifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A guest's identifier is a secret, not a sequential number (A2-07).
 *
 * `guest_users.id` is an auto-increment counter, and that number is the WHOLE of a guest's identity: the mobile app sends it back, it is
 * written into `carts.customer_id`, `orders.customer_id` and `shipping_addresses.customer_id` beside `is_guest`, and every guest route is
 * scoped to it and to nothing else. So the id before it plus one lists, edits and deletes another guest's saved addresses -- the region, the
 * city, the district and the National Address among them -- and a signed-in customer who names one in a request can have an order delivered
 * to it. `docs/address/README.md` decision 9 records it as the one hole that branch could not close, and proposes a per-guest secret, which
 * would have needed a release of BOTH apps before it could be enforced.
 *
 * The identifier itself becoming the secret needs no release: it is still one integer, still the primary key, still what every `customer_id`
 * column holds. Only its value stops being predictable.
 *
 * **What is deliberately not tested, because it cannot be: the collision retry.** `GuestIdentifier` catches the unique-key violation rather
 * than checking first, and gives up after five attempts. Filling a 2^52 space to make a collision happen is not a test anybody can run, and
 * a double that returned a fixed id would be testing the double. What IS tested is the property the retry exists to keep: minting never
 * overwrites a guest that already exists, and never hands out an id twice.
 */
class GuestIdentifierIsASecretTest extends TestCase
{
    /** How many guests the distinctness and spacing cases mint. Enough that a counter is unmistakable and a run stays fast. */
    private const SAMPLE = 60;

    protected function setUp(): void
    {
        parent::setUp();
        // The REAL migration, so the primary key is exactly the column production has -- and `class_exists` first, because this one is a
        // NAMED migration class (the platform's own are, this programme's are anonymous) and PHP declares a name once per process, so a
        // bare `require` fatals the moment a second class in the run wants the same table.
        Schema::dropIfExists('guest_users');
        if (!class_exists(\CreateGuestUsersTable::class, false)) {
            require database_path('migrations/2023_08_12_215346_create_guest_users_table.php');
        }
        (new \CreateGuestUsersTable())->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('guest_users');
        parent::tearDown();
    }

    // ---- the switch off is today's platform ---------------------------------------------------------------

    public function test_with_the_switch_off_a_guest_id_is_the_counters_next_value_exactly_as_it_always_was(): void
    {
        config(['gcc.identity.guest_id.unguessable' => false]);

        $first = $this->mint();
        $second = $this->mint();

        $this->assertSame(1, $first, 'the counter starts at one');
        $this->assertSame(2, $second, 'and the next guest is the one after it -- which is the defect, pinned');
        $this->assertFalse(app(GuestIdentifier::class)->isUnguessable());
    }

    public function test_the_endpoint_answers_the_same_shape_whichever_way_the_id_is_minted(): void
    {
        foreach ([false, true] as $unguessable) {
            config(['gcc.identity.guest_id.unguessable' => $unguessable]);

            $body = $this->getJson('/api/v1/get-guest-id')->assertOk()->json();

            $this->assertSame(['guest_id'], array_keys($body), 'the response grew a key, so an app build would have to change');
            $this->assertIsInt($body['guest_id']);
            $this->assertGreaterThan(0, $body['guest_id']);
        }
    }

    // ---- the switch on -----------------------------------------------------------------------------------

    public function test_a_minted_id_is_not_the_one_before_it_plus_one(): void
    {
        config(['gcc.identity.guest_id.unguessable' => true]);

        $ids = $this->mintMany(self::SAMPLE);

        $consecutive = [];
        foreach ($ids as $position => $id) {
            if ($position > 0 && $id === $ids[$position - 1] + 1) {
                $consecutive[] = $id;
            }
        }

        $this->assertSame([], $consecutive, 'a guest id followed the one before it: ' . implode(', ', $consecutive));
        $this->assertGreaterThan(self::SAMPLE * 1000, min($ids), 'every id is far out of the counter range anybody would walk');
    }

    public function test_no_two_guests_are_given_the_same_id_and_no_guest_is_overwritten(): void
    {
        config(['gcc.identity.guest_id.unguessable' => true]);
        // A guest issued before the switch was turned on: its row must survive every mint that follows.
        GuestUser::query()->insert(['id' => 5, 'ip_address' => '203.0.113.9', 'created_at' => now(), 'updated_at' => now()]);

        $ids = $this->mintMany(self::SAMPLE);

        $this->assertCount(self::SAMPLE, array_unique($ids), 'an id was handed out twice');
        $this->assertSame(self::SAMPLE + 1, GuestUser::query()->count(), 'a mint replaced a row instead of adding one');
        $this->assertSame('203.0.113.9', (string) GuestUser::query()->whereKey(5)->value('ip_address'), 'the guest issued before the switch is untouched');
    }

    public function test_every_id_stays_in_the_range_a_javascript_client_can_read_back_exactly(): void
    {
        config(['gcc.identity.guest_id.unguessable' => true]);

        $ids = $this->mintMany(self::SAMPLE);

        $this->assertLessThanOrEqual(GuestIdentifier::CEILING, max($ids));
        // 2^53 is where a JSON number stops being exact in JavaScript, and the website's own scripts read this value: an id above it would
        // be rounded to a DIFFERENT guest's.
        $this->assertLessThan(9007199254740992, GuestIdentifier::CEILING);
        $this->assertGreaterThanOrEqual(1, min($ids));
    }

    public function test_an_id_already_issued_goes_on_working(): void
    {
        config(['gcc.identity.guest_id.unguessable' => true]);
        GuestUser::query()->insert(['id' => 3, 'ip_address' => '198.51.100.4', 'created_at' => now(), 'updated_at' => now()]);

        $this->mint();

        $this->assertSame('198.51.100.4', (string) GuestUser::query()->whereKey(3)->value('ip_address'));
    }

    // ---- both creation paths ------------------------------------------------------------------------------

    public function test_the_websites_own_guest_is_minted_the_same_way(): void
    {
        config(['gcc.identity.guest_id.unguessable' => true]);

        $minted = [];
        for ($guest = 0; $guest < 8; $guest++) {
            $request = Request::create('/');
            $request->setLaravelSession($this->app['session']->driver('array'));
            app(GuestMiddleware::class)->handle($request, static fn (): string => 'through');
            $minted[] = (int) $request->session()->get('guest_id');
            $request->session()->forget('guest_id');
        }

        $this->assertCount(8, array_unique($minted));
        $this->assertGreaterThan(1000, min($minted), "the website's path is the second creation path, and a guessable id from either one is guessable");
    }

    // ---- helpers ------------------------------------------------------------------------------------------

    private function mint(): int
    {
        return (int) $this->getJson('/api/v1/get-guest-id')->assertOk()->json('guest_id');
    }

    /** @return list<int> */
    private function mintMany(int $many): array
    {
        $ids = [];
        for ($guest = 0; $guest < $many; $guest++) {
            $ids[] = $this->mint();
        }

        return $ids;
    }
}
