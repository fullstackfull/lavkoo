<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentState;
use App\Models\OdooDocument;
use App\Models\Order;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\TaxFromTheDesk;
use App\Services\Odoo\Taxes\Sources\OrderTaxes;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Ties\OdooTaxBook;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxFiles;
use Tests\Support\StandsDocumentsOnTheLab;
use Tests\TestCase;

class TheTaxOfAnInvoiceIsTheOneThatWasDecidedTest extends TestCase
{
    use BuildsTaxFiles, StandsDocumentsOnTheLab {
        StandsDocumentsOnTheLab::assertMoney insteadof BuildsTaxFiles;
    }

    /** @return array<string, array{0: string, 1: string}> a company of 19 rounds by document as it is installed, the releases before it by line */
    public static function releases(): array
    {
        return ['19.0' => ['19.0', 'document'], '18.0' => ['18.0', 'line'], '17.0' => ['17.0', 'line']];
    }

    #[DataProvider('releases')]
    public function test_it_waits_until_the_tax_is_decided_and_tied_and_then_carries_it(string $release, string $rounding): void
    {
        $this->standOnTheLab($release);
        $this->buildTaxTables();
        $this->app->bind(SaysTheTaxOfALine::class, TaxFromTheDesk::class);
        $this->open(DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE);
        $this->sold(lines: [['product_id' => 9, 'price' => 100, 'tax' => 10]], as: [
            'customer_id' => 6, 'order_amount' => 110, 'total_tax_amount' => 10, 'created_at' => '2026-07-10 09:00:00', 'updated_at' => '2026-07-10 09:00:00',
        ]);

        $this->mock(OrderTaxes::class)->shouldReceive('decide')->once()->withArgs(static fn (Order $order): bool => $order->id === 100 && $order->details->count() === 1)->andReturn(collect());
        $this->assertWaitsFor('tax_never_asked');
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE);
        $this->registeredFor();
        $rule = $this->taxRule(['rounding' => $rounding]);
        app(TaxDesk::class)->ask([$this->line(['id' => '100', 'number' => '1000', 'amount' => '100', 'priceIncludesTax' => false, 'chargedTax' => '10', 'currency' => 'SAR'])]);
        $this->assertWaitsFor('tax_side_not_chosen');
        app(TaxPolicies::class)->save(legalEntityId: self::COMPANY, answers: ['side' => TaxPolicies::SHOP]);
        $this->assertWaitsFor("tax_not_tied:{$rule->code}");

        $tie = app(OdooTaxBook::class)->tie(scope: $this->scope, rule: $rule, taxId: $this->lab['taxes']['north.sale.excluded'], positionId: null, by: 1);
        $this->assertSame([], $tie->differences);
        $this->tell();

        $invoice = OdooDocument::query()->sole();
        $this->assertSame([DocumentState::Posted, null], [$invoice->state, $invoice->reason]);
        $this->assertMoney('110', $invoice->amount_total);
        $this->assertMoney('10', $invoice->amount_tax);
    }

    private function assertWaitsFor(string $about): void
    {
        $this->tell();
        $invoice = OdooDocument::query()->sole();
        $this->assertSame([DocumentState::Waiting, DocumentWaits::TAX_NOT_DECIDED, $about], [$invoice->state, $invoice->reason, $invoice->reason_about]);
        $this->assertSame([], $this->sent());
    }
}
