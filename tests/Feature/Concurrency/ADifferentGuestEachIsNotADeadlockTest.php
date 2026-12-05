<?php

namespace Tests\Feature\Concurrency;

use App\Services\Payments\OneAccountPerRegistration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/**
 * The registration register, measured for the shape that really deadlocked `inventory_pools` in round 12.
 *
 * **What was already proved, and what it leaves out.** `OneAccountPerRegistrationTest` drives one delivery, a repeat of the same
 * callback, a guest whose phone already has an account, and a registration that throws -- all of them ONE identity, where the claim's
 * second insert is a DUPLICATE and `insertOrIgnore` is the right tool. Nobody had handed over several DIFFERENT guests at once, which is
 * not a duplicate at all: `INSERT IGNORE` of a row that is NOT there leaves the GAP of the unique key locked until the statement
 * commits, so processes inserting neighbouring keys into one gap can form a cycle and InnoDB answers the victim 1213.
 *
 * This path has every ingredient. `registerOnce()` opens a transaction, inserts a claim row PER KEY -- the e-mail and the phone, two
 * entries in the same unique index -- and then CREATES the customer inside that same transaction, so each process holds two gap locks
 * while it goes on to take a row lock. That is the arrangement the pool's fix was for, and the one the confirmed-payment settle is
 * measured under.
 *
 * **And a rollback here costs a customer their account.** `registerOnce()` reads a lost claim as "another delivery is registering this
 * guest, or has", so a deadlock victim does not retry: it looks up the account the winner was supposed to have made, and for a DIFFERENT
 * guest there is none -- the guest who has paid is left with `?? $create()`, a branch the service's own docblock says cannot be taken.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so the race cannot happen there.
 */
class ADifferentGuestEachIsNotADeadlockTest extends TestCase
{
    /** Four guests whose e-mails and phones are NEIGHBOURS in the index, which is what makes them share a gap. */
    private const GUESTS = [
        ['email' => 'guest-a1@example.test', 'phone' => '0550000011'],
        ['email' => 'guest-a2@example.test', 'phone' => '0550000012'],
        ['email' => 'guest-a3@example.test', 'phone' => '0550000013'],
        ['email' => 'guest-a4@example.test', 'phone' => '0550000014'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->buildTheRegistrationWorld();
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            Schema::dropIfExists('users');
            Schema::dropIfExists(OneAccountPerRegistration::TABLE);
        }

        parent::tearDown();
    }

    /** The `users` table the platform's own insert writes, and the register's table FROM ITS REAL MIGRATION, so the index is the one a server gets. */
    private function buildTheRegistrationWorld(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists(OneAccountPerRegistration::TABLE);

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('referral_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_28_100200_create_customer_registration_claims_table.php'))->up();
    }

    /** @param list<array{email: string, phone: string}> $guests */
    private function register(array $guests): array
    {
        return ConcurrentRunner::run('registration.register_a_guest', array_map(
            static fn (array $guest): array => $guest + ['hold_microseconds' => 300000],
            $guests,
        ));
    }

    private function assertNobodyWasRolledBack(array $reports): void
    {
        foreach ($reports as $index => $report) {
            $this->assertStringNotContainsString(
                '1213',
                (string) ($report['message'] ?? ''),
                "worker {$index} was rolled back as a deadlock victim, which costs a paying guest their account: " . ($report['message'] ?? ''),
            );
            $this->assertTrue($report['ok'], "worker {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }

        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    public function test_four_different_guests_registering_at_once_each_get_their_own_account(): void
    {
        $reports = $this->register(self::GUESTS);

        $this->assertNobodyWasRolledBack($reports);

        $this->assertSame(
            count(self::GUESTS),
            (int) DB::table('users')->count(),
            'four guests paid and four accounts exist: a victim here would leave one of them with none',
        );
        $this->assertSame(
            count(self::GUESTS) * 2,
            (int) DB::table(OneAccountPerRegistration::TABLE)->count(),
            'two claims each, the e-mail and the phone, which is what makes this two entries per process in one index',
        );
        $this->assertSame(
            count(self::GUESTS),
            (int) DB::table(OneAccountPerRegistration::TABLE)->whereNotNull('user_id')->distinct()->count('user_id'),
            'and every claim names the account its own delivery made',
        );
    }

    public function test_one_guest_handed_over_four_times_is_one_account(): void
    {
        $reports = $this->register(array_fill(0, 4, self::GUESTS[0]));

        $this->assertNobodyWasRolledBack($reports);

        $this->assertSame(1, (int) DB::table('users')->count(), 'the duplicate case, which the unique index has always answered');
        $this->assertSame(
            [true],
            array_values(array_unique(array_map(static fn (array $report): bool => ($report['result']['id'] ?? 0) > 0, $reports))),
            'every delivery is answered with an account rather than an error',
        );
        $this->assertCount(
            1,
            array_unique(array_map(static fn (array $report): int => (int) ($report['result']['id'] ?? 0), $reports)),
            'and it is the SAME account: one guest, one customer, however many deliveries arrive',
        );
    }

    public function test_the_same_four_guests_arriving_twice_over_add_no_second_account(): void
    {
        $this->assertNobodyWasRolledBack($this->register(self::GUESTS));
        $this->assertNobodyWasRolledBack($this->register(self::GUESTS));

        $this->assertSame(count(self::GUESTS), (int) DB::table('users')->count(), 'a replay of the whole batch is still one account each');
    }
}
