<?php

namespace Tests\Feature\Concurrency;

use App\Models\OrderItemCommissionEdit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/**
 * One sale of 10.000 dinars at 7.5%, edited twice, or edited and refunded, by two processes at the same instant. Which of them is first is left to the server,
 * so every figure asserted is the one both orders end on.
 */
class TheBooksOfAnEditedSaleRaceTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    private int $order;

    private int $line;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->buildTheWorldOfASellersSale();
        // products.category_id is a column of the dump; the shelf of this world leaves it out.
        foreach (array_diff(['category_id', 'sub_category_id', 'sub_sub_category_id'], Schema::getColumnListing('products')) as $level) {
            Schema::table('products', static fn (Blueprint $table) => $table->string($level)->nullable());
        }
        (require database_path('migrations/2027_03_02_101500_create_order_item_commission_edits_table.php'))->up();
        $this->order = (int) $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 10)->id;
        $this->line = (int) DB::table('order_details')->where('order_id', $this->order)->value('id');
        $this->assertSame([10.0, -0.75], $this->entries('order_details'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_two_edits_at_once_leave_the_ledger_at_what_the_line_is_worth(): void
    {
        $this->atOnce([
            ['op' => 'sale_books.edit', 'order' => $this->order, 'edit' => $this->anEdit(), 'quantity' => 3],
            ['op' => 'sale_books.edit', 'order' => $this->order, 'edit' => $this->anEdit(), 'quantity' => 5],
        ]);

        $units = (int) DB::table('order_details')->where('id', $this->line)->value('qty');
        $this->assertSame([round($units * 9.25, 4), $units * 10.0], [$this->balance(), $this->recorded('commissionable_amount')]);
        $this->assertSame(2, DB::table('order_item_commission_edits')->count());
    }

    public function test_one_edit_asked_for_twice_at_once_is_written_once(): void
    {
        DB::table('order_details')->where('id', $this->line)->update(['qty' => 2]);
        $edit = $this->anEdit();

        $this->atOnce(array_fill(0, 3, ['op' => 'sale_books.ask_again', 'order' => $this->order, 'edit' => $edit]));

        $this->assertSame([10.0, -0.75], $this->entries(OrderItemCommissionEdit::LEDGER_REFERENCE));
        $this->assertSame(18.5, $this->balance());
    }

    /** Five of it given back while a unit is added: two units less the five, and the commission of each, whichever was first. */
    public function test_an_edit_and_a_refund_at_once_are_both_on_the_ledger_whole(): void
    {
        $this->atOnce([
            ['op' => 'sale_books.edit', 'order' => $this->order, 'edit' => $this->anEdit(), 'quantity' => 2],
            ['op' => 'sale_books.refund', 'line' => $this->line, 'amount' => 5, 'refund' => 1],
        ]);

        $this->assertSame([10.0, -0.75], $this->entries(OrderItemCommissionEdit::LEDGER_REFERENCE));
        $this->assertSame([-5.0, 0.375], $this->entries('refund_order_details'));
        $this->assertSame([13.875, 1.5, 0.375], [$this->balance(), $this->recorded('commission_amount'), $this->recorded('reversed_amount')]);
    }

    /** @param list<array<string, mixed>> $perProcess */
    private function atOnce(array $perProcess): void
    {
        foreach (ConcurrentRunner::run('sale_books.edit', $perProcess) as $index => $report) {
            $this->assertTrue($report['ok'], "process {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }

        $running = 0.0;
        foreach (DB::table('vendor_ledger_entries')->orderBy('id')->get() as $entry) {
            $running = round($running + $entry->credit - $entry->debit, 4);
            $this->assertSame($running, (float) $entry->balance_after, "the chain breaks at entry {$entry->id}");
        }
    }

    private function anEdit(): int
    {
        return DB::table('order_edit_histories')->insertGetId(['order_id' => $this->order, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<float> what each entry of this kind moved, a debit below zero */
    private function entries(string $reference): array
    {
        return DB::table('vendor_ledger_entries')->where('reference_type', $reference)->orderBy('id')->get()
            ->map(static fn (object $entry): float => round($entry->credit - $entry->debit, 4))->all();
    }

    private function balance(): float
    {
        return round((float) DB::table('vendor_ledger_entries')->sum(DB::raw('credit - debit')), 4);
    }

    private function recorded(string $column): float
    {
        return round((float) DB::table('order_item_commissions')->where('order_details_id', $this->line)->value($column), 4);
    }
}
