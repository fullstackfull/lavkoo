<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\SendingState;
use App\Models\OdooPosting;
use App\Models\OperationalCostEntry;
use App\Models\ShopExpense;
use App\Services\Accounting\Odoo\OdooDraftBuilder;
use App\Services\Accounting\Odoo\OdooDraftResult;
use App\Services\Accounting\Odoo\OdooOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Expenses\ExpenseSending;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\TellsExpenses;
use App\Services\OperationalCosts\Invoices\InvoiceService;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooWorld;

/** A bill written among the cost invoices and among the expenses reaches the books once, whichever of the two was told first. */
class OneBillIsToldOneWayTest extends ExpensesTestCase
{
    use BuildsOdooWorld;

    private BooksInMemory $books;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooSchema();
        $this->switchOn(ExpenseSettings::TO_ODOO);
        $this->books = $this->connect();
        $this->books->tie($this->scope('SA'), new LocalRef(type: 'supplier', id: '1'), new RemoteRef(model: 'res.partner', id: 501));
        $this->mapOdooComponent('storage_daily');
    }

    public function test_costs_that_are_told_as_entries_keep_the_bill_back(): void
    {
        $cost = $this->costOfAnInvoice();
        app(OdooOutbox::class)->enqueue($cost);

        $expense = $this->told($this->invoiceOf($cost));

        $this->assertSame([], $this->books->records['account.move']);
        $this->assertSame([SendingState::Held, 'expense_its_costs_stand_in_odoo'], [$expense->sending_state, $expense->sending_reason]);

        OdooPosting::query()->update(['state' => OdooPosting::DEAD]);
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->books->handle(app(TellsExpenses::class));
        $this->assertCount(1, $this->books->records['account.move'], 'what never reached Odoo holds nothing back');
    }

    public function test_a_bill_that_was_told_keeps_its_costs_back(): void
    {
        $cost = $this->costOfAnInvoice();
        $other = $this->costOfAnInvoice('INV-2', '40');
        $this->assertTrue($this->draftOf($cost)->isReady(), implode(', ', $this->draftOf($cost)->refusals));

        $this->told($this->invoiceOf($cost));

        $this->assertCount(1, $this->books->records['account.move']);
        $this->assertSame('cost_is_in_the_bill_of_an_expense', $this->draftOf($cost)->firstRefusal());
        $this->assertTrue($this->draftOf($other)->isReady());
    }

    private function told(int $invoiceId): ShopExpense
    {
        $expense = $this->approved(['cost_invoice_id' => $invoiceId]);
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->books->handle(app(TellsExpenses::class));

        return $expense->refresh();
    }

    private function costOfAnInvoice(string $number = 'INV-1', string $amount = '100'): OperationalCostEntry
    {
        $invoices = app(InvoiceService::class);
        $invoice = $invoices->create(
            data: ['provider_code' => 'a warehouse', 'party_type' => 'provider', 'party_name' => 'A warehouse', 'invoice_number' => $number, 'invoice_date' => '2027-03-01', 'currency' => 'SAR', 'kind' => 'service', 'total' => $amount],
            items: [['cost_component' => 'storage_daily', 'amount' => $amount, 'description' => 'Storage of March']],
            adminId: self::MANAGER,
        )->invoice;
        $invoices->approve($invoice, self::MANAGER);

        return OperationalCostEntry::query()->findOrFail($invoice->items()->sole()->entry_id);
    }

    private function invoiceOf(OperationalCostEntry $cost): int
    {
        return (int) DB::table('operational_cost_invoice_items')->where('id', $cost->invoice_item_id)->value('invoice_id');
    }

    private function draftOf(OperationalCostEntry $cost): OdooDraftResult
    {
        return app(OdooDraftBuilder::class)->forCostEntry($cost, $this->odooPreflight());
    }
}
