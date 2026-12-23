<?php

namespace Tests\Feature\Concurrency;

use App\Services\Identity\CustomerIdentityClaims;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/**
 * Several connections open an account for one e-mail address, or for one phone number in several spellings, at one moment: one account is
 * stored and the others are refused (A2-01, a:466).
 *
 * Every form reads "nobody holds it" here, because nobody has committed yet; what refuses the second is the unique key of the register
 * ({@see CustomerIdentityClaims}). Needs a real MySQL or MariaDB: SQLite in memory is private to one process.
 */
class TwoAccountsForOneIdentityAtOnceTest extends TestCase
{
    private const HOLD_MICROSECONDS = 300000;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->dropTheWorld();
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('canonical_phone', 20)->nullable()->index();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_28_100200_create_customer_registration_claims_table.php'))->up();
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            $this->dropTheWorld();
        }

        parent::tearDown();
    }

    private function dropTheWorld(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists(CustomerIdentityClaims::TABLE);
    }

    /**
     * @param list<array<string, mixed>> $arguments
     * @return list<array{id: ?int, refused: ?string}>
     */
    private function atOnce(string $operation, array $arguments): array
    {
        $reports = ConcurrentRunner::run($operation, $arguments);

        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "worker {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');

        return array_column($reports, 'result');
    }

    /** @param list<array{id: ?int, refused: ?string}> $answers */
    private function assertOneOf(array $answers, string $refusedForIts): void
    {
        $this->assertCount(1, array_filter(array_column($answers, 'id')), 'one of them has it');
        $this->assertSame([$refusedForIts], array_values(array_unique(array_filter(array_column($answers, 'refused')))), 'and the others are refused');
    }

    public function test_one_address_at_one_moment_is_one_account(): void
    {
        $answers = $this->atOnce('registration.open_an_account', array_map(static fn (string $email, int $index): array => [
            'email' => $email, 'phone' => '055000001' . $index, 'hold_microseconds' => self::HOLD_MICROSECONDS,
        ], ['layla@example.test', 'Layla@example.test', 'layla@example.test.', 'LAYLA@EXAMPLE.TEST'], [0, 1, 2, 3]));

        $this->assertOneOf($answers, refusedForIts: 'email');
        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame(2, DB::table(CustomerIdentityClaims::TABLE)->count(), 'and the refused ones left no number behind');
    }

    public function test_one_number_in_four_spellings_at_one_moment_is_one_account(): void
    {
        $answers = $this->atOnce('registration.open_an_account', array_map(static fn (string $phone, int $index): array => [
            'email' => "customer{$index}@example.test", 'phone' => $phone, 'hold_microseconds' => self::HOLD_MICROSECONDS,
        ], ['0501234567', '+966501234567', '00966 50 123 4567', '٠٥٠١٢٣٤٥٦٧'], [0, 1, 2, 3]));

        $this->assertOneOf($answers, refusedForIts: 'phone');
        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame(2, DB::table(CustomerIdentityClaims::TABLE)->count(), 'and the refused ones left no address behind');
    }

    public function test_two_customers_who_change_to_one_number_at_one_moment_do_not_both_get_it(): void
    {
        $accounts = array_map(static fn (int $index): int => (int) DB::table('users')->insertGetId(['f_name' => 'Layla', 'phone' => "050000000{$index}"]), [1, 2, 3]);

        $answers = $this->atOnce('registration.take_a_number', array_map(static fn (int $id): array => ['id' => $id, 'phone' => '0501234567'], $accounts));

        $this->assertOneOf($answers, refusedForIts: 'phone');
        $this->assertSame(1, DB::table('users')->where('canonical_phone', '+966501234567')->count());
    }

    /** Neighbours in the index, opened at once, are not each other's victims. */
    public function test_four_different_customers_at_one_moment_are_four_accounts(): void
    {
        $answers = $this->atOnce('registration.open_an_account', array_map(static fn (int $index): array => [
            'email' => "neighbour{$index}@example.test", 'phone' => "055000001{$index}", 'hold_microseconds' => self::HOLD_MICROSECONDS,
        ], [1, 2, 3, 4]));

        $this->assertCount(4, array_filter(array_column($answers, 'id')));
        $this->assertSame(8, DB::table(CustomerIdentityClaims::TABLE)->count());
    }
}
