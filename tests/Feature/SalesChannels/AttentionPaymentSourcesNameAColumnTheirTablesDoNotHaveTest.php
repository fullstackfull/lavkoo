<?php

namespace Tests\Feature\SalesChannels;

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
 * **A characterisation of a live defect on the payments half of the attention screen. Every assertion below records
 * behaviour that is WRONG, and records it so that the fix is forced to change this file.**
 *
 * ## The defect in one line
 *
 * `AttentionRegistry` declares `payment_mismatches` (`myfatoorah_payment_attempts`) and `refunds`
 * (`myfatoorah_refunds`) without a `stateColumn`, so both take `AttentionSource`'s default of `state`. **Neither table
 * has a `state` column.** Both call it `status` — which each source's own `columns` map already says
 * (`'reason' => 'status'`), and which the models' `STATUS_*` constants already say. The third source in the same file,
 * `order_links`, passes `stateColumn: 'shipment_link_state'` with a comment explaining why, so the distinction was
 * understood and these two were missed.
 *
 * ## Why it is worse than an error
 *
 * On MySQL and MariaDB the query is a hard `SQLSTATE[42S22] Unknown column 'state'` and the hub answers 500 — loud,
 * and how this was found. On SQLite it does not fail at all: Laravel quotes the identifier as `"state"`, SQLite reads
 * an unresolvable double-quoted word as a STRING LITERAL, and `'state' in ('mismatch')` is false of every row for
 * ever. So both payments sources count **0, always**, the hub loads, and nothing anywhere says a number is missing.
 *
 * A row in either table is somebody's money: a gateway that took an amount we did not ask for, or a refund the gateway
 * refused. The `refunds` source's own reason for existing is "A customer is owed money and no machine tries again" —
 * a person is supposed to see that on a screen, and never does. The screen is otherwise complete: every translation
 * key these two sources need (`attention_source_refunds`, `attention_state_mismatch`, `attention_why_refunds`, …)
 * already exists in `resources/lang/en/new-messages.php`. Only the column name is wrong.
 *
 * ## What the fix is, and what it must do to this file
 *
 * `stateColumn: 'status'` on both sources — one word each, no migration, no schema change. It is NOT applied here:
 * this branch reproduces a runtime defect on a payments surface and recommends it; the owner authorises it. See
 * `docs/gcc/ATTENTION-PAYMENT-SOURCES-MISSING-STATE-COLUMN-FIX-RECOMMENDATION.md`.
 *
 * When that fix lands, every `assertSame(0, ...)` below becomes wrong and this file must be rewritten to assert the
 * real counts (1, 2 and 3). That is the point of writing it this way: a characterisation test that keeps passing after
 * the fix would have characterised nothing.
 */
class AttentionPaymentSourcesNameAColumnTheirTablesDoNotHaveTest extends AdminPagesTestCase
{
    use BuildsMyFatoorahSchema;
    use BuildsOdooWorld;

    /** The two sources whose declared state column is not a column of their table. */
    private const BROKEN_SOURCES = ['payment_mismatches', 'refunds'];

    protected function setUp(): void
    {
        parent::setUp();
        // AdminPagesTestCase builds nine of the eleven sources' tables; these two traits build the other two, each from
        // the feature's REAL migrations, so the columns under test are the production columns and not a typed-in shape.
        $this->buildOdooSchema();
        $this->runMyFatoorahMigrations();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00:00 UTC'));
    }

    // ---- the schema fact the registry contradicts --------------------------------------------------------------------

    public function test_neither_payments_table_has_the_state_column_its_attention_source_queries(): void
    {
        foreach (self::BROKEN_SOURCES as $key) {
            $source = app(AttentionRegistry::class)->find($key);

            $this->assertNotNull($source, "{$key} is not registered, so this test would prove nothing");
            $this->assertSame('state', $source->stateColumn, "{$key} no longer queries `state`; rewrite this test for the fix");
            $this->assertFalse(
                Schema::hasColumn($source->table(), 'state'),
                "{$source->table()} now has a `state` column, which changes this finding entirely",
            );
            $this->assertTrue(
                Schema::hasColumn($source->table(), 'status'),
                "{$source->table()} calls it `status`, and that is what the source should name",
            );
            $this->assertSame('status', $source->column('reason'), 'the source itself already reads the state as `status` for the reason column');
        }
    }

    // ---- consequence 2: on every engine, money waiting for a person is counted as nothing -----------------------------

    /**
     * **The assertion that matters.** Three rows that every part of this feature agrees need a person — a payment taken
     * for the wrong amount, a refund the gateway failed, a refund the gateway rejected — and the hub's count of them is
     * zero.
     *
     * On SQLite this is the whole defect: no error, no warning, a screen that loads and under-reports by exactly the
     * number of rows there are. On MySQL the same query throws instead, which the next test records.
     */
    public function test_a_mismatched_payment_and_two_broken_refunds_are_counted_as_nothing_waiting_for_anybody(): void
    {
        $this->skipWhereTheQueryThrowsInstead();

        $this->aPaymentTakenForTheWrongAmount();
        $this->aRefundTheGatewayFailed();
        $this->aRefundTheGatewayRejected();

        $this->assertSame(1, MyFatoorahPaymentAttempt::where('status', 'mismatch')->count(), 'the mismatch row was written');
        $this->assertSame(2, MyFatoorahRefund::whereIn('status', [MyFatoorahRefund::STATUS_FAILED, MyFatoorahRefund::STATUS_REJECTED])->count(), 'both refund rows were written');

        $summary = app(AttentionCollector::class)->summary();

        $this->assertSame(0, $summary['by_source']['payment_mismatches'], 'a payment taken for the wrong amount is not counted, and should be');
        $this->assertSame(0, $summary['by_source']['refunds'], 'two refunds a customer is owed are not counted, and should be');
        $this->assertSame(0, $summary['by_domain']['payments'] ?? 0, 'the payments domain reads empty while three rows wait in it');
        $this->assertSame(0, $summary['total'], 'the hub tells an administrator that nothing is waiting');
        $this->assertSame(0, $summary['late'], 'and nothing is overdue either, though all three were recorded a week ago');

        $this->assertSame([], array_values(array_filter(
            app(AttentionCollector::class)->items(),
            static fn ($item): bool => in_array($item->source, self::BROKEN_SOURCES, true),
        )), 'and the list itself holds none of them, so there is nothing to open');
    }

    /** The hub renders, says nothing is waiting, and is believed. */
    public function test_the_hub_reports_nothing_waiting_while_three_payment_rows_wait(): void
    {
        $this->skipWhereTheQueryThrowsInstead();

        $this->aPaymentTakenForTheWrongAmount();
        $this->aRefundTheGatewayFailed();
        $this->aRefundTheGatewayRejected();

        $this->assertSame(0, $this->get(route('admin.sales-channels.index'))->assertOk()->viewData('attentionWaiting'));
    }

    /**
     * And a person who finds the refund another way cannot record what they found: `AttentionActions` filters by the
     * same missing column, so the row it is asked to review reads as one that is no longer waiting.
     *
     * Included because it is the same one-word fix, and because it shows the defect is not confined to a count: the
     * review trail — who looked, when, and what they saw — is unreachable for every row in both tables.
     */
    public function test_a_broken_refund_cannot_even_be_reviewed(): void
    {
        $this->skipWhereTheQueryThrowsInstead();

        $refundId = $this->aRefundTheGatewayFailed();

        $outcome = app(AttentionActions::class)->review(
            sourceKey: 'refunds',
            id: $refundId,
            adminId: 1,
            outcome: 'not_done_at_channel',
            note: 'MyFatoorah shows the refund was never made; the customer is still owed 150.00 SAR.',
        );

        $this->assertFalse($outcome['ok']);
        $this->assertSame('attention_row_is_no_longer_waiting', $outcome['refusal'], 'the row is waiting; the query cannot see it');
    }

    // ---- consequence 1: on a real engine the same query is a hard error ----------------------------------------------

    /**
     * How this was found. `tests/Feature/StaffScope/StaffSliceSixScreensTest` went red on the real-engine gate with
     * exactly this, because that suite builds the MyFatoorah tables as well as the channel ones, so the registry stops
     * skipping these two sources and the hub's `count()` reaches a column that is not there.
     */
    public function test_on_a_real_engine_the_summary_throws_rather_than_under_reporting(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped(
                'SQLite reads the unresolvable `"state"` as a string literal instead of failing, which is the silent half of this '
                . 'defect and is asserted above. Only a real engine raises 42S22.',
            );
        }

        $this->aPaymentTakenForTheWrongAmount();

        try {
            app(AttentionCollector::class)->summary();
            $this->fail('the summary answered; on a real engine it must fail on the missing column');
        } catch (QueryException $exception) {
            $this->assertSame('42S22', $exception->getCode(), 'the error is a missing column and not something else');
            $this->assertStringContainsString("'state'", $exception->getMessage());
        }

        $this->get(route('admin.sales-channels.index'))->assertStatus(500);
    }

    // ---- the fix this file recommends, proven without applying it ----------------------------------------------------

    /**
     * **The recommendation, measured.** The same collector against the same three rows, with nothing changed but the
     * one word: a registry whose two payments sources name `status` instead of `state`.
     *
     * Runtime code is deliberately untouched on this branch, so the correction is made on a registry declared here and
     * bound for the length of this test. That is enough to answer the question a reviewer will ask — does
     * `stateColumn: 'status'` actually make the hub count these rows, on both engines — without this branch changing a
     * payments surface on its own authority.
     *
     * It is also the teeth check for every `assertSame(0, ...)` above: the counts here are 1, 2 and 3 from the same
     * fixtures, so the zeros are the column's doing and not an insert that never happened.
     */
    public function test_naming_the_status_column_makes_the_same_three_rows_count_on_both_engines(): void
    {
        $this->aPaymentTakenForTheWrongAmount();
        $this->aRefundTheGatewayFailed();
        $this->aRefundTheGatewayRejected();

        $this->app->instance(AttentionRegistry::class, new CorrectedAttentionRegistry());

        $summary = app(AttentionCollector::class)->summary();

        $this->assertSame(1, $summary['by_source']['payment_mismatches'], 'the payment taken for the wrong amount is seen');
        $this->assertSame(2, $summary['by_source']['refunds'], 'both refunds a customer is owed are seen');
        $this->assertSame(3, $summary['by_domain']['payments']);
        $this->assertSame(3, $summary['total']);
        $this->assertSame(3, $summary['late'], 'and all three are overdue, which is what a week-old unpaid refund is');

        $states = array_map(
            static fn ($item): string => $item->state,
            array_values(array_filter(
                app(AttentionCollector::class)->items(),
                static fn ($item): bool => in_array($item->source, self::BROKEN_SOURCES, true),
            )),
        );

        $this->assertSame(['mismatch', 'failed', 'rejected'], $states, 'and each row carries a state the screen already has a translation for');
    }

    // ---- the guard: no twelfth source repeats this -------------------------------------------------------------------

    /**
     * Every registered source's state column, resolved against the real schema.
     *
     * **The exception list is the finding, and it must shrink to nothing.** Nine of the eleven sources name a real
     * column; the two named in `BROKEN_SOURCES` do not. Asserting the exact set rather than "nine are fine" makes this
     * test fail in both directions a reader needs: a twelfth source added with the wrong column appears in the set, and
     * the moment the two are corrected the set empties and the list here has to be emptied with it.
     *
     * Cheap and reliable because `AttentionRegistry::all()` already skips a source whose table has not been migrated,
     * so this asks the question only of tables that exist.
     */
    public function test_every_registered_sources_state_column_is_real_except_the_two_this_file_characterises(): void
    {
        $sources = app(AttentionRegistry::class)->all();

        $this->assertCount(11, $sources, 'every source must be built by this suite, or an unchecked one is being skipped');

        $missing = [];
        foreach ($sources as $source) {
            if (!Schema::hasColumn($source->table(), $source->stateColumn)) {
                $missing[$source->key] = $source->table() . '.' . $source->stateColumn;
            }
        }

        $this->assertSame(self::BROKEN_SOURCES, array_keys($missing), 'exactly these sources name a state column their table does not have');
        $this->assertSame([
            'payment_mismatches' => 'myfatoorah_payment_attempts.state',
            'refunds' => 'myfatoorah_refunds.state',
        ], $missing);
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

    /**
     * The silent half of the defect is a SQLite behaviour. On a real engine the same call throws, which is asserted on
     * its own; these tests would otherwise error there and read as broken code rather than as the recorded finding.
     */
    private function skipWhereTheQueryThrowsInstead(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('On a real engine this query raises 42S22 instead of answering zero; see the test that asserts that.');
        }
    }
}

/**
 * The real registry with the recommended one-word correction applied to its two payments sources, and nothing else
 * touched.
 *
 * Derived from `parent::declared()` rather than retyped, so it carries whatever those sources' states, columns and
 * actions actually are: this stands in for the fix, it does not re-declare the feature. `AttentionSource` is a final
 * readonly class, hence a new instance rather than a mutated one.
 */
final class CorrectedAttentionRegistry extends AttentionRegistry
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
                stateColumn: 'status',
            );
        }, parent::declared());
    }
}
