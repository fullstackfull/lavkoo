<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\TaxDirection;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooScopeRow;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxPartySeat;
use App\Models\OdooTaxTie;
use App\Models\OperationalCostInvoice;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\DirectSupply\SupplierBills;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\TaxSwitches;
use Tests\Support\BuildsTaxFiles;

/** The tax of a supplier's bill is decided by the rules of the company, line by line. What nobody decided holds the bill, and is never a tax of nothing. */
class TheTaxRulesOfASupplierBillTest extends PurchasesInOdooTestCase
{
    use BuildsTaxFiles;

    private const TAX = 71;
    private const TAX_SET_BY_HAND = 72;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxTables();
        $this->runLegalEntityMigrations();
        $this->registerEntity('XX');
        $this->scope = $this->ofTheCompany();
        $this->supplier = $this->supplier();
        $this->tied('supplier', $this->supplier->id, 'res.partner');
        foreach ([self::TAX => 10, self::TAX_SET_BY_HAND => 10] as $id => $rate) {
            $this->odoo->put('account.tax', ['amount' => $rate], $id);
        }
        $this->policy(OdooDomain::Purchasing, ['purchase_tax' => self::TAX_SET_BY_HAND]);
    }

    private function ofTheCompany(): OdooScope
    {
        OdooScopeRow::query()->whereKey($this->scope->id)->update(['legal_entity_id' => self::COMPANY]);

        return new OdooScope(...['legalEntityId' => self::COMPANY] + get_object_vars($this->scope));
    }

    /** 100 and a tax beside it, approved, and the tax of it decided to be no cost. */
    private function billed(string $tax = '10', string $number = 'B-1', array $with = [], string $kind = 'goods'): OperationalCostInvoice
    {
        $bill = $this->bill($this->supplier, [['kind' => $kind, 'quantity' => 1, 'unit_price' => 100, 'tax_amount' => $tax]], $number, $with + ['legal_entity_id' => self::COMPANY, 'tax_state' => SupplierBills::TAX_NOT_A_COST]);
        app(SupplierBills::class)->approve($bill, adminId: 1);

        return $bill->fresh();
    }

    private function tiedRule(array $read = ['price_include' => false]): void
    {
        $this->registeredFor();
        $rule = $this->taxRule(['direction' => TaxDirection::Purchase->value, 'deductible_percent' => '100']);
        app(TaxPolicies::class)->save(legalEntityId: self::COMPANY, answers: ['side' => TaxPolicies::SHOP]);
        OdooTaxTie::query()->create(['legal_entity_id' => self::COMPANY, 'scope_id' => $this->scope->id, 'rule_id' => $rule->id, 'odoo_company_id' => 1, 'odoo_tax_id' => self::TAX, 'odoo_fiscal_position_id' => 5, 'confirmed_at' => now(), 'confirmed_by' => 1, 'differences' => [], 'last_read' => $read]);
    }

    /** @return list<int> the taxes the first line of the last document carries there */
    private function taxesThere(): array
    {
        $moves = $this->there('account.move');

        return end($moves)['invoice_line_ids'][0][2]['tax_ids'][0][2];
    }

    public function test_switched_off_the_tax_a_person_set_goes_with_the_bill_and_nothing_is_decided(): void
    {
        $this->assertSame([OdooEvent::TOLD, null], $this->work($this->billed()));

        $this->assertSame([[self::TAX_SET_BY_HAND], 0], [$this->taxesThere(), OdooTaxDecision::query()->count()]);
        $this->assertArrayNotHasKey('fiscal_position_id', $this->there('account.move')[0]);
    }

    public function test_deciding_alone_keeps_the_answer_and_changes_no_document(): void
    {
        $this->taxesAreOn();
        $bill = $this->billed();
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));

        $row = OdooTaxDecision::query()->sole();
        $this->assertSame(['supplier_bill', (string) $bill->id, 'purchase', 'not_decided', null], [$row->ref_type, $row->ref_id, $row->direction->value, $row->treatment->value, $row->tax]);
        $this->assertSame([self::TAX_SET_BY_HAND], $this->taxesThere());
    }

    public function test_an_undecided_tax_holds_this_bill_until_the_rule_is_there(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::HOLD);
        $bill = $this->billed();
        $held = $this->work($bill);
        $this->assertSame([OdooEvent::HELD, []], [$held[0], $this->there('account.move')]);
        $this->assertSame(OdooTaxDecision::query()->sole()->missing, $held[1]);

        $this->tiedRule();
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));
        $this->assertSame([self::TAX], $this->taxesThere());
        $this->assertSame([5, 110.0], [$this->there('account.move')[0]['fiscal_position_id'], $this->there('account.move')[0]['amount_total']]);
        $this->assertMoney('10', OdooTaxDecision::query()->sole()->tax);
    }

    public function test_a_fee_waits_for_the_country_of_the_supplier_and_is_decided_with_it(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::HOLD);
        $this->tiedRule();
        $bill = $this->billed(kind: 'fee');
        $this->assertSame([OdooEvent::HELD, 'party_country_missing'], $this->work($bill));
        $this->assertSame([], $this->there('account.move'));

        $seat = OdooTaxPartySeat::query()->create(['party' => OdooTaxPartySeat::SUPPLIER, 'party_id' => $this->supplier->id, 'country' => 'YY', 'written_by' => 1]);
        $abroad = $this->work($bill);
        $this->assertSame(OdooEvent::HELD, $abroad[0], 'what is withheld from a supplier abroad is not decided');
        $this->assertNotSame('party_country_missing', $abroad[1]);

        $seat->update(['country' => 'XX']);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));
        $this->assertSame([self::TAX], $this->taxesThere());
    }

    public function test_holding_without_deciding_lets_no_bill_through(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::HOLD);

        $this->assertSame([OdooEvent::HELD, 'tax_never_asked'], $this->work($this->billed()));
    }

    public function test_a_supplier_who_charged_another_tax_than_the_rules_come_to_waits_for_a_person(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::HOLD);
        $this->tiedRule();

        $this->assertSame([OdooEvent::HELD, 'tax_total_is_not_what_was_charged'], $this->work($this->billed(tax: '9')));
        $this->assertSame([OdooEvent::HELD, 'tax_total_is_not_what_was_charged'], $this->work($this->billed(tax: '0', number: 'B-2')));
        $this->assertSame([], $this->there('account.move'));
    }

    public function test_a_tax_odoo_expects_inside_the_price_is_not_written_beside_it(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::HOLD);
        $this->tiedRule(read: ['price_include' => true]);

        $this->assertSame([OdooEvent::HELD, 'purchase_tax_is_inside_the_price_there'], $this->work($this->billed()));
    }

    public function test_a_credit_note_takes_the_tax_of_the_bill_it_corrects_back(): void
    {
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE, TaxSwitches::HOLD);
        $this->tiedRule();
        $bill = $this->billed();
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));
        $note = function (string $number, string $tax) use ($bill): OperationalCostInvoice {
            $note = $this->bill($this->supplier, [['quantity' => 1, 'unit_price' => 20, 'tax_amount' => $tax]], $number, ['kind' => 'credit_note', 'corrects_invoice_id' => $bill->id, 'tax_state' => SupplierBills::TAX_NOT_A_COST]);
            app(SupplierBills::class)->approve($note, adminId: 1);

            return $note->fresh();
        };

        $this->assertSame([OdooEvent::TOLD, null], $this->work($note('CN-1', '2')));
        $this->assertSame([self::TAX], $this->taxesThere());
        $this->assertSame([OdooEvent::HELD, 'tax_total_is_not_what_was_charged'], $this->work($note('CN-2', '1')));
        $this->assertSame(2, count($this->there('account.move')));
        $this->assertSame(3, SupplierBill::query()->count());
    }
}
