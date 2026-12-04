<?php

namespace Tests\Feature\SalesChannels;

use App\Models\ChannelAttentionReview;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\MyFatoorahRefund;
use App\Services\SalesChannels\Attention\AttentionActions;
use App\Services\SalesChannels\Attention\AttentionCollector;
use App\Services\SalesChannels\Attention\AttentionRegistry;
use App\Services\SalesChannels\Attention\AttentionSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsMyFatoorahSchema;
use Tests\Support\BuildsOdooWorld;

/**
 * The payments half of the attention screen: a payment taken for the wrong amount and a refund the gateway would not
 * make are rows somebody is owed money over, and the hub has to count them.
 *
 * ## Why this file is written the way it is
 *
 * It began as a characterisation of a live defect. `AttentionRegistry` declared `payment_mismatches`
 * (`myfatoorah_payment_attempts`) and `refunds` (`myfatoorah_refunds`) without a `stateColumn`, so both took
 * `AttentionSource`'s default of `state` — and **neither table has a `state` column**. Both call it `status`, which
 * each source's own `columns` map already said (`'reason' => 'status'`) and which the models' `STATUS_*` constants
 * already said.
 *
 * The two engines failed differently, and that is the reason this file keeps testing both:
 *
 * - On **MySQL and MariaDB** the query was `SQLSTATE[42S22] Unknown column 'state'` and the hub answered **500**. Not
 *   an under-count: the whole Channel Hub page was unreachable for every administrator. It is how this was found —
 *   `tests/Feature/StaffScope/StaffSliceSixScreensTest` went red on the real-engine gate, because that suite builds the
 *   MyFatoorah tables too, so `AttentionRegistry::all()` stopped skipping these two sources.
 * - On **SQLite** it did not fail at all. Laravel quotes the identifier as `"state"`, SQLite reads an unresolvable
 *   double-quoted word as a STRING LITERAL, and `'state' in ('mismatch')` is false of every row for ever. The screen
 *   loaded and reported nothing waiting.
 *
 * The fix is `stateColumn: 'status'` on both sources — one word each, no migration. The assertions below are the
 * post-fix ones: the real counts, on both engines, from fixtures built by the feature's own migrations. The last test
 * puts the defect back on a registry bound for its own duration and measures both failure modes, so this file still
 * holds the evidence for *why* the column is named, and so no future reader has to take the fix on trust.
 *
 * See `docs/gcc/ATTENTION-PAYMENT-SOURCES-MISSING-STATE-COLUMN-FIX-RECOMMENDATION.md`.
 */
class AttentionPaymentSourcesCountTheRowsWaitingTest extends AdminPagesTestCase
{
    use BuildsMyFatoorahSchema;
    use BuildsOdooWorld;

    /** The two sources this file is about. Both read their state from `status`. */
    private const PAYMENT_SOURCES = ['payment_mismatches', 'refunds'];

    protected function setUp(): void
    {
        parent::setUp();
        // AdminPagesTestCase builds nine of the eleven sources' tables; these two traits build the other two, each from
        // the feature's REAL migrations, so the columns under test are the production columns and not a typed-in shape.
        $this->buildOdooSchema();
        $this->runMyFatoorahMigrations();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00:00 UTC'));
    }

    // ---- the schema fact, asserted rather than assumed ---------------------------------------------------------------

    public function test_both_payments_sources_name_the_status_column_their_tables_actually_have(): void
    {
        foreach (self::PAYMENT_SOURCES as $key) {
            $source = app(AttentionRegistry::class)->find($key);

            $this->assertNotNull($source, "{$key} is not registered, so this test would prove nothing");
            $this->assertSame('status', $source->stateColumn, "{$key} must read its state from the column its table has");
            $this->assertTrue(Schema::hasColumn($source->table(), 'status'), "{$source->table()}.status is what the source names");
            $this->assertFalse(
                Schema::hasColumn($source->table(), 'state'),
                "{$source->table()} now has a `state` column, which changes this finding entirely",
            );
        }
    }

    // ---- the counts, on both engines ---------------------------------------------------------------------------------

    /**
     * **The assertion that matters.** Three rows that every part of this feature agrees need a person — a payment taken
     * for the wrong amount, a refund the gateway failed, a refund the gateway rejected — counted as three.
     *
     * No engine skip. The point of the fix is that both engines now answer the same, and the point of asserting it here
     * is that only a real engine ever said so loudly when they did not.
     */
    public function test_a_mismatched_payment_and_two_broken_refunds_are_counted_on_both_engines(): void
    {
        $this->aPaymentTakenForTheWrongAmount();
        $this->aRefundTheGatewayFailed();
        $this->aRefundTheGatewayRejected();

        $this->assertSame(1, MyFatoorahPaymentAttempt::where('status', 'mismatch')->count(), 'the mismatch row was written');
        $this->assertSame(2, MyFatoorahRefund::whereIn('status', [MyFatoorahRefund::STATUS_FAILED, MyFatoorahRefund::STATUS_REJECTED])->count(), 'both refund rows were written');

        $summary = app(AttentionCollector::class)->summary();

        $this->assertSame(1, $summary['by_source']['payment_mismatches'], 'the payment taken for the wrong amount is counted');
        $this->assertSame(2, $summary['by_source']['refunds'], 'both refunds a customer is owed are counted');
        $this->assertSame(3, $summary['by_domain']['payments']);
        $this->assertSame(3, $summary['total']);
        $this->assertSame(3, $summary['late'], 'and all three are overdue, which is what a week-old unpaid refund is');

        $states = array_map(
            static fn ($item): string => $item->state,
            array_values(array_filter(
                app(AttentionCollector::class)->items(),
                static fn ($item): bool => in_array($item->source, self::PAYMENT_SOURCES, true),
            )),
        );

        $this->assertSame(['mismatch', 'failed', 'rejected'], $states, 'each row carries a state the screen already has a translation for');
    }

    /**
     * The hub renders and says three.
     *
     * On a real engine this request was a 500 before the fix, so this is the regression test for the page itself and not
     * only for the number on it.
     */
    public function test_the_hub_renders_and_reports_the_three_payment_rows_waiting(): void
    {
        $this->aPaymentTakenForTheWrongAmount();
        $this->aRefundTheGatewayFailed();
        $this->aRefundTheGatewayRejected();

        $this->assertSame(3, $this->get(route('admin.sales-channels.index'))->assertOk()->viewData('attentionWaiting'));
    }

    // ---- and the row can now be acted on -----------------------------------------------------------------------------

    /**
     * `AttentionActions` filters by the same column, so before the fix a person who found the failed refund some other
     * way still could not record it: `review()` refused with `attention_row_is_no_longer_waiting`, which was false.
     *
     * Both halves are asserted here because they are the feature's own promise: the review records what a person saw,
     * and it does **not** settle the operation. The refund is still `failed` afterwards, because that is what happened.
     */
    public function test_a_failed_refund_can_be_reviewed_and_the_trail_records_what_was_seen(): void
    {
        $refundId = $this->aRefundTheGatewayFailed();

        $outcome = app(AttentionActions::class)->review(
            sourceKey: 'refunds',
            id: $refundId,
            adminId: 1,
            outcome: 'not_done_at_channel',
            note: 'MyFatoorah shows the refund was never made; the customer is still owed 150.00 SAR.',
        );

        $this->assertTrue($outcome['ok'], 'the row is waiting and the review must be recordable');
        $this->assertNull($outcome['refusal']);

        $review = ChannelAttentionReview::where('source', 'refunds')->where('source_row_id', $refundId)->sole();
        $this->assertSame('failed', $review->observed_state, 'the trail records the state the person saw');
        $this->assertSame('not_done_at_channel', $review->outcome);
        $this->assertSame(1, (int) $review->reviewed_by);

        $this->assertSame(
            MyFatoorahRefund::STATUS_FAILED,
            MyFatoorahRefund::findOrFail($refundId)->status,
            'a review is a person reading a screen, and must not settle the refund',
        );
        $this->assertSame(1, app(AttentionCollector::class)->summary()['by_source']['refunds'], 'reviewed is not closed, so it is still waiting');
    }

    /** Closing the alert takes the row off the list, and still leaves the refund itself alone. */
    public function test_closing_the_alert_takes_the_refund_off_the_list_without_settling_it(): void
    {
        $refundId = $this->aRefundTheGatewayFailed();
        $this->aRefundTheGatewayRejected();

        $outcome = app(AttentionActions::class)->review(
            sourceKey: 'refunds',
            id: $refundId,
            adminId: 1,
            outcome: 'no_longer_relevant',
            note: 'The order was cancelled and the customer was paid in cash at the branch; receipt attached.',
            closeTheAlert: true,
        );

        $this->assertTrue($outcome['ok']);
        $this->assertSame(1, app(AttentionCollector::class)->summary()['by_source']['refunds'], 'the closed one is off the list, the rejected one is not');
        $this->assertSame(MyFatoorahRefund::STATUS_FAILED, MyFatoorahRefund::findOrFail($refundId)->status);
    }

    // ---- the teeth: what the wrong column did, measured on both engines ----------------------------------------------

    /**
     * **Why the column is named, demonstrated rather than asserted in a comment.** The same collector, the same three
     * rows, and a registry whose two payments sources are put back to `state` for the length of this test.
     *
     * This is the teeth check for every count above — it shows the numbers come from the column and not from an insert
     * that happened to work — and it is the only place either failure mode is still reachable, so it records both:
     * silence on SQLite, 42S22 on a real engine.
     */
    public function test_naming_a_column_the_table_does_not_have_counts_nothing_on_sqlite_and_throws_on_a_real_engine(): void
    {
        $this->aPaymentTakenForTheWrongAmount();
        $this->aRefundTheGatewayFailed();
        $this->aRefundTheGatewayRejected();

        $this->app->instance(AttentionRegistry::class, new RegressedAttentionRegistry());

        if (DB::connection()->getDriverName() !== 'sqlite') {
            try {
                app(AttentionCollector::class)->summary();
                $this->fail('on a real engine a missing column must raise, not answer');
            } catch (QueryException $exception) {
                $this->assertSame('42S22', $exception->getCode(), 'the error is a missing column and not something else');
                $this->assertStringContainsString("'state'", $exception->getMessage());
            }

            $this->get(route('admin.sales-channels.index'))->assertStatus(500);

            return;
        }

        $summary = app(AttentionCollector::class)->summary();

        $this->assertSame(0, $summary['by_source']['payment_mismatches'], 'SQLite reads the unresolvable `"state"` as a string literal');
        $this->assertSame(0, $summary['by_source']['refunds']);
        $this->assertSame(0, $summary['total'], 'and the hub would tell an administrator that nothing is waiting');
        $this->assertSame(0, $summary['late']);
    }

    // ---- the guard: no twelfth source repeats this -------------------------------------------------------------------

    /**
     * Every registered source's state column, resolved against the real schema.
     *
     * Asserting an **empty** set rather than "eleven are fine" is what makes this fail in the direction that matters: a
     * twelfth source added with a column its table does not have appears here by name and table, on an engine where
     * nothing else would say so.
     *
     * `assertCount(11, ...)` comes first and deliberately. `AttentionRegistry::all()` skips a source whose table has not
     * been migrated, so without that line a source this suite stopped building would be silently unchecked rather than
     * reported.
     */
    public function test_every_registered_sources_state_column_is_a_column_of_its_table(): void
    {
        $sources = app(AttentionRegistry::class)->all();

        $this->assertCount(11, $sources, 'every source must be built by this suite, or an unchecked one is being skipped');

        $missing = [];
        foreach ($sources as $source) {
            if (!Schema::hasColumn($source->table(), $source->stateColumn)) {
                $missing[$source->key] = $source->table() . '.' . $source->stateColumn;
            }
        }

        $this->assertSame([], $missing, 'a source names a state column its table does not have');
    }

    /** The `since` column each source counts `late` by, which is the registry's other column named in SQL. */
    public function test_every_registered_sources_since_column_is_real(): void
    {
        foreach (app(AttentionRegistry::class)->all() as $source) {
            $since = $source->column('since');
            if ($since === null) {
                continue;
            }

            $this->assertTrue(
                Schema::hasColumn($source->table(), $since),
                "{$source->key} counts how long a row has waited by {$source->table()}.{$since}, which does not exist",
            );
        }
    }

    // ---- the rows ----------------------------------------------------------------------------------------------------

    /**
     * A gateway that captured an amount we never asked for. `mismatch` is a real `App\Enums\MyFatoorah\AttemptStatus`
     * case, written by `ReconciliationService`; it is set directly here because reaching it through the gateway would
     * put a whole payment flow between this test and the one column it is about.
     */
    private function aPaymentTakenForTheWrongAmount(): int
    {
        return (int) DB::table('myfatoorah_payment_attempts')->insertGetId([
            'payment_request_id' => (string) Str::uuid(),
            'attempt_number' => 1,
            'external_identifier' => 'MF-ATTEMPT-MISMATCH-1',
            'invoice_id' => '990011',
            'payment_id' => '770011',
            'expected_amount' => 150.000,
            'expected_currency' => 'SAR',
            'captured_amount' => 165.000,
            'captured_currency' => 'SAR',
            'status' => 'mismatch',
            'mode' => 'test',
            'platform' => 'web',
            'last_error_code' => 'amount_mismatch',
            'last_error_message' => 'Captured 165.000 SAR against an expected 150.000 SAR.',
            'last_verified_at' => now()->subWeek(),
            'created_at' => now()->subWeek(),
            'updated_at' => now()->subWeek(),
        ]);
    }

    private function aRefundTheGatewayFailed(): int
    {
        return $this->aRefund(status: MyFatoorahRefund::STATUS_FAILED, identifier: 'MF-REFUND-FAILED-1', error: 'The gateway did not answer; the refund was never made.');
    }

    private function aRefundTheGatewayRejected(): int
    {
        return $this->aRefund(status: MyFatoorahRefund::STATUS_REJECTED, identifier: 'MF-REFUND-REJECTED-1', error: 'The gateway refused the refund.');
    }

    private function aRefund(string $status, string $identifier, string $error): int
    {
        return (int) DB::table('myfatoorah_refunds')->insertGetId([
            'payment_attempt_id' => 1,
            'order_id' => 12345,
            'external_identifier' => $identifier,
            'myfatoorah_reference' => $identifier,
            'amount' => 150.000,
            'currency' => 'SAR',
            'status' => $status,
            'requested_by' => 1,
            'last_error_code' => 'refund_' . $status,
            'last_error_message' => $error,
            'requested_at' => now()->subWeek(),
            'created_at' => now()->subWeek(),
            'updated_at' => now()->subWeek(),
        ]);
    }
}

/**
 * The real registry with the defect put back on its two payments sources, and nothing else touched.
 *
 * Derived from `parent::declared()` rather than retyped, so it carries whatever those sources' states, columns and
 * actions actually are: this stands in for the old declaration, it does not re-declare the feature. `AttentionSource`
 * is a final readonly class, hence a new instance rather than a mutated one.
 */
final class RegressedAttentionRegistry extends AttentionRegistry
{
    /** @return list<AttentionSource> */
    public function declared(): array
    {
        return array_map(static function (AttentionSource $source): AttentionSource {
            if (!in_array($source->key, ['payment_mismatches', 'refunds'], true)) {
                return $source;
            }

            return new AttentionSource(
                key: $source->key,
                domain: $source->domain,
                model: $source->model,
                states: $source->states,
                columns: $source->columns,
                actions: $source->actions,
                retryable: $source->retryable,
                pendingState: $source->pendingState,
                stateColumn: 'state',
            );
        }, parent::declared());
    }
}
