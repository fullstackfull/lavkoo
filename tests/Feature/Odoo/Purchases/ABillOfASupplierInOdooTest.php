<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Enums\OperationalCosts\CostState;
use App\Models\DirectOrder;
use App\Models\Odoo\OdooEvent;
use App\Models\OdooPosting;
use App\Models\OperationalCostInvoice;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\Support\ShopNews;
use App\Services\Marketplace\PurchaseOrderService;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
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
        return count($this->there('account.move'));
    }

    public function test_the_bill_is_written_as_it_is_and_only_as_a_draft(): void
    {
        [$bill, $order] = $this->approvedBill();
        $asked = $this->tied('direct_order', $order->id, 'purchase.order.line', ['order_id' => 1, 'company_id' => 1], line: (string) $order->lines->sole()->id);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));
        foreach (range(1, 9) as $time) {
            $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($bill, ShopNews::BILL_APPROVED));
        }

        $this->assertSame([1, 1], [$this->odoo->countCalls('create'), $this->billsThere()]);
        $move = $this->there('account.move')[0];
        $this->assertSame(['in_invoice', 'B-1', 'draft', 65.0, 1, 12], [$move['move_type'], $move['ref'], $move['state'], $move['amount_total'], $move['company_id'], $move['journal_id']]);
        $this->assertEquals([[$asked, 60], [null, 5]], array_map(static fn (array $line): array => [$line[2]['purchase_line_id'] ?? null, $line[2]['price_unit']], $move['invoice_line_ids']));
    }

    public function test_saved_there_but_the_answer_was_lost_and_it_is_tried_again(): void
    {
        [$bill] = $this->approvedBill();
        $this->odoo->nextWrites = ['lost_after'];
        $this->work($bill);
        foreach (range(1, 3) as $time) {
            $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($bill, ShopNews::BILL_APPROVED));
        }

        $this->assertSame([1, 1], [$this->billsThere(), $this->odoo->countCalls('create')]);
        $this->assertSame(array_key_first($this->odoo->records['account.move']), $this->remoteOf('supplier_bill', $bill->id, 'account.move'));
    }

    public function test_a_lost_answer_whose_bill_is_not_found_waits_for_a_person_and_is_not_sent_again(): void
    {
        [$bill] = $this->approvedBill();
        $this->odoo->nextWrites = ['lost_before'];
        $this->assertSame(OdooEvent::NEEDS_PERSON, $this->work($bill)[0]);
        $this->assertSame(OdooEvent::NEEDS_PERSON, $this->work($bill)[0]);

        $this->assertSame([0, 1], [$this->billsThere(), $this->odoo->countCalls('create')]);
    }

    public function test_a_bill_somebody_typed_in_there_is_tied_when_it_is_the_same_and_held_when_it_is_not(): void
    {
        [$bill, , $supplier] = $this->approvedBill();
        $typed = ['move_type' => 'in_invoice', 'partner_id' => $this->remoteOf('supplier', $supplier->id, 'res.partner'), 'company_id' => 1, 'ref' => 'b-1', 'state' => 'posted'];
        $there = $this->odoo->put('account.move', $typed + ['amount_total' => 64.0]);
        $this->assertSame([OdooEvent::NEEDS_PERSON, 'found_something_else'], $this->work($bill));
        $this->odoo->put('account.move', ['amount_total' => 65.0], $there);
        $this->assertSame([OdooEvent::TOLD, null], $this->tellAgainAfterAPerson($bill));
        $this->assertSame([0, $there], [$this->odoo->countCalls('create'), $this->remoteOf('supplier_bill', $bill->id, 'account.move')]);
    }

    /** A person looked at what waited and lets it go on. @return array{0: ?string, 1: ?string} */
    private function tellAgainAfterAPerson(OperationalCostInvoice $bill): array
    {
        OdooEvent::query()->where('state', OdooEvent::NEEDS_PERSON)->update(['state' => OdooEvent::WAITING]);

        return $this->work($bill);
    }

    public function test_a_tax_nobody_decided_holds_the_bill_back_and_a_decided_one_goes_with_it(): void
    {
        [$bill] = $this->approvedBill(goods: ['tax_amount' => 9]);
        $this->assertSame([OdooEvent::HELD, 'tax_undecided'], $this->work($bill));
        app(SupplierBills::class)->decideTax(SupplierBill::query()->sole(), SupplierBills::TAX_NOT_A_COST, adminId: 1);
        $this->assertSame([OdooEvent::HELD, 'purchase_tax_not_set'], $this->work($bill));
        $this->policy(OdooDomain::Purchasing, ['purchase_tax' => $this->odoo->put('account.tax', ['amount' => 15])]);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));

        $this->assertSame(74.0, $this->there('account.move')[0]['amount_total']);
    }

    public function test_an_amount_that_does_not_go_into_its_units_is_right_to_the_last_place(): void
    {
        $supplier = $this->supplier();
        $this->tied('supplier', $supplier->id, 'res.partner');
        $bill = $this->bill($supplier, [['quantity' => 3, 'amount' => '10.001', 'tax_amount' => 0]]);
        app(SupplierBills::class)->approve($bill, adminId: 1);
        $this->work($bill);

        $this->assertSame(10.001, $this->there('account.move')[0]['amount_total']);
    }

    public function test_a_credit_note_waits_for_the_bill_it_corrects_and_names_it(): void
    {
        [$bill, $order, $supplier] = $this->approvedBill();
        $bills = app(SupplierBills::class);
        $note = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 20, 'tax_amount' => 0]], 'CN-1', ['kind' => 'credit_note', 'corrects_invoice_id' => $bill->id]);
        $bills->divide($note->items()->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->approve($note, adminId: 1);
        $this->policy(OdooDomain::Purchasing, ['purchase_journal' => null]);
        $this->assertSame([OdooEvent::HELD, 'corrected_bill_not_there_yet'], $this->work($note));
        $this->policy(OdooDomain::Purchasing, ['purchase_journal' => 12]);
        $this->work($bill);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($note));

        $move = $this->there('account.move')[1];
        $this->assertSame(['in_refund', 20.0, $this->remoteOf('supplier_bill', $bill->id, 'account.move')], [$move['move_type'], $move['amount_total'], $move['reversed_entry_id']]);
    }

    public function test_posting_needs_its_switch_its_approval_and_the_amount_it_was_written_with(): void
    {
        [$bill] = $this->approvedBill();
        $this->policy(OdooDomain::Purchasing, ['post_bills' => true]);
        $this->assertSame([OdooEvent::HELD, 'operation_closed'], $this->work($bill));
        $this->policy(OdooDomain::Purchasing, operations: ['purchasing.post_bill']);
        $this->assertSame([OdooEvent::HELD, 'needs_approval'], $this->work($bill));
        $this->approve('purchasing.post_bill');
        $id = array_key_first($this->odoo->records['account.move']);
        $this->odoo->put('account.move', ['amount_total' => 66.0], $id);
        $this->assertSame([OdooEvent::HELD, 'bill_changed_there'], $this->work($bill));
        $this->odoo->put('account.move', ['amount_total' => 65.0], $id);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));
        $this->assertSame('posted', $this->there('account.move')[0]['state']);
    }

    public function test_the_books_of_another_company_never_get_the_bill(): void
    {
        [$bill] = $this->approvedBill();
        SupplierBill::query()->update(['legal_entity_id' => 2]);
        $this->assertSame([OdooEvent::HELD, 'bill_of_another_company'], $this->work($bill));
        $this->assertSame(0, $this->billsThere());
    }

    public function test_the_costs_a_bill_became_are_not_queued_as_entries_of_their_own(): void
    {
        $this->approvedBill();
        $own = $this->recordCost(CostState::Actual, '7');
        $this->artisan('odoo:enqueue');

        $this->assertNotContains(true, OdooPosting::query()->pluck('source_id')->map(static fn ($id): bool => (int) $id !== $own->id)->all());
    }

    public function test_a_bill_there_is_read_as_what_it_is_and_changes_nothing_here(): void
    {
        [$bill, , $supplier] = $this->approvedBill();
        $values = ['move_type' => 'in_invoice', 'partner_id' => $this->remoteOf('supplier', $supplier->id, 'res.partner'), 'company_id' => 1, 'ref' => 'B-1', 'state' => 'posted', 'payment_state' => 'paid', 'amount_total' => 65.0, 'invoice_date' => '2026-11-20'];
        $take = fn (int $id) => app(BillsInOdoo::class)->take($this->scope, $this->read('account.move', $id, app(BillsInOdoo::class)->fields($this->scope)));
        $before = $bill->fresh()->getAttributes();
        $first = $this->odoo->put('account.move', $values);
        $this->assertSame([InboundResult::Updated, InboundResult::Unchanged], [$take($first), $take($first)]);
        $this->assertSame(InboundResult::Conflict, $take($this->odoo->put('account.move', $values)), 'A second one with the same number is shown, not tied.');
        $this->assertSame(InboundResult::NeedsTying, $take($this->odoo->put('account.move', ['ref' => 'B-9'] + $values)));
        $this->assertSame($before, $bill->fresh()->getAttributes());
        $this->assertSame(1, OperationalCostInvoice::query()->count());
    }

    public function test_both_sides_of_a_bill_are_given_to_be_matched_and_one_that_stands_alone_too(): void
    {
        [$bill] = $this->approvedBill();
        $this->work($bill);
        $alone = $this->odoo->put('account.move', ['move_type' => 'in_invoice', 'company_id' => 1, 'ref' => 'X', 'state' => 'posted', 'amount_total' => 9.0, 'invoice_date' => '2026-11-21']);
        $match = app(SupplierBillsToMatch::class);
        $rows = iterator_to_array($match->rows($this->scope, new MatchingPeriod('2026-11-01', '2026-11-30', 'Asia/Riyadh')), false);

        $this->assertSame([['shop', 'supplier_bill:' . $bill->id, '65.000000', true], ['odoo', 'supplier_bill:' . $bill->id, '65.000000', false], ['odoo', 'odoo:account.move:' . $alone, '9.000000', true]],
            array_map(static fn (MatchingRow $row): array => [$row->side, $row->event, $row->amount, $row->isFinal], $rows));
        $this->assertCount(2, iterator_to_array($match->rowsOf($this->scope, new LocalRef('supplier_bill', (string) $bill->id)), false));
        $another = new OdooScope(id: $this->scope->id, installation: $this->scope->installation, accountId: $this->scope->accountId, database: $this->scope->database, companyId: 1, legalEntityId: 2);
        $this->assertSame([], iterator_to_array($match->rowsOf($another, new LocalRef('supplier_bill', (string) $bill->id)), false));
    }

    public function test_an_order_for_our_shelves_is_told_once_and_that_of_a_seller_never(): void
    {
        $product = $this->platformProduct();
        $supplier = $this->supplier();
        $ours = $this->purchaseOrder($supplier, [[$product, 5, 12.5]], place: false);
        $theirs = $this->purchaseOrder($this->supplier('Of a seller', sellerId: 9), [[$product, 5, 12.5]], sellerId: 9, place: false);
        app(PurchaseOrderService::class)->place($ours);
        app(PurchaseOrderService::class)->place($theirs);
        app(PurchaseOrderService::class)->place($ours->fresh());
        $this->assertSame([(string) $ours->id], OdooEvent::query()->where('name', ShopNews::PURCHASE_ORDERED)->pluck('local_id')->all());

        $this->tied('supplier', $supplier->id, 'res.partner');
        $this->tied('product', $product, 'product.product');
        $this->assertSame([OdooEvent::TOLD, null], $this->work($ours));
        $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($ours, ShopNews::PURCHASE_ORDERED));
        $this->assertSame([1, 62.5, 'draft'], [$this->odoo->countCalls('create'), $this->there('purchase.order')[0]['amount_untaxed'], $this->there('purchase.order')[0]['state']]);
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
