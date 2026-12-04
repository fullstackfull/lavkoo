<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\SaudiBackfill;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The backfill marks the historical rows with the market they were sold in -- in batches, journalled, repeatable and checkable (M3-02).
 *
 * What this pins is the behaviour that makes a data migration over the largest tables of the installation safe to start: it writes only
 * where nobody has said, it can be stopped and resumed, every batch is journalled with a fingerprint of its range, a verification
 * recomputes those fingerprints rather than believing the command, and a table or column that is absent is reported instead of created.
 */
class SaudiBackfillTest extends TestCase
{
    private const RUN = 'a-test-run';

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2027_02_07_100000_create_storefront_backfill_journal_table.php'))->up();

        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->char('storefront_country', 2)->nullable();
        });

        config(['gcc.storefronts.default_country' => 'SA']);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists(SaudiBackfill::JOURNAL);

        parent::tearDown();
    }

    private function backfill(): SaudiBackfill
    {
        return app(SaudiBackfill::class);
    }

    private function makeOrders(int $count, ?string $country = null): void
    {
        DB::table('orders')->insert(array_map(
            static fn (int $number): array => ['storefront_country' => $country],
            range(1, $count),
        ));
    }

    public function test_a_dry_run_writes_nothing_at_all(): void
    {
        $this->makeOrders(5);

        $result = $this->backfill()->fill(target: 'orders', run: self::RUN, apply: false);

        $this->assertSame(5, $this->backfill()->planFor('orders')['rows_without_a_country']);
        $this->assertSame(5, $result['written'], 'a dry run does not report what it would write');
        $this->assertSame(5, DB::table('orders')->whereNull('storefront_country')->count(), 'a dry run wrote a row');
        $this->assertSame(0, DB::table(SaudiBackfill::JOURNAL)->count(), 'a dry run wrote a journal line');
    }

    public function test_applying_writes_the_default_market_and_journals_the_batch_with_fingerprints(): void
    {
        $this->makeOrders(3);

        $result = $this->backfill()->fill(target: 'orders', run: self::RUN, apply: true, adminId: 7);

        $this->assertSame(3, $result['written']);
        $this->assertSame(['SA'], DB::table('orders')->distinct()->pluck('storefront_country')->all());

        $batch = DB::table(SaudiBackfill::JOURNAL)->first();

        $this->assertNotNull($batch, 'the batch was not journalled, so the run could not be resumed or checked');
        $this->assertSame('orders', $batch->table_name);
        $this->assertSame('SA', $batch->country);
        $this->assertSame(3, (int) $batch->rows_written);
        $this->assertSame(7, (int) $batch->applied_by, 'the journal does not say who ran it');
        $this->assertNotSame($batch->fingerprint_before, $batch->fingerprint_after, 'the fingerprint did not change although every row did');
        $this->assertSame(64, strlen($batch->fingerprint_after));
    }

    public function test_a_row_that_already_names_a_market_is_left_alone(): void
    {
        $this->makeOrders(2, 'KW');
        $this->makeOrders(2);

        $this->backfill()->fill(target: 'orders', run: self::RUN, apply: true);

        $this->assertSame(2, DB::table('orders')->where('storefront_country', 'KW')->count(), 'a market somebody else wrote was overwritten by the backfill');
        $this->assertSame(2, DB::table('orders')->where('storefront_country', 'SA')->count());
    }

    public function test_it_is_repeatable_and_a_second_run_writes_nothing(): void
    {
        $this->makeOrders(4);

        $this->backfill()->fill(target: 'orders', run: self::RUN, apply: true);
        $again = $this->backfill()->fill(target: 'orders', run: self::RUN, apply: true);

        $this->assertSame(0, $again['written'], 'a second run wrote rows again');
        $this->assertSame(1, DB::table(SaudiBackfill::JOURNAL)->count(), 'a second run journalled the same batch twice');
    }

    public function test_a_run_can_be_stopped_after_a_number_of_batches_and_resumed(): void
    {
        $this->makeOrders(10);

        $first = $this->backfill()->fill(target: 'orders', run: self::RUN, apply: true, batches: 1);

        $this->assertSame(1, $first['batches']);

        // The batch size is larger than this table, so one batch finishes it; what the stop proves is that the count is honoured and that
        // a resumed run finds nothing left rather than writing again.
        $resumed = $this->backfill()->fill(target: 'orders', run: self::RUN, apply: true);

        $this->assertSame(0, $resumed['written']);
        $this->assertSame(0, DB::table('orders')->whereNull('storefront_country')->count());
    }

    public function test_verification_recomputes_the_fingerprints_and_notices_a_row_that_changed_after(): void
    {
        $this->makeOrders(3);
        $this->backfill()->fill(target: 'orders', run: self::RUN, apply: true);

        $report = $this->backfill()->verify(run: self::RUN);

        $this->assertSame(1, $report['batches']);
        $this->assertSame(1, $report['agreed'], 'the fingerprint of a range nobody touched did not agree with itself');
        $this->assertSame([], $report['disagreed']);
        $this->assertSame(
            1,
            (int) DB::table(SaudiBackfill::JOURNAL)->orderBy('id')->value('verified'),
            'a batch that agreed was not marked verified: ' . json_encode(DB::table(SaudiBackfill::JOURNAL)->get()->toArray()),
        );

        DB::table('orders')->where('id', 1)->update(['storefront_country' => 'QA']);

        $after = $this->backfill()->verify(run: self::RUN);

        $this->assertCount(1, $after['disagreed'], 'a row changed after the backfill and the verification did not notice');
        $this->assertStringContainsString('orders.storefront_country', $after['disagreed'][0]);
    }

    public function test_a_target_whose_column_does_not_exist_is_reported_and_never_created(): void
    {
        $plan = $this->backfill()->planFor('payments');

        $this->assertFalse($plan['usable']);
        $this->assertNotNull($plan['reason'], 'a target that cannot be filled gives no reason');
        $this->assertSame(0, $this->backfill()->fill(target: 'payments', run: self::RUN, apply: true)['written']);
        $this->assertFalse(Schema::hasTable('payment_requests') && Schema::hasColumn('payment_requests', 'storefront_country'), 'the backfill created a column');
    }

    public function test_the_market_written_is_the_default_storefront_and_never_a_guess(): void
    {
        config(['gcc.storefronts.default_country' => 'ae']);
        $this->makeOrders(1);

        $this->backfill()->fill(target: 'orders', run: self::RUN, apply: true);

        $this->assertSame('AE', DB::table('orders')->value('storefront_country'), 'the backfill wrote a market other than the configured default storefront');
    }

    public function test_on_a_ledger_it_writes_the_market_and_leaves_every_money_column_as_it_found_it(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_id');
            $table->unsignedBigInteger('user_id');
            $table->decimal('credit', 24, 3)->default(0);
            $table->decimal('debit', 24, 3)->default(0);
            $table->decimal('balance', 24, 3)->default(0);
            $table->string('transaction_type');
            $table->char('storefront_country', 2)->nullable();
        });

        $movement = [
            'transaction_id' => 'wt-1',
            'user_id' => 4,
            'credit' => '125.500',
            'debit' => '0.000',
            'balance' => '125.500',
            'transaction_type' => 'add_fund',
        ];
        DB::table('wallet_transactions')->insert($movement + ['storefront_country' => null]);

        $this->backfill()->fill(target: 'wallet', run: self::RUN, apply: true);

        $row = (array) DB::table('wallet_transactions')->first();

        $this->assertSame('SA', $row['storefront_country'], 'the market was not stamped on the historical movement');
        foreach ($movement as $column => $value) {
            $this->assertEquals($value, $row[$column], "the backfill changed {$column} on a money movement");
        }

        Schema::dropIfExists('wallet_transactions');
    }
}
