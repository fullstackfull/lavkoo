<?php

namespace Tests\Unit\Architecture;

use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Throwable;

/**
 * The PREPARED widening of `vendor_ledger_entries.reference_id`, driven against the shape the owner's question is about.
 *
 * The owner authorised one read-only `SHOW COLUMNS` to settle whether production declares that column an integer or a varchar, and
 * approved — conditionally, on a development branch only — an expand-only widening to `VARCHAR(100)` **if** it is an integer
 * (`docs/gcc/tracker/owner-decisions.md`, 2026-12-01). The read has not been made: this session has no production access, and condition 6
 * says the type is not to be assumed. So the migration is **prepared and not active**, kept at
 * `docs/gcc/prepared/widen_vendor_ledger_reference_id.php.prepared` rather than under `database/migrations`, because CI applies every
 * migration it finds and applying a schema change to a column of unknown type is the thing condition 6 forbids.
 *
 * This test drives that prepared file on a table it builds and drops itself, declaring the column the way the hypothesis says production
 * might: an **integer**. It proves the four things the owner's condition 4 asks for that can be proven without touching production.
 *
 *  1. Every old numeric reference reads back byte for byte after the widening.
 *  2. A reference that is not a number — which is what `PayoutService` writes — is refused before and accepted after.
 *  3. Idempotency survives: `VendorLedger::record()` asked twice for the same event returns the one entry and writes one row. On the
 *     integer column this is where the real damage is, and it is measured rather than argued: two DIFFERENT reserves both store `0`, so
 *     the ledger answers the first one for the second seller event.
 *  4. The debit is taken once: a repeated reserve of the same event does not move the balance a second time.
 *
 * What it deliberately does NOT claim: that production holds an integer (unknown), that anything may be applied to production (it may
 * not), or that the concurrent case is covered — two simultaneous reserves need the repository's own concurrent runner and belong in
 * `tests/Feature/Concurrency` beside the other wallet races, which is named in the owner's conditions and is NOT done here.
 */
class PreparedVendorLedgerReferenceWideningTest extends TestCase
{
    private const PREPARED = 'docs/gcc/prepared/widen_vendor_ledger_reference_id.php.prepared';

    /** What `PayoutService::requestPayout()` reserves against, in the shape it builds it. */
    private const A_PAYOUT_RESERVE_REFERENCE = 'pending-6930f1c2a4b8e';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite stores text in an integer column without complaint, so the before half of this measurement cannot exist there: the real engines carry it.');
        }

        $this->buildTheLedgerWithAnIntegerReference();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vendor_ledger_entries');

        parent::tearDown();
    }

    /**
     * Both halves of the damage, on the same column, decided by the server's strictness — which is why the question is not cosmetic.
     *
     * Measured here rather than described: a **strict** server refuses the insert with error 1366 and the payout request answers 500; a
     * **lenient** one accepts it and stores **0**, so the reference of the reserve is gone and the idempotency check below reads every
     * reserve as the same event. Production's strictness is not this test's to assume either, so it asserts whichever of the two the
     * connection it is given does, and names the other.
     */
    public function test_an_integer_column_either_refuses_the_payout_reserve_or_loses_its_reference(): void
    {
        $refusal = $this->insertReference(self::A_PAYOUT_RESERVE_REFERENCE);

        if ($refusal !== null) {
            $this->assertStringContainsString('1366', $refusal, 'it was refused for some other reason than being the wrong type: ' . $refusal);
            $this->assertSame(0, DB::table('vendor_ledger_entries')->where('id', 99)->count(), 'the row was refused and written all the same');

            return;
        }

        $this->assertSame(
            '0',
            (string) DB::table('vendor_ledger_entries')->where('id', 99)->value('reference_id'),
            'a lenient server accepted the reserve and stored something other than 0 for its reference, so neither half of the measured '
            . 'damage holds on this connection and the harness is not the shape the question is about',
        );
    }

    public function test_the_widening_keeps_every_old_reference_byte_for_byte_and_accepts_the_new_one(): void
    {
        $before = $this->referencesAsTheDatabaseHoldsThem();
        $this->assertSame(['1', '987654321', null], $before, 'the old rows are not what this test wrote, so what follows would measure nothing');

        $this->applyThePreparedWidening();

        $this->assertSame($before, $this->referencesAsTheDatabaseHoldsThem(), 'the widening changed a reference that was already stored');
        $this->assertSame('varchar', $this->typeOfTheReferenceColumn(), 'the column is not text after the widening');
        $this->assertNull(
            $this->insertReference(self::A_PAYOUT_RESERVE_REFERENCE),
            'a payout reserve still cannot be written after the widening, which is the whole point of it',
        );
        $this->assertSame(
            self::A_PAYOUT_RESERVE_REFERENCE,
            DB::table('vendor_ledger_entries')->where('id', 99)->value('reference_id'),
            'the reference was stored as something other than what was written',
        );
    }

    /**
     * What an integer column does to TWO payout reserves, again in both strictnesses, because this is the damage that is not obvious.
     *
     * Lenient: both references are stored as `0`, so `VendorLedger::eventAlreadyRecorded()` -- which asks for the reference of the event --
     * reads the second reserve as the first and returns it. One entry for two events: the second payout of a seller's life reserves
     * nothing, and the request is answered with the first reserve's row.
     * Strict: neither reserve is written at all, and the seller's request answers 500.
     * Both are measured; neither is assumed.
     */
    public function test_on_the_integer_column_two_different_reserves_are_one_event_or_no_event(): void
    {
        $first = $this->aReserveOf(reference: 'pending-aaaaaaaaaaaaa', debit: 40.0);
        $second = $this->aReserveOf(reference: 'pending-bbbbbbbbbbbbb', debit: 25.0);
        $written = DB::table('vendor_ledger_entries')->where('entry_type', VendorLedgerEntry::TYPE_PAYOUT)->count();

        if ($first === null) {
            $this->assertNull($second, 'one reserve was refused and the other accepted on the same column, which neither strictness explains');
            $this->assertSame(0, $written, 'the reserves were refused and something was written anyway');

            return;
        }

        $this->assertSame(
            $first->id,
            $second?->id,
            'TWO DIFFERENT EVENTS, ONE ENTRY: both references were stored as 0 on the integer column, so the idempotency check read the '
            . 'second reserve as the first. This is the damage the widening prevents, and it is why the question is not cosmetic.',
        );
        $this->assertSame(1, $written, 'the ledger holds more than the one entry the collapsed idempotency check left');
    }

    public function test_after_the_widening_two_reserves_are_two_events_and_the_same_event_stays_one(): void
    {
        $this->applyThePreparedWidening();

        $first = $this->aReserveOf(reference: 'pending-aaaaaaaaaaaaa', debit: 40.0);
        $second = $this->aReserveOf(reference: 'pending-bbbbbbbbbbbbb', debit: 25.0);
        $again = $this->aReserveOf(reference: 'pending-aaaaaaaaaaaaa', debit: 40.0);

        $this->assertNotNull($first);
        $this->assertNotSame($first->id, $second?->id, 'two different payout reserves are still read as one event after the widening');
        $this->assertSame($first->id, $again?->id, 'the SAME event was written twice, so a repeated request would reserve the money twice');
        $this->assertSame(
            2,
            DB::table('vendor_ledger_entries')->where('entry_type', VendorLedgerEntry::TYPE_PAYOUT)->count(),
            'the ledger holds a number of payout rows that is neither one per event nor idempotent',
        );
        $this->assertSame(
            ['pending-aaaaaaaaaaaaa', 'pending-bbbbbbbbbbbbb'],
            DB::table('vendor_ledger_entries')
                ->where('entry_type', VendorLedgerEntry::TYPE_PAYOUT)
                ->orderBy('id')
                ->pluck('reference_id')
                ->all(),
            'the references the two reserves carry are not the ones they were made with',
        );
    }

    public function test_the_repeated_reserve_does_not_debit_the_balance_twice(): void
    {
        $this->applyThePreparedWidening();

        $first = $this->aReserveOf(reference: self::A_PAYOUT_RESERVE_REFERENCE, debit: 40.0);
        $again = $this->aReserveOf(reference: self::A_PAYOUT_RESERVE_REFERENCE, debit: 40.0);

        $this->assertSame($first?->id, $again?->id);
        // The three rows the harness starts with credit 100 and leave the running balance at 100, so one 40 debit leaves 60. A second one
        // would leave 20, which is what this reads for.
        $this->assertSame(
            '60.0000',
            (string) DB::table('vendor_ledger_entries')->where('id', $first?->id)->value('balance_after'),
            'the balance after the reserve is not the one debit it should be: 100 earned, 40 reserved',
        );
        $this->assertSame(
            1,
            DB::table('vendor_ledger_entries')->where('reference_id', self::A_PAYOUT_RESERVE_REFERENCE)->count(),
            'the same reserve was written twice, so the money was taken out of available twice',
        );
    }

    public function test_the_prepared_file_is_out_of_the_migration_chain_and_says_why(): void
    {
        $this->assertFileExists(base_path(self::PREPARED));
        $this->assertSame(
            [],
            glob(database_path('migrations/*widen_vendor_ledger_reference*')) ?: [],
            'the prepared widening has been moved into the migration chain. That is only allowed once the owner\'s read says the column is '
            . 'an integer -- and then it also needs an entry in GccMigrationsContractTest::NOT_EXPAND_ONLY, because a change() has to be argued.',
        );

        $text = (string) file_get_contents(base_path(self::PREPARED));
        $this->assertStringContainsString('PREPARED, NOT ACTIVE', $text);
        $this->assertStringContainsString('has not been made', $text, 'the file no longer says the production read is outstanding');
    }

    private function buildTheLedgerWithAnIntegerReference(): void
    {
        Schema::dropIfExists('vendor_ledger_entries');
        Schema::create('vendor_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('seller_is')->default('seller');
            $table->string('entry_type');
            $table->string('status');
            $table->decimal('credit', 24, 4)->default(0);
            $table->decimal('debit', 24, 4)->default(0);
            $table->decimal('balance_after', 24, 4)->default(0);
            $table->string('currency')->nullable();
            $table->string('reference_type')->nullable();
            // The shape the owner's question is about. Nothing here claims production has it.
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamps();
        });

        foreach ([['id' => 1, 'reference_id' => 1], ['id' => 2, 'reference_id' => 987654321], ['id' => 3, 'reference_id' => null]] as $row) {
            DB::table('vendor_ledger_entries')->insert($row + [
                'seller_id' => 101,
                'seller_is' => 'seller',
                'entry_type' => 'order_earning',
                'status' => 'available',
                'credit' => 100,
                'balance_after' => 100,
                'currency' => 'SAR',
                'reference_type' => 'order_detail',
                'created_at' => '2026-01-02 03:04:05',
                'updated_at' => '2026-01-02 03:04:05',
            ]);
        }
    }

    private function applyThePreparedWidening(): void
    {
        (require base_path(self::PREPARED))->up();
    }

    /** The refusal's message, or null when the insert was accepted. */
    private function insertReference(string $reference): ?string
    {
        try {
            DB::table('vendor_ledger_entries')->insert([
                'id' => 99,
                'seller_id' => 101,
                'seller_is' => 'seller',
                'entry_type' => VendorLedgerEntry::TYPE_PAYOUT,
                'status' => VendorLedgerEntry::STATUS_RESERVED,
                'debit' => 40,
                'balance_after' => 60,
                'currency' => 'SAR',
                'reference_type' => 'payout_reserve',
                'reference_id' => $reference,
                'created_at' => '2026-12-01 00:00:00',
                'updated_at' => '2026-12-01 00:00:00',
            ]);
        } catch (Throwable $refused) {
            return $refused->getMessage();
        }

        return null;
    }

    /** A reserve written the way `PayoutService` writes one, through the ledger, so the idempotency check is the real one. */
    private function aReserveOf(string $reference, float $debit): ?VendorLedgerEntry
    {
        try {
            return app(VendorLedger::class)->record(
                sellerId: 101,
                entryType: VendorLedgerEntry::TYPE_PAYOUT,
                debit: $debit,
                status: VendorLedgerEntry::STATUS_RESERVED,
                referenceType: 'payout_reserve',
                referenceId: $reference,
                description: 'Reserved for payout request',
                currency: 'SAR',
                sellerIs: 'seller',
            );
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<string|null> */
    private function referencesAsTheDatabaseHoldsThem(): array
    {
        return DB::table('vendor_ledger_entries')
            ->whereIn('id', [1, 2, 3])
            ->orderBy('id')
            ->pluck('reference_id')
            ->map(fn (mixed $value): ?string => $value === null ? null : (string) $value)
            ->all();
    }

    private function typeOfTheReferenceColumn(): string
    {
        foreach (Schema::getColumns('vendor_ledger_entries') as $column) {
            if ($column['name'] === 'reference_id') {
                return (string) $column['type_name'];
            }
        }

        return '';
    }
}
