<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\WriteResult;
use App\Enums\OperationalCosts\CostState;
use App\Models\DirectOrder;
use App\Models\OdooPosting;
use App\Models\OperationalCostInvoice;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\Support\ShopNews;
use App\Services\Marketplace\PurchaseOrderService;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Purchases\BillsInOdoo;
use App\Services\Odoo\Purchases\EventsOfPurchases;
use App\Services\Odoo\Purchases\SupplierBillsToMatch;

/** One bill of a supplier is one bill in the books, also when the answer was lost, when two workers come at once, and when somebody typed it in over there. */
class ABillOfASupplierInOdooTest extends PurchasesInOdooTestCase
{
    /** @return array{0: OperationalCostInvoice, 1: DirectOrder, 2: Supplier} 60 for the goods and 5 for the way, approved */
    private function approvedBill(array $goods = [], array $with = []): array
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $order = $this->requested($this->channelSale('100'), $supplier);
        $this->tied('supplier', $supplier->id, 'res.partner');
        $this->tied('product', 50, 'product.product');
        $bill = $this->bill($supplier, [$goods + ['quantity' => 1, 'unit_price' => 60, 'tax_amount' => 0], ['kind' => 'shipping', 'quantity' => 1, 'amount' => 5, 'tax_amount' => 0]], with: $with);
        $bills = app(SupplierBills::class);
        $items = $bill->items()->orderBy('line_no')->get();
        $bills->divide($items[0], [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->divideByCost($items[1], [$order->lines->sole()->id], adminId: 1);
        $bills->approve($bill, adminId: 1);

        return [$bill->fresh(), $order, $supplier];
    }

    private function billsThere(): int
    {
        return count($this->odoo->records['account.move'] ?? []);
    }

    public function test_the_bill_is_written_as_it_is_and_only_as_a_draft(): void
    {
        [$bill, $order] = $this->approvedBill();
        $asked = $this->tied('direct_order', $order->id, 'purchase.order.line', ['order_id' => 1], line: (string) $order->lines->sole()->id);
        foreach (range(1, 10) as $time) {
            $this->tell($bill, ShopNews::BILL_APPROVED);
        }

        $this->assertSame(['purchasing.write_bill'], $this->odoo->sent);
        $move = array_values($this->odoo->records['account.move'])[0];
        $this->assertSame(['in_invoice', 'B-1', 'draft', '65', 7, 12], [$move['move_type'], $move['ref'], $move['state'], $move['amount_total'], $move['company_id'], $move['journal_id']]);
        $this->assertSame([[$asked, '60.000000'], [null, '5.000000']], array_map(static fn (array $line): array => [$line[2]['purchase_line_id'] ?? null, $line[2]['price_unit']], $move['invoice_line_ids']));
    }

    public function test_saved_there_but_the_answer_was_lost_and_two_try_again_at_once(): void
    {
        [$bill] = $this->approvedBill();
        $this->odoo->losesTheNextAnswer = true;
        $this->assertSame(WriteResult::Unknown, $this->tell($bill, ShopNews::BILL_APPROVED)[0]->result);
        $this->assertNull($this->remoteOf('supplier_bill', $bill->id, 'account.move'));

        $this->assertSame([WriteResult::FoundThere, WriteResult::FoundThere], [$this->tell($bill, ShopNews::BILL_APPROVED)[0]->result, $this->tell($bill, ShopNews::BILL_APPROVED)[0]->result]);
        $this->assertSame([1, ['purchasing.write_bill']], [$this->billsThere(), $this->odoo->sent]);
        $this->assertSame(array_key_first($this->odoo->records['account.move']), $this->remoteOf('supplier_bill', $bill->id, 'account.move'));
    }

    public function test_another_worker_between_the_looking_and_the_sending_makes_no_second_one(): void
    {
        [$bill] = $this->approvedBill();
        $this->odoo->inBetween = fn () => $this->tell($bill, ShopNews::BILL_APPROVED);

        $this->assertSame(WriteResult::FoundThere, $this->tell($bill, ShopNews::BILL_APPROVED)[0]->result);
        $this->assertSame(1, $this->billsThere());
    }

    public function test_a_bill_somebody_typed_in_there_is_tied_when_it_is_the_same_and_held_when_it_is_not(): void
    {
        [$bill, , $supplier] = $this->approvedBill();
        $there = $this->odoo->put('account.move', [
            'move_type' => 'in_invoice', 'partner_id' => $this->remoteOf('supplier', $supplier->id, 'res.partner'), 'company_id' => 7, 'currency_id' => 3, 'ref' => 'b-1', 'state' => 'posted', 'amount_total' => '64.00',
        ]);
        $this->assertSame(WriteResult::HeldBack, $this->tell($bill, ShopNews::BILL_APPROVED)[0]->result);
        $this->odoo->records['account.move'][$there]['amount_total'] = '65.00';
        $this->assertSame(WriteResult::FoundThere, $this->tell($bill, ShopNews::BILL_APPROVED)[0]->result);
        $this->assertSame([], $this->odoo->sent);
    }

    public function test_a_tax_nobody_decided_holds_the_bill_back_and_a_decided_one_goes_with_it(): void
    {
        [$bill] = $this->approvedBill(goods: ['tax_amount' => 9]);
        $this->assertHeldBack('tax_undecided', fn () => $this->tell($bill, ShopNews::BILL_APPROVED));
        app(SupplierBills::class)->decideTax(SupplierBill::query()->sole(), SupplierBills::TAX_NOT_A_COST, adminId: 1);
        $this->assertHeldBack('purchase_tax_not_set', fn () => $this->tell($bill, ShopNews::BILL_APPROVED));
        $this->odoo->settings['purchase_tax'] = $this->odoo->put('account.tax', ['amount' => 15]);
        $this->tell($bill, ShopNews::BILL_APPROVED);

        $this->assertSame('74', array_values($this->odoo->records['account.move'])[0]['amount_total']);
    }

    public function test_an_amount_that_does_not_go_into_its_units_is_right_to_the_last_place(): void
    {
        $supplier = $this->supplier();
        $this->tied('supplier', $supplier->id, 'res.partner');
        $bill = $this->bill($supplier, [['quantity' => 3, 'amount' => '10.000', 'tax_amount' => 0]]);
        app(SupplierBills::class)->approve($bill, adminId: 1);
        $this->tell($bill->fresh(), ShopNews::BILL_APPROVED);

        $this->assertSame('10', array_values($this->odoo->records['account.move'])[0]['amount_total']);
    }

    public function test_a_credit_note_waits_for_the_bill_it_corrects_and_names_it(): void
    {
        [$bill, $order, $supplier] = $this->approvedBill();
        $bills = app(SupplierBills::class);
        $note = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 20, 'tax_amount' => 0]], 'CN-1', ['kind' => 'credit_note', 'corrects_invoice_id' => $bill->id]);
        $bills->divide($note->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->approve($note, adminId: 1);
        $this->assertHeldBack('corrected_bill_not_there_yet', fn () => $this->tell($note->fresh(), ShopNews::BILL_APPROVED));
        $this->tell($bill, ShopNews::BILL_APPROVED);
        $this->tell($note->fresh(), ShopNews::BILL_APPROVED);

        $move = collect($this->odoo->records['account.move'])->last();
        $this->assertSame(['in_refund', '20', $this->remoteOf('supplier_bill', $bill->id, 'account.move')], [$move['move_type'], $move['amount_total'], $move['reversed_entry_id']]);
    }

    public function test_posting_needs_its_switch_and_its_approval(): void
    {
        [$bill] = $this->approvedBill();
        $this->odoo->settings['post_bills'] = true;
        $this->assertSame([WriteResult::Done, WriteResult::HeldBack], array_column($this->tell($bill, ShopNews::BILL_APPROVED), 'result'));
        $this->odoo->settings['approved'] = ['purchasing.post_bill'];
        $this->tell($bill, ShopNews::BILL_APPROVED);
        $this->assertSame('posted', array_values($this->odoo->records['account.move'])[0]['state']);
    }

    public function test_the_books_of_another_company_never_get_the_bill(): void
    {
        [$bill] = $this->approvedBill();
        $this->assertHeldBack('bill_of_another_company', fn () => $this->tell($bill, ShopNews::BILL_APPROVED, $this->scope(companyId: 8, legalEntityId: 2)));
        $this->assertSame(0, $this->billsThere());
    }

    public function test_the_costs_a_bill_became_are_not_queued_as_entries_of_their_own(): void
    {
        $this->approvedBill();
        (require database_path('migrations/2026_11_15_100000_create_odoo_accounting_tables.php'))->up();
        $own = $this->recordCost(CostState::Actual, '7');
        $this->artisan('odoo:enqueue');

        $this->assertNotContains(true, OdooPosting::query()->pluck('source_id')->map(static fn ($id): bool => (int) $id !== $own->id)->all());
    }

    public function test_a_bill_there_is_read_as_what_it_is_and_changes_nothing_here(): void
    {
        [$bill, , $supplier] = $this->approvedBill();
        $values = ['move_type' => 'in_invoice', 'partner_id' => $this->remoteOf('supplier', $supplier->id, 'res.partner'), 'company_id' => 7, 'currency_id' => 3, 'ref' => 'B-1', 'state' => 'posted', 'payment_state' => 'paid', 'amount_total' => '65.0', 'invoice_date' => '2026-11-20'];
        $take = fn (int $id) => app(BillsInOdoo::class)->take($this->scope(), $this->odoo->one($this->scope(), new RemoteRef('account.move', $id), []));
        $before = $bill->fresh()->getAttributes();
        $first = $this->odoo->put('account.move', $values);
        $this->assertSame([InboundResult::Updated, InboundResult::Unchanged], [$take($first), $take($first)]);
        $this->assertSame(InboundResult::Conflict, $take($this->odoo->put('account.move', $values)), 'A second one with the same number is shown, not tied.');
        $this->assertSame(InboundResult::NeedsTying, $take($this->odoo->put('account.move', ['ref' => 'B-9'] + $values)));
        $this->assertSame(InboundResult::OutOfScope, $take($this->odoo->put('account.move', ['company_id' => 8] + $values)));
        $this->assertSame($before, $bill->fresh()->getAttributes());
        $this->assertSame(1, OperationalCostInvoice::query()->count());
    }

    public function test_both_sides_of_a_bill_are_given_to_be_matched_and_one_that_stands_alone_too(): void
    {
        [$bill] = $this->approvedBill();
        $this->tell($bill, ShopNews::BILL_APPROVED);
        $alone = $this->odoo->put('account.move', ['move_type' => 'in_invoice', 'company_id' => 7, 'currency_id' => 3, 'ref' => 'X', 'state' => 'posted', 'amount_total' => '9', 'invoice_date' => '2026-11-21']);
        $match = app(SupplierBillsToMatch::class);
        $rows = iterator_to_array($match->rows($this->scope(), new MatchingPeriod('2026-11-01', '2026-11-30', 'Asia/Riyadh')), false);

        $this->assertSame([['shop', 'supplier_bill:' . $bill->id, '65.000000', true], ['odoo', 'supplier_bill:' . $bill->id, '65.000000', false], ['odoo', 'odoo:account.move:' . $alone, '9.000000', true]],
            array_map(static fn (MatchingRow $row): array => [$row->side, $row->event, $row->amount, $row->isFinal], $rows));
        $this->assertCount(2, iterator_to_array($match->rowsOf($this->scope(), new LocalRef('supplier_bill', (string) $bill->id)), false));
        $this->assertSame([], iterator_to_array($match->rowsOf($this->scope(legalEntityId: 2), new LocalRef('supplier_bill', (string) $bill->id)), false));
    }

    public function test_an_order_for_our_shelves_is_told_once_and_that_of_a_seller_never(): void
    {
        $told = [];
        $this->app->instance(ShopOutbox::class, new class ($told) implements ShopOutbox {
            public function __construct(private array &$told)
            {
            }

            public function record(ShopEvent $event): void
            {
                $this->told[] = $event->name . ':' . $event->of->id;
            }
        });
        $product = $this->platformProduct();
        $supplier = $this->supplier();
        $ours = $this->purchaseOrder($supplier, [[$product, 5, 12.5]], place: false);
        $theirs = $this->purchaseOrder($this->supplier('Of a seller', sellerId: 9), [[$product, 5, 12.5]], sellerId: 9, place: false);
        $told = [];
        app(PurchaseOrderService::class)->place($ours);
        app(PurchaseOrderService::class)->place($theirs);
        app(PurchaseOrderService::class)->place($ours->fresh());
        $this->assertSame(['purchasing.order_placed:' . $ours->id], $told);

        $this->tied('supplier', $supplier->id, 'res.partner');
        $this->tied('product', $product, 'product.product');
        $this->tell(PurchaseOrder::query()->findOrFail($ours->id), ShopNews::PURCHASE_ORDERED);
        $this->tell(PurchaseOrder::query()->findOrFail($ours->id), ShopNews::PURCHASE_ORDERED);
        $this->assertSame(['purchasing.place_order'], $this->odoo->sent);
        $this->assertSame('62.5', array_values($this->odoo->records['purchase.order'])[0]['amount_untaxed']);
    }

    public function test_every_event_is_declared_once_with_its_decision_and_its_reason(): void
    {
        $kinds = app(EventsOfPurchases::class)->kinds();
        $this->assertSame(count($kinds), count(array_unique(array_column($kinds, 'code'))));
        foreach ($kinds as $kind) {
            $this->assertNotSame('', $kind->why);
        }
    }
}
