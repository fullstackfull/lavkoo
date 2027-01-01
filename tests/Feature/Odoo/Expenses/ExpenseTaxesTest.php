<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\PostingState;
use App\Enums\Expenses\SendingState;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxPartySeat;
use App\Models\OdooTaxTie;
use App\Models\ShopExpense;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Expenses\ExpenseInOdoo;
use App\Services\Odoo\Expenses\ExpenseSending;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\Odoo\Expenses\TellsExpenses;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\TaxWords;
use Tests\Support\BuildsTaxFiles;

/** What the tax part decides about the lines of an expense, and the closed period of the books. The rates are invented. */
class ExpenseTaxesTest extends ExpensesTestCase
{
    use BuildsTaxFiles;

    private BooksInMemory $books;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxTables();
        $this->switchOn(ExpenseSettings::TO_ODOO);
        $this->books = $this->connect();
        $this->books->settings['accounts'] += ['packaging' => 640, 'other' => 650];
        $this->books->tie($this->scope('SA'), new LocalRef(type: 'supplier', id: '1'), new RemoteRef(model: 'res.partner', id: 501));
    }

    protected function scope(string $country): OdooScope
    {
        $scope = parent::scope($country);

        return new OdooScope(id: $scope->id, installation: $scope->installation, accountId: 1, database: 'books', companyId: $scope->companyId, legalEntityId: $country === 'SA' ? self::COMPANY : 2, storefrontCountry: $country);
    }

    public function test_a_company_that_did_not_open_it_sends_as_before_and_keeps_no_decision(): void
    {
        $expense = $this->sent();

        $this->assertSame(SendingState::Sent, $expense->sending_state);
        $this->assertSame(0, OdooTaxDecision::query()->count());
    }

    public function test_deciding_alone_keeps_the_answers_and_holds_nothing(): void
    {
        $this->taxesAreOn();
        $this->assertSame(SendingState::Sent, $this->sent()->sending_state);
        $this->assertSame('not_decided', OdooTaxDecision::query()->value('treatment')->value);
    }

    public function test_what_is_not_decided_is_held_and_never_sent_without_a_tax(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::HOLD);
        $this->assertHeld('expense_odoo_tax_never_asked', $this->sent());

        $this->taxesAreOn();
        $this->assertHeld('expense_odoo_tax_not_decided', $this->sent(['document_number' => 'R-78', 'net' => '51']));
        $this->assertHeld('expense_odoo_tax_goods_or_service', $this->sent(['document_number' => 'R-79', 'net' => '52', 'category' => 'other']));
        $this->assertHeld('expense_odoo_tax_of_a_credit_note', $this->sent(['document_number' => 'R-80', 'net' => '53', 'document_type' => 'credit_note']));
        $this->assertSame([], $this->books->records['account.move']);
    }

    public function test_a_service_waits_for_the_country_of_its_supplier_and_is_decided_with_it(): void
    {
        $this->taxesAreDecided();
        $waits = $this->sent(['category' => 'rent', 'supplier_id' => 1]);
        $this->assertHeld('expense_odoo_tax_not_decided', $waits);
        $this->assertContains('party_country_missing', OdooTaxDecision::query()->standing()->pluck('missing')->all());
        $this->assertStringContainsString(TaxWords::say('tax_gap_party_country_missing'), (string) $waits->moments()->where('what', 'held_back')->first()->said());

        $this->theSupplierIsIn('SA');
        $expense = $this->sent(['category' => 'rent', 'supplier_id' => 1, 'document_number' => 'R-78', 'net' => '200', 'tax_recoverable' => '40']);
        $this->assertSame([SendingState::Sent, null], [$expense->sending_state, $expense->sending_reason]);
        $this->assertSame([[6, 0, [9]]], reset($this->books->records['account.move'])['invoice_line_ids'][0][2]['tax_ids']);
    }

    public function test_a_service_from_abroad_waits_for_the_tax_withheld_from_its_supplier(): void
    {
        $this->taxesAreDecided();
        $this->theSupplierIsIn('YY');
        $this->assertHeld('expense_odoo_tax_not_decided', $this->sent(['category' => 'rent', 'supplier_id' => 1]));
        $this->assertNotContains('party_country_missing', OdooTaxDecision::query()->standing()->pluck('missing')->all());
    }

    public function test_every_line_goes_with_its_tax_and_its_part_of_the_discount(): void
    {
        $this->taxesAreDecided();
        $expense = $this->sent(['net' => '100', 'discount' => '10', 'tax_recoverable' => '18', 'lines' => [
            ['description' => 'Office', 'quantity' => '2', 'unit_price' => '33.33'], ['description' => 'Cellar', 'quantity' => '1', 'unit_price' => '33.34'],
        ]]);

        $this->assertSame([SendingState::Sent, null], [$expense->sending_state, $expense->sending_reason]);
        $lines = array_column(reset($this->books->records['account.move'])['invoice_line_ids'], 2);
        $this->assertSame([['59.99', [[6, 0, [9]]]], ['30.01', [[6, 0, [9]]]]], array_map(static fn (array $line): array => [$line['price_unit'], $line['tax_ids']], $lines));
        $this->assertMoney('18', (string) OdooTaxDecision::query()->sum('tax'));
        $this->assertSame(2, OdooTaxDecision::query()->standing()->count());
    }

    public function test_a_tax_inside_the_price_there_is_sent_inside_the_price(): void
    {
        $this->taxesAreDecided(isInsideThePrice: true);
        $decided = app(ExpenseInOdoo::class)->documentFor($this->scope('SA'), $this->approved())->values();

        $this->assertSame('120.00', $decided['invoice_line_ids'][0][2]['price_unit']);
    }

    public function test_a_paper_with_another_tax_than_the_rules_come_to_waits_for_a_person(): void
    {
        $this->taxesAreDecided();

        $this->assertHeld('expense_odoo_tax_is_another', $this->sent(['tax_recoverable' => '15']));
        $this->assertHeld('expense_odoo_tax_is_another', $this->sent(['document_number' => 'R-78', 'tax_recoverable' => '10', 'tax_not_recoverable' => '10']));
    }

    public function test_an_edit_sets_the_decisions_of_the_lines_it_removed_aside(): void
    {
        $this->taxesAreDecided();
        $expense = $this->approved(['lines' => [['description' => 'Office', 'quantity' => '1', 'unit_price' => '60'], ['description' => 'Cellar', 'quantity' => '1', 'unit_price' => '40']]]);
        app(ExpenseInOdoo::class)->documentFor($this->scope('SA'), $expense);
        $expense->lines()->delete();
        $expense->forceFill(['version' => $expense->version + 1])->save();
        app(ExpenseInOdoo::class)->documentFor($this->scope('SA'), $expense->refresh()->load('lines'));

        $this->assertSame([3, ['']], [OdooTaxDecision::query()->count(), OdooTaxDecision::query()->standing()->pluck('ref_line')->all()]);
    }

    public function test_a_bill_of_a_closed_period_is_not_posted_into_another_month(): void
    {
        $expense = $this->sent();
        $this->books->records['res.company'] = [11 => ['fiscalyear_lock_date' => '2027-12-31', 'tax_lock_date' => false, 'purchase_lock_date' => false, 'hard_lock_date' => false]];
        $this->assertPostingIsHeld($expense);

        $this->books->records['res.company'][11]['fiscalyear_lock_date'] = '2026-12-31';
        $id = array_key_first($this->books->records['account.move']);
        $day = $this->books->records['account.move'][$id]['date'];
        $this->books->records['account.move'][$id]['date'] = '2028-01-31';
        $this->assertPostingIsHeld($expense);

        $this->books->records['account.move'][$id]['date'] = $day;
        $this->enterIntoTheBooks($expense);
        $this->assertSame('posted', $this->books->records['account.move'][$id]['state']);
    }

    private function assertPostingIsHeld(ShopExpense $expense): void
    {
        $this->enterIntoTheBooks($expense);
        $this->assertSame(PostingState::NotPosted, $expense->refresh()->posting_state);
        $this->assertSame('draft', reset($this->books->records['account.move'])['state']);
        $this->assertStringContainsString($expense->issued_on->toDateString(), (string) $expense->moments()->where('what', 'held_back')->first()->said());
    }

    private function enterIntoTheBooks(ShopExpense $expense): void
    {
        $this->books->events = [];
        app(ExpenseSending::class)->post($expense->refresh(), $this->admin(self::DIRECTOR));
        $this->books->handle(app(TellsExpenses::class));
    }

    private function assertHeld(string $reason, ShopExpense $expense): void
    {
        $this->assertSame([SendingState::Held, $reason], [$expense->sending_state, $expense->sending_reason]);
    }

    /** @param array<string, mixed> $other */
    private function sent(array $other = []): ShopExpense
    {
        $expense = $this->approved($other);
        $this->books->events = [];
        app(ExpenseSending::class)->send($expense, $this->admin(self::MANAGER));
        $this->books->handle(app(TellsExpenses::class));

        return $expense->refresh();
    }

    private function theSupplierIsIn(string $country): void
    {
        OdooTaxPartySeat::query()->create(['party' => OdooTaxPartySeat::SUPPLIER, 'party_id' => 1, 'country' => $country, 'written_by' => 1]);
    }

    private function taxesAreDecided(bool $isInsideThePrice = false): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::HOLD);
        app(TaxPolicies::class)->save(legalEntityId: self::COMPANY, answers: ['side' => TaxPolicies::SHOP]);
        $this->registeredFor(['country' => 'SA', 'currency' => 'SAR']);
        $rule = $this->taxRule(['country' => 'SA', 'direction' => 'purchase', 'rate' => '20', 'deductible_percent' => '100']);
        OdooTaxTie::query()->create(['scope_id' => 1, 'legal_entity_id' => self::COMPANY, 'rule_id' => $rule->id, 'odoo_company_id' => 11, 'odoo_tax_id' => 9, 'last_read' => ['price_include' => $isInsideThePrice], 'differences' => [], 'confirmed_at' => now(), 'confirmed_by' => 1]);
    }

    /** Goods: for a service whose seller is not known to be of the same country the tax part asks for the withheld tax as well. */
    protected function typed(array $other = []): array
    {
        return parent::typed($other + ['category' => 'packaging']);
    }
}
