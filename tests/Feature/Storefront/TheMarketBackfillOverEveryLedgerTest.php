<?php

namespace Tests\Feature\Storefront;

use App\Models\PaymentRequest;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Storefront\MarketOfAHistoricalRow;
use App\Services\Storefront\MarketOfAPayment;
use App\Services\Storefront\PaymentStorefront;
use App\Services\Storefront\SaudiBackfill;
use FilesystemIterator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tests\Support\BuildsTheMarketBackfillWorld;
use Tests\Support\CapturesTableState;
use Tests\TestCase;

/**
 * `gcc:storefront:backfill-saudi` over the four ledgers a sale leaves rows in: orders, payments, wallet movements and points (M3-02).
 *
 * The command itself is run, on tables the shipped migrations made, over more rows than one batch holds: it marks every row that says
 * nothing, gives a row that says something what it says, can be stopped and gone on with, is checked by recomputing its fingerprints, and is
 * taken back row by row to exactly what stood before it.
 */
class TheMarketBackfillOverEveryLedgerTest extends TestCase
{
    use BuildsTheMarketBackfillWorld;
    use CapturesTableState;

    private const LEDGERS = ['orders', 'wallet_transactions', 'loyalty_point_transactions', 'payment_requests'];

    private const A_COPY = 'the_copy';

    protected function setUp(): void
    {
        parent::setUp();

        config(['gcc.storefronts.default_country' => 'SA']);
        $this->buildTheMarketBackfillWorld();
    }

    /** @param array<string, mixed> $options */
    private function backfill(array $options = []): int
    {
        return Artisan::call('gcc:storefront:backfill-saudi', $options + ['--expect-database' => DB::connection()->getDatabaseName()]);
    }

    /** Eight orders of which the first run cannot place two, and a second batch that fills those two, inside the range of the first. */
    private function twoBatchesInOneRange(string $secondRun): void
    {
        $unknown = $this->aNoonAccountOf('eg');

        foreach (range(1, 8) as $id) {
            in_array($id, [3, 7], true) ? $this->aMarketplaceOrder($id, external: "N-{$id}", account: $unknown) : $this->anOldOrder($id);
        }

        $this->assertSame(0, $this->backfill(['--apply' => true, '--target' => ['orders']]));
        DB::table('external_order_mappings')->update(['account_id' => $this->aNoonAccountOf('kw')]);
        $this->assertSame(0, $this->backfill(['--apply' => true, '--target' => ['orders'], '--run' => $secondRun]));
        $this->assertSame(['SA', 'SA', 'KW', 'SA', 'SA', 'SA', 'KW', 'SA'], $this->marketsOfTheOrders());
    }

    /** @return list<string|null> */
    private function marketsOfTheOrders(): array
    {
        return DB::table('orders')->orderBy('id')->pluck('storefront_country')->all();
    }

    private function marketOf(string $table, int|string $id): ?string
    {
        $market = DB::table($table)->where('id', $id)->value('storefront_country');

        return $market === null ? null : (string) $market;
    }

    /** @return array<string, array<string, int>> how many rows of each ledger name each market, '' for the ones that name none */
    private function marketsOfEveryLedger(): array
    {
        $counts = [];

        foreach (self::LEDGERS as $table) {
            $rows = DB::table($table)->selectRaw("coalesce(storefront_country, '') as market, count(*) as rows_of_it")->groupBy('storefront_country')->get();
            $counts[$table] = $rows->pluck('rows_of_it', 'market')->map(static fn (mixed $count): int => (int) $count)->sortKeys()->all();
        }

        return $counts;
    }

    /** @return array<string, string> a digest of every row of every ledger, so that a row put back is a row equal to what it was */
    private function everyRow(): array
    {
        $rows = [];

        foreach (self::LEDGERS as $table) {
            $rows[$table] = hash('sha256', (string) DB::table($table)->orderBy('id')->get()->toJson());
        }

        return $rows;
    }

    /** More rows than one batch holds in three of the ledgers, and one of each kind of row that says something. @return array<string, int|string> */
    private function aHistory(): array
    {
        $this->oldOrders(SaudiBackfill::BATCH + 50);
        $this->oldMovements('wallet_transactions', SaudiBackfill::BATCH + 20);
        $this->oldMovements('loyalty_point_transactions', 5);
        $this->oldPayments(SaudiBackfill::BATCH + 30);

        return [
            'kuwaiti_order' => $this->anOldOrder(9001, ['storefront_country' => 'KW', 'transaction_ref' => 'pay-kw']),
            'kuwaiti_payment' => $this->aPaymentThatNames('KW'),
            'payment_of_the_kuwaiti_order' => $this->anOldPayment(['transaction_id' => 'pay-kw']),
        ];
    }

    public function test_the_four_ledgers_are_marked_in_batches_through_a_stop_and_a_second_run_and_the_run_agrees_with_its_fingerprints(): void
    {
        $rows = $this->aHistory();
        $batch = SaudiBackfill::BATCH;

        $this->assertSame(0, $this->backfill(['--apply' => true, '--batches' => 1, '--admin' => 7]));

        $stopped = $this->marketsOfEveryLedger();
        $this->assertSame(['' => 50, 'KW' => 1, 'SA' => $batch], $stopped['orders'], 'the first batch is the first two thousand rows and no more');
        $this->assertSame(['' => 20, 'SA' => $batch], $stopped['wallet_transactions']);
        $this->assertSame($batch, array_sum($stopped['payment_requests']) - $stopped['payment_requests']['']);

        $this->assertSame(0, $this->backfill(['--apply' => true]));

        $this->assertSame([
            'orders' => ['KW' => 1, 'SA' => $batch + 50],
            'wallet_transactions' => ['SA' => $batch + 20],
            'loyalty_point_transactions' => ['SA' => 5],
            'payment_requests' => ['KW' => 2, 'SA' => $batch + 30],
        ], $this->marketsOfEveryLedger());
        $this->assertSame('KW', $this->marketOf('payment_requests', $rows['kuwaiti_payment']), 'a payment that recorded its market was given another');
        $this->assertSame('KW', $this->marketOf('payment_requests', $rows['payment_of_the_kuwaiti_order']), 'a payment was not given the market of its order');

        $lines = DB::table(SaudiBackfill::JOURNAL)->orderBy('id')->get();
        $this->assertSame(
            ['orders' => 2, 'wallet_transactions' => 2, 'loyalty_point_transactions' => 1, 'payment_requests' => 2],
            array_count_values($lines->pluck('table_name')->sortBy(static fn (string $table): int => (int) array_search($table, self::LEDGERS, true))->all()),
            'each batch is one line, and a second run journals none of the first one\'s again',
        );
        $this->assertSame([7, null], [(int) $lines->first()->applied_by, $lines->last()->applied_by]);

        $before = $lines->toJson();
        $this->assertSame(0, $this->backfill(['--apply' => true]));
        $this->assertSame($before, DB::table(SaudiBackfill::JOURNAL)->orderBy('id')->get()->toJson(), 'a third run has nothing left to write');

        $this->assertSame(0, $this->backfill(['--verify' => true]));
        $this->assertStringContainsString('7 journalled batches of run "saudi-baseline": 7 agree', Artisan::output());
        $this->assertSame($before, DB::table(SaudiBackfill::JOURNAL)->orderBy('id')->get()->toJson(), 'a check that was not told to write marked the journal');

        $this->assertSame(0, $this->backfill(['--verify' => true, '--apply' => true]));
        $this->assertSame(7, DB::table(SaudiBackfill::JOURNAL)->where('verified', true)->count());
    }

    public function test_a_batch_of_payments_is_a_range_of_text_and_payments_made_after_it_do_not_disturb_its_fingerprint(): void
    {
        $this->oldPayments(40);
        $ids = DB::table('payment_requests')->orderBy('id')->pluck('id');

        $this->assertSame(0, $this->backfill(['--apply' => true, '--target' => ['payments']]));

        $line = DB::table(SaudiBackfill::JOURNAL)->first();
        $this->assertSame([$ids->first(), $ids->last(), null, null], [$line->from_key, $line->to_key, $line->from_id, $line->to_id]);
        $this->assertEqualsCanonicalizing($ids->all(), json_decode($line->written_rows, true)['SA']);

        $this->aPaymentThatNames('QA');
        $this->oldPayments(10);
        $this->assertSame(0, $this->backfill(['--verify' => true]), 'a payment made since is not a change of what the batch wrote');

        DB::table('payment_requests')->where('id', $ids->first())->update(['storefront_country' => 'QA']);
        $this->assertSame(1, $this->backfill(['--verify' => true]), 'a row of the batch changed and the check did not notice');
        $this->assertStringContainsString('payment_requests.storefront_country rows ' . $ids->first(), Artisan::output());
    }

    public function test_an_undo_empties_what_the_run_wrote_and_nothing_else_and_every_ledger_reads_as_it_did(): void
    {
        $this->aHistory();
        $before = $this->everyRow();
        $this->backfill(['--apply' => true]);
        $applied = $this->everyRow();

        $this->assertSame(0, $this->backfill(['--undo' => true]));
        $this->assertStringContainsString('Dry run: nothing was written. 7 batches', Artisan::output());
        $this->assertSame($applied, $this->everyRow(), 'an undo that was not told to write wrote');
        $this->assertSame(0, DB::table(SaudiBackfill::JOURNAL)->whereNotNull('undone_at')->count());

        $this->assertSame(0, $this->backfill(['--undo' => true, '--apply' => true, '--batches' => 2, '--admin' => 9]));
        $this->assertSame(2, DB::table(SaudiBackfill::JOURNAL)->whereNotNull('undone_at')->count(), 'an undo goes batch by batch and can be stopped');
        $this->assertSame(0, $this->backfill(['--verify' => true]), 'half undone, every batch still reads as its line says');

        $this->assertSame(0, $this->backfill(['--undo' => true, '--apply' => true, '--admin' => 9]));

        $this->assertSame($before, $this->everyRow(), 'the way back did not lead to where the run began');
        $this->assertSame(['' => SaudiBackfill::BATCH + 50, 'KW' => 1], $this->marketsOfEveryLedger()['orders'], 'an order that named its market lost it');
        $lines = DB::table(SaudiBackfill::JOURNAL)->get();
        $this->assertSame([9], $lines->pluck('undone_by')->map(static fn (mixed $by): int => (int) $by)->unique()->values()->all());
        $this->assertSame($lines->sum('rows_written'), $lines->sum('rows_emptied'));

        $this->assertSame(0, $this->backfill(['--verify' => true]));
        $this->assertStringContainsString('7 journalled batches of run "saudi-baseline": 7 agree', Artisan::output());
    }

    public function test_an_undo_keeps_a_row_that_was_given_another_market_since_and_a_row_the_run_never_wrote(): void
    {
        $this->oldOrders(4);
        $this->anOldOrder(5, ['storefront_country' => 'SA']);
        $this->backfill(['--apply' => true, '--target' => ['orders']]);
        DB::table('orders')->where('id', 2)->update(['storefront_country' => 'AE']);

        $this->assertSame(0, $this->backfill(['--undo' => true, '--apply' => true]));

        $this->assertStringContainsString('3 rows emptied, 1 kept', Artisan::output());
        $this->assertSame([null, 'AE', null, null, 'SA'], DB::table('orders')->orderBy('id')->pluck('storefront_country')->all());
    }

    public function test_a_row_that_a_later_run_wrote_is_that_runs_and_the_undo_of_the_earlier_one_keeps_it(): void
    {
        $this->oldOrders(3);
        $this->backfill(['--apply' => true, '--target' => ['orders']]);
        DB::table('orders')->where('id', 2)->update(['storefront_country' => null]);
        $this->backfill(['--apply' => true, '--target' => ['orders'], '--run' => 'second']);

        $this->assertSame(0, $this->backfill(['--undo' => true]));
        $this->assertStringContainsString('2 rows would be emptied, 1 kept', Artisan::output());
        $this->assertSame(0, $this->backfill(['--undo' => true, '--apply' => true]));

        $this->assertStringContainsString('2 rows emptied, 1 kept', Artisan::output());
        $this->assertSame([null, 'SA', null], $this->marketsOfTheOrders());
        $this->assertSame([0, 0], [$this->backfill(['--verify' => true]), $this->backfill(['--verify' => true, '--run' => 'second'])]);

        $this->assertSame(0, $this->backfill(['--undo' => true, '--apply' => true, '--run' => 'second']));
        $this->assertSame([null, null, null], $this->marketsOfTheOrders());
        $this->assertSame([0, 0], [$this->backfill(['--verify' => true]), $this->backfill(['--verify' => true, '--run' => 'second'])]);
    }

    /** The later run answers for the row after its own undo too: the earlier one is checkable, and its undo leaves the row as it is. */
    public function test_a_row_stays_the_later_runs_after_that_run_was_taken_back(): void
    {
        $this->oldOrders(3);
        $this->backfill(['--apply' => true, '--target' => ['orders']]);
        DB::table('orders')->where('id', 2)->update(['storefront_country' => null]);
        $this->backfill(['--apply' => true, '--target' => ['orders'], '--run' => 'second']);
        $this->backfill(['--undo' => true, '--apply' => true, '--run' => 'second']);

        $this->assertSame(['SA', null, 'SA'], $this->marketsOfTheOrders());
        $this->assertSame(0, $this->backfill(['--verify' => true]), Artisan::output());

        DB::table('orders')->where('id', 2)->update(['storefront_country' => 'SA']);
        $this->assertSame(0, $this->backfill(['--undo' => true, '--apply' => true]));
        $this->assertSame([null, 'SA', null], $this->marketsOfTheOrders());
    }

    /** What an undo kept is no longer the run's, so a person who goes on correcting it changes nothing the run has to answer for. */
    public function test_a_row_an_undo_kept_may_change_again_and_a_row_it_emptied_may_not(): void
    {
        $this->oldOrders(3);
        $this->backfill(['--apply' => true, '--target' => ['orders']]);
        DB::table('orders')->where('id', 2)->update(['storefront_country' => 'AE']);
        $this->backfill(['--undo' => true, '--apply' => true]);
        DB::table('orders')->where('id', 2)->update(['storefront_country' => 'QA']);

        $this->assertSame(0, $this->backfill(['--verify' => true]), Artisan::output());

        DB::table('orders')->where('id', 3)->update(['storefront_country' => 'QA']);
        $this->assertSame(1, $this->backfill(['--verify' => true]));
        $this->assertStringContainsString('1 of the 2 rows', Artisan::output());
    }

    public function test_two_batches_in_one_range_are_each_checked_by_their_own_rows_whichever_of_them_is_undone(): void
    {
        $this->twoBatchesInOneRange(secondRun: 'saudi-baseline');
        $this->assertSame(0, $this->backfill(['--verify' => true]));
        $this->assertSame(0, $this->backfill(['--undo' => true, '--apply' => true]));
        $this->assertSame(0, DB::table('orders')->whereNotNull('storefront_country')->count());

        $this->assertSame(0, $this->backfill(['--verify' => true]));
        $this->assertStringContainsString('2 journalled batches of run "saudi-baseline": 2 agree', Artisan::output());
    }

    public function test_the_undo_of_one_run_leaves_another_run_in_the_same_range_checkable(): void
    {
        $this->twoBatchesInOneRange(secondRun: 'second');
        $this->assertSame(0, $this->backfill(['--undo' => true, '--apply' => true]));
        $this->assertSame([null, null, 'KW', null, null, null, 'KW', null], $this->marketsOfTheOrders());

        foreach (['saudi-baseline', 'second'] as $run) {
            $this->assertSame(0, $this->backfill(['--verify' => true, '--run' => $run]));
            $this->assertStringContainsString("1 journalled batches of run \"{$run}\": 1 agree", Artisan::output());
        }
    }

    /** Both markets are still there and no row is empty, so only what each row holds shows that one of them changed hands. */
    public function test_a_row_moved_from_one_market_of_its_batch_to_the_other_is_a_difference_in_orders_and_in_payments(): void
    {
        $emirati = $this->aNoonAccountOf('ae');
        $this->anOldOrder(1);
        $this->aMarketplaceOrder(2, external: 'N-2', account: $emirati);
        $this->aMarketplaceOrder(3, external: 'N-3', account: $emirati);
        $silent = $this->anOldPayment();
        $payment = $this->aPaymentThatNames('AE');
        $this->aPaymentThatNames('AE');
        $this->assertSame(0, $this->backfill(['--apply' => true]));
        $this->assertSame(0, $this->backfill(['--verify' => true]));

        foreach (['orders' => 2, 'payment_requests' => $payment] as $table => $row) {
            DB::table($table)->where('id', $row)->update(['storefront_country' => 'SA']);

            $this->assertSame(1, $this->backfill(['--verify' => true]), $table);
            $said = Artisan::output();
            $this->assertStringContainsString("{$table}.storefront_country rows", $said);
            $this->assertStringContainsString('1 of the 3 rows', $said);
            $this->assertStringContainsString('left AE 2, SA 1; they hold AE 1, SA 2', $said);
            DB::table($table)->where('id', $row)->update(['storefront_country' => 'AE']);
        }

        // Two rows that change places leave every count as it was.
        DB::table('payment_requests')->where('id', $payment)->update(['storefront_country' => 'SA']);
        DB::table('payment_requests')->where('id', $silent)->update(['storefront_country' => 'AE']);
        $this->assertSame(1, $this->backfill(['--verify' => true]), 'two payments changed places and the check did not notice');
        $this->assertStringContainsString('2 of the 3 rows', Artisan::output());
    }

    public function test_a_run_that_was_undone_is_filled_again_only_under_another_label_and_both_can_be_checked(): void
    {
        $this->oldOrders(3);
        $this->backfill(['--apply' => true, '--target' => ['orders']]);
        $this->backfill(['--undo' => true, '--apply' => true]);

        $this->assertSame(1, $this->backfill(['--apply' => true, '--target' => ['orders']]));
        $this->assertStringContainsString("run 'saudi-baseline' has been undone here", Artisan::output());
        $this->assertSame(3, DB::table('orders')->whereNull('storefront_country')->count());

        $this->assertSame(0, $this->backfill(['--apply' => true, '--target' => ['orders'], '--run' => 'the-second']));
        $this->assertSame(0, DB::table('orders')->whereNull('storefront_country')->count());
        $this->assertSame(0, $this->backfill(['--verify' => true]), 'the rows of the undone run are the second run\'s now, which is no difference');
        $this->assertSame(0, $this->backfill(['--verify' => true, '--run' => 'the-second']));
    }

    public function test_a_batch_journalled_before_the_journal_named_its_rows_is_refused_and_its_rows_are_kept(): void
    {
        $this->oldOrders(3);
        $this->backfill(['--apply' => true, '--target' => ['orders']]);
        DB::table(SaudiBackfill::JOURNAL)->update(['written_rows' => null]);

        $this->assertSame(1, $this->backfill(['--undo' => true, '--apply' => true]));

        $this->assertStringContainsString('orders.storefront_country rows 1-3: journalled before the journal named the rows', Artisan::output());
        $this->assertSame(3, DB::table('orders')->where('storefront_country', 'SA')->count());
    }

    public function test_a_batch_and_its_line_in_the_journal_are_written_together_or_not_at_all(): void
    {
        $this->oldOrders(3);
        DB::table(SaudiBackfill::JOURNAL)->truncate();
        DB::listen(static function ($query): void {
            if (str_starts_with($query->sql, 'insert into') && str_contains($query->sql, SaudiBackfill::JOURNAL)) {
                throw new RuntimeException('the machine stopped here');
            }
        });

        try {
            app(SaudiBackfill::class)->fill(target: 'orders', run: 'stopped', apply: true);
            $this->fail('the run was meant to stop');
        } catch (RuntimeException $stopped) {
            $this->assertSame('the machine stopped here', $stopped->getMessage());
        }

        $this->assertSame(3, DB::table('orders')->whereNull('storefront_country')->count(), 'rows were filled that no line accounts for');
        $this->assertSame(0, DB::table(SaudiBackfill::JOURNAL)->count());
    }

    public function test_an_order_a_marketplace_sold_takes_the_market_of_its_account_and_is_left_alone_when_nobody_can_say_which(): void
    {
        $emirati = $this->aNoonAccountOf('ae');
        $egyptian = $this->aNoonAccountOf('eg');
        $this->anOldOrder(1);
        $this->aMarketplaceOrder(2, external: 'N-2', account: $emirati);
        $this->aMarketplaceOrder(3, external: 'N-3', account: $emirati, namesItsOrder: false);
        $this->aMarketplaceOrder(4, external: 'N-4', account: $egyptian);
        $this->aMarketplaceOrder(5, external: 'N-5', account: null);
        $this->anOldOrder(6);
        $ofTheUnknown = $this->anOldPayment(['transaction_id' => 'N-4']);

        $this->assertSame(0, $this->backfill());
        $this->assertStringContainsString('would write 4 (AE 2, SA 2)', Artisan::output(), 'the plan says what the run will do, market by market');

        $this->assertSame(0, $this->backfill(['--apply' => true]));
        $said = Artisan::output();

        $this->assertSame(['SA', 'AE', 'AE', null, null, 'SA'], DB::table('orders')->orderBy('id')->pluck('storefront_country')->all());
        $this->assertStringContainsString('orders: 2 left alone, ' . MarketOfAHistoricalRow::MARKETPLACE_OF_NO_KNOWN_MARKET, $said);
        $this->assertNull($this->marketOf('payment_requests', $ofTheUnknown));
        $this->assertStringContainsString('payments: 1 left alone, ' . MarketOfAHistoricalRow::ORDER_OF_NO_KNOWN_MARKET, $said);

        $this->assertSame(0, $this->backfill(['--apply' => true]), 'the rows left alone are not in the way of a second run');
        $this->assertSame(0, $this->backfill(['--verify' => true]));

        $this->aNoonAccountOf('kw');
        DB::table('external_order_mappings')->where('external_order_id', 'N-4')->update(['account_id' => DB::table('sales_channel_accounts')->max('id')]);
        $this->assertSame(0, $this->backfill(['--apply' => true, '--run' => 'once-the-account-was-known']));
        $this->assertSame('KW', $this->marketOf('orders', 4));
        $this->assertSame(0, $this->backfill(['--verify' => true]), 'a later batch that wrote inside the range of this one changed nothing of it');
    }

    public function test_a_payment_takes_the_market_it_recorded_then_the_one_of_its_order_and_the_default_only_when_it_says_nothing(): void
    {
        $this->anOldOrder(1, ['storefront_country' => 'KW', 'transaction_ref' => 'ref-1']);
        $this->anOldOrder(2, ['storefront_country' => 'QA']);
        $this->anOldOrder(3, ['storefront_country' => 'KW', 'transaction_ref' => 'ref-two-markets']);
        $this->anOldOrder(4, ['storefront_country' => 'AE', 'transaction_ref' => 'ref-two-markets']);
        $payments = [
            'AE' => $this->anOldPayment(['transaction_id' => 'ref-1', 'additional_data' => json_encode([PaymentStorefront::KEY => 'AE'])]),
            'BH' => $this->anOldPayment(['additional_data' => json_encode([PaymentAccountBinding::KEY => ['market' => 'BH']])]),
            'KW' => $this->anOldPayment(['transaction_id' => 'ref-1']),
            'QA' => $this->anOldPayment(['additional_data' => json_encode(['order_id' => 2])]),
            'SA' => $this->anOldPayment(['additional_data' => 'not json at all']),
        ];
        $unreadable = $this->anOldPayment(['additional_data' => json_encode([PaymentStorefront::KEY => 'somewhere'])]);
        $ofTwoMarkets = $this->anOldPayment(['transaction_id' => 'ref-two-markets']);

        $this->assertSame(0, $this->backfill(['--apply' => true, '--target' => ['payments']]));
        $said = Artisan::output();

        foreach ($payments as $market => $payment) {
            $this->assertSame($market, $this->marketOf('payment_requests', $payment));
        }
        $this->assertNull($this->marketOf('payment_requests', $unreadable), 'a payment that says something was given the default');
        $this->assertNull($this->marketOf('payment_requests', $ofTwoMarkets));
        $this->assertStringContainsString(MarketOfAHistoricalRow::UNREADABLE_MARKET, $said);
        $this->assertStringContainsString(MarketOfAHistoricalRow::ORDERS_OF_TWO_MARKETS, $said);
    }

    // ── the database it is on ─────────────────────────────────────────────────────────────────────────────────

    public function test_it_names_the_database_it_is_on_and_writes_only_to_one_the_operator_named(): void
    {
        $this->oldOrders(2);

        $this->assertSame(0, Artisan::call('gcc:storefront:backfill-saudi'));
        $this->assertStringContainsString("On the database '" . DB::connection()->getDatabaseName() . "'", Artisan::output());

        foreach ([['--apply' => true], ['--apply' => true, '--expect-database' => 'another'], ['--undo' => true, '--apply' => true]] as $options) {
            $this->assertSame(1, Artisan::call('gcc:storefront:backfill-saudi', $options));
            $this->assertStringContainsString('nothing was written', strtolower(Artisan::output()));
        }

        $this->assertSame(2, DB::table('orders')->whereNull('storefront_country')->count());
        $this->assertSame(1, Artisan::call('gcc:storefront:backfill-saudi', ['--connection' => 'no_such_connection']));
    }

    public function test_a_plan_a_check_and_an_undo_are_refused_on_another_database_than_the_one_that_was_named(): void
    {
        $this->oldOrders(2);
        $this->backfill(['--apply' => true]);
        $before = [$this->everyRow(), DB::table(SaudiBackfill::JOURNAL)->get()->toJson()];

        foreach ([[], ['--apply' => true], ['--verify' => true], ['--verify' => true, '--apply' => true], ['--undo' => true], ['--undo' => true, '--apply' => true]] as $options) {
            $this->assertSame(1, $this->backfill($options + ['--expect-database' => self::A_COPY]), (string) json_encode($options));
            $said = Artisan::output();
            $this->assertStringContainsString("is on the database '" . DB::connection()->getDatabaseName() . "' and not on '" . self::A_COPY . "'", $said);
            $this->assertStringNotContainsString('agree', $said, 'the check answered for a database nobody asked about');
            $this->assertStringNotContainsString('would', $said, 'a plan of another database was printed');
        }

        $this->assertSame($before, [$this->everyRow(), DB::table(SaudiBackfill::JOURNAL)->get()->toJson()]);
    }

    public function test_the_whole_of_a_run_is_on_the_connection_it_was_given(): void
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'market_backfill_copy_');
        config(['database.connections.' . self::A_COPY => ['driver' => 'sqlite', 'database' => $copy, 'prefix' => '']]);
        $this->oldOrders(2);
        $applications = DB::getDefaultConnection();
        DB::setDefaultConnection(self::A_COPY);

        try {
            Schema::create('orders', function (Blueprint $table): void {
                $table->id();
                $table->char('storefront_country', 2)->nullable();
            });
            $this->migrate(self::JOURNAL_MIGRATION);
            $this->migrate(self::JOURNAL_ROWS_MIGRATION);
            DB::table('orders')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
        } finally {
            DB::setDefaultConnection($applications);
        }

        $onTheCopy = ['--target' => ['orders'], '--connection' => self::A_COPY, '--expect-database' => $copy, '--apply' => true];
        $filled = Artisan::call('gcc:storefront:backfill-saudi', $onTheCopy);
        $marked = DB::connection(self::A_COPY)->table('orders')->where('storefront_country', 'SA')->count();
        $undone = Artisan::call('gcc:storefront:backfill-saudi', $onTheCopy + ['--undo' => true]);
        $left = DB::connection(self::A_COPY)->table('orders')->whereNotNull('storefront_country')->count();
        DB::purge(self::A_COPY);
        @unlink($copy);

        $this->assertSame([0, 3, 0, 0], [$filled, $marked, $undone, $left]);
        $this->assertSame(2, DB::table('orders')->whereNull('storefront_country')->count(), 'the application\'s own database was written');
        $this->assertSame(0, DB::table(SaudiBackfill::JOURNAL)->count());
    }

    public function test_production_is_refused_unless_told_twice_for_a_run_for_its_undo_and_for_the_mark_of_a_check(): void
    {
        $this->oldOrders(1);
        $this->app['env'] = 'production';

        $refused = [$this->backfill(['--apply' => true]), $this->backfill(['--undo' => true, '--apply' => true])];
        $told = $this->backfill(['--apply' => true, '--allow-production' => true]);
        $read = $this->backfill(['--verify' => true]);
        $refused[] = $this->backfill(['--verify' => true, '--apply' => true]);
        $marked = DB::table(SaudiBackfill::JOURNAL)->where('verified', true)->count();
        $this->app['env'] = 'testing';

        $this->assertSame([[1, 1, 1], 0], [$refused, $told]);
        $this->assertSame([0, 0], [$read, $marked], 'a check reads production without being told twice, and marks nothing there');
    }

    // ── a payment made from now on ────────────────────────────────────────────────────────────────────────────

    public function test_a_new_payment_names_the_market_it_recorded_and_one_made_in_no_storefront_names_none(): void
    {
        $new = static fn (array $facts): ?string => PaymentRequest::query()->create($facts + ['payment_amount' => 5])->fresh()->storefront_country;

        $this->assertSame('KW', $new(['additional_data' => json_encode([PaymentStorefront::KEY => 'KW'])]));
        $this->assertSame('OM', $new(['additional_data' => json_encode([PaymentAccountBinding::KEY => ['market' => 'OM']])]));
        $this->assertNull($new(['additional_data' => json_encode(['customer_id' => 4])]));
        $this->assertNull($new(['additional_data' => null]));
        $this->assertSame('QA', $new(['storefront_country' => 'QA', 'additional_data' => json_encode([PaymentStorefront::KEY => 'KW'])]));
    }

    public function test_a_payment_is_made_as_before_where_the_column_has_not_been_added_yet(): void
    {
        $this->createPaymentRequestsTable(fresh: true);

        $payment = PaymentRequest::query()->create(['payment_amount' => 5, 'additional_data' => json_encode([PaymentStorefront::KEY => 'KW'])]);

        $this->assertArrayNotHasKey(MarketOfAPayment::COLUMN, $payment->getAttributes());
        $this->assertSame(1, DB::table('payment_requests')->count());
    }

    public function test_every_payment_of_the_platform_is_created_through_the_model_that_names_its_market(): void
    {
        $writers = [];

        foreach (['app', 'Modules'] as $root) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $code = in_array($file->getExtension(), ['php', 'txt'], true) ? (string) file_get_contents($file->getPathname()) : '';

                if (preg_match('/table\(\s*[\'"]payment_requests[\'"]\s*\)\s*->\s*(insert|upsert|updateOrInsert)|PaymentRequest::(query\(\)->)?insert/', $code) === 1) {
                    $writers[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $writers, 'a payment inserted past the model names no market');
    }

    // ── the two migrations ────────────────────────────────────────────────────────────────────────────────────

    public function test_the_payments_migration_adds_an_empty_indexed_column_and_a_key_where_the_table_has_none(): void
    {
        $column = $this->columnsOf('payment_requests')['storefront_country'];
        $this->assertTrue($column['nullable']);
        $this->assertContains($column['default'], [null, 'NULL'], 'the column answers for a payment that names no market');
        $this->assertContains(['storefront_country'], array_column($this->indexesOf('payment_requests'), 'columns'));
        $this->assertArrayNotHasKey('payment_requests_id_index', $this->indexesOf('payment_requests'), 'a table with a key was given a second one');

        Schema::drop('payment_requests');
        Schema::create('payment_requests', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->text('additional_data')->nullable();
        });
        DB::table('payment_requests')->insert(['id' => 'one', 'additional_data' => json_encode([PaymentStorefront::KEY => 'KW'])]);
        $migration = require database_path(self::PAYMENTS_MIGRATION);
        $bare = [$this->columnsOf('payment_requests'), $this->indexesOf('payment_requests')];
        $migration->up();
        $once = [$this->columnsOf('payment_requests'), $this->indexesOf('payment_requests')];
        $migration->up();

        $this->assertSame($once, [$this->columnsOf('payment_requests'), $this->indexesOf('payment_requests')], 'a second run changed the table');
        $this->assertSame(['id'], $this->indexesOf('payment_requests')['payment_requests_id_index']['columns']);
        $this->assertNull($this->marketOf('payment_requests', 'one'), 'the migration filled a row');

        DB::table('payment_requests')->update(['storefront_country' => 'KW']);
        try {
            $migration->down();
            $this->fail('rolling back would have forgotten a market');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('Payments name the market', $refusal->getMessage());
        }

        DB::table('payment_requests')->update(['storefront_country' => null]);
        $migration->down();
        $this->assertSame($bare, [$this->columnsOf('payment_requests'), $this->indexesOf('payment_requests')]);
    }

    public function test_the_journal_migration_keeps_every_line_and_is_not_taken_back_while_one_names_its_rows(): void
    {
        $migration = require database_path(self::JOURNAL_ROWS_MIGRATION);
        $migration->down();
        $shipped = [$this->columnsOf(SaudiBackfill::JOURNAL), $this->indexesOf(SaudiBackfill::JOURNAL)];
        $this->assertFalse($shipped[0]['from_id']['nullable']);
        $this->oldOrders(2);
        app(SaudiBackfill::class)->fill(target: 'orders', run: 'before-the-migration', apply: true);
        $line = (array) DB::table(SaudiBackfill::JOURNAL)->first();
        $this->oldPayments(1);
        $this->assertSame(1, $this->backfill(['--apply' => true]), 'a run nobody could take back was started');

        $migration->up();
        $migration->up();
        $this->assertSame($line, array_intersect_key((array) DB::table(SaudiBackfill::JOURNAL)->first(), $line));
        $this->assertSame(0, $this->backfill(['--verify' => true, '--run' => 'before-the-migration']));

        $migration->down();
        $this->assertSame($shipped, [$this->columnsOf(SaudiBackfill::JOURNAL), $this->indexesOf(SaudiBackfill::JOURNAL)]);

        $migration->up();
        $this->backfill(['--apply' => true, '--target' => ['payments']]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('would leave no way to undo them');
        $migration->down();
    }
}
