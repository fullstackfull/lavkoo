<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Models\OperationalCostInvoice;
use App\Models\OperationalCostInvoiceItem;
use App\Models\SupplierBill;
use App\Models\SupplierBillShare;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\Support\ShopNews;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\OperationalCosts\Support\Money;

/**
 * An approved bill or credit note of a supplier, written to Odoo as a draft there. Posting it is an operation of its own that a person approves.
 *
 * It is looked for by the supplier's own number first, so one that somebody typed in over there is tied and not written a second time. Odoo itself only warns about such a pair.
 */
class WriteTheBillInOdoo implements TellsOdoo
{
    public function __construct(
        private readonly PlacesInOdoo $places,
        private readonly LinkBook $links,
        private readonly TaxesOfABill $taxes,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Purchasing;
    }

    public function hears(): array
    {
        return [ShopNews::BILL_APPROVED];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $bill = SupplierBill::query()->with('invoice.items')->where('invoice_id', (int) $event->of->id)->first();
        if ($bill === null || $bill->invoice->status !== OperationalCostInvoice::STATUS_APPROVED) {
            return;
        }
        if ($bill->legal_entity_id !== $scope->legalEntityId) {
            throw new OdooStoppedHere('bill_of_another_company');
        }
        $local = new LocalRef(type: 'supplier_bill', id: (string) $bill->invoice_id, version: '1');
        yield $this->write($scope, $bill, $local);

        if ($this->places->isSet($scope, OdooDomain::Purchasing, 'post_bills')) {
            $draft = $this->places->document($scope, $this->links->remoteOf($scope, $local, 'account.move') ?? throw new OdooStoppedHere('bill_not_found_after_it_was_written'));
            if (!RemoteValue::same(Money::of($bill->invoice->total)->abs(), $draft->values['amount_total'] ?? null)) {
                throw new OdooStoppedHere('bill_changed_there');
            }
            yield PurchaseWrite::toTheDocument(name: PurchaseWrite::POST_BILL, of: $local, on: $draft, leaves: 'posted');
        }
    }

    private function write(OdooScope $scope, SupplierBill $bill, LocalRef $local): PurchaseWrite
    {
        $invoice = $bill->invoice;
        $isCredit = $bill->kind === SupplierBills::CREDIT_NOTE;
        $supplier = $this->places->supplier($scope, $bill->supplier_id);
        $currency = $this->places->currency($scope, $invoice->currency);
        $moveType = $isCredit ? 'in_refund' : 'in_invoice';
        $corrected = $bill->corrects_invoice_id === null ? null
            : ($this->links->remoteOf($scope, new LocalRef(type: 'supplier_bill', id: (string) $bill->corrects_invoice_id), 'account.move') ?? throw new OdooStoppedHere('corrected_bill_not_there_yet'));
        $taxes = $this->taxes($scope, $bill);

        return new PurchaseWrite(
            name: PurchaseWrite::WRITE_BILL,
            of: $local,
            values: array_filter([
                'move_type' => $moveType, 'partner_id' => $supplier, 'company_id' => $scope->companyId, 'currency_id' => $currency, 'ref' => $invoice->invoice_number,
                'journal_id' => (int) $this->places->required($scope, OdooDomain::Purchasing, 'purchase_journal'), 'invoice_date' => $invoice->invoice_date->toDateString(),
                'invoice_date_due' => $bill->due_on?->toDateString(), 'invoice_origin' => $this->places->reference($scope, $local), 'reversed_entry_id' => $corrected?->id, 'fiscal_position_id' => $taxes['position'],
                'invoice_line_ids' => $invoice->items->flatMap(fn (OperationalCostInvoiceItem $item): array => $this->lines($scope, $item, $taxes['lines'][(string) $item->id]))->map(static fn (array $line): array => [0, 0, $line])->all(),
            ], static fn (mixed $value): bool => $value !== null),
            foundBy: [['move_type', '=', $moveType], ['partner_id', '=', $supplier], ['company_id', '=', $scope->companyId], ['ref', 'in', $this->spellings($invoice->invoice_number)], ['state', '!=', 'cancel']],
            same: ['move_type' => $moveType, 'partner_id' => $supplier, 'company_id' => $scope->companyId, 'currency_id' => $currency, 'ref' => $invoice->invoice_number, 'amount_total' => Money::of($invoice->total)->abs()],
        );
    }

    /** A person over there may have typed the number of the supplier in other letters. @return list<string> */
    private function spellings(string $number): array
    {
        return array_values(array_unique([$number, mb_strtoupper($number), mb_strtolower($number)]));
    }

    /**
     * A line for each part of a line of the bill, on the purchase order it is for, and one for what nobody divided yet: together exactly the line of the bill, in its quantity
     * and its amount. Where the units do not go into the amount without a rest, the amount is written as one, because the money has to be right to the last place.
     *
     * @param list<int> $taxes
     * @return list<array<string, mixed>>
     */
    private function lines(OdooScope $scope, OperationalCostInvoiceItem $item, array $taxes): array
    {
        $left = ['quantity' => Money::of($item->quantity ?? 1), 'amount' => Money::of($item->amount)->abs()];
        $lines = [];
        foreach (SupplierBillShare::query()->where('invoice_item_id', $item->id)->where('counts', true)->with('line')->orderBy('id')->get() as $share) {
            $amount = Money::of($share->amount)->abs();
            $quantity = Money::of($share->quantity)->abs();
            $asked = $share->kind === SupplierBills::GOODS ? $this->places->purchaseLine($scope, $share->line->direct_order_id, $share->line->id) : null;
            $lines[] = $this->line($item, $quantity, $amount, $taxes)
                + ($share->kind === SupplierBills::GOODS ? ['product_id' => $this->places->product($scope, $share->line->product_id)] : [])
                + ($asked === null ? [] : ['purchase_line_id' => $asked->id]);
            $left = ['quantity' => $left['quantity']->minus($quantity), 'amount' => $left['amount']->minus($amount)];
        }
        if (!$left['amount']->isZero() || $lines === []) {
            $lines[] = $this->line($item, $left['quantity'], $left['amount'], $taxes);
        }

        return $lines;
    }

    /** @param list<int> $taxes @return array<string, mixed> */
    private function line(OperationalCostInvoiceItem $item, Money $quantity, Money $amount, array $taxes): array
    {
        $price = $quantity->isPositive() ? $amount->dividedBy($quantity) : $amount;
        $isWhole = $quantity->isPositive() && $price->times($quantity)->equals($amount);

        return [
            'name' => $item->description ?: ($item->sku ?: $item->cost_component), 'quantity' => (string) ($isWhole ? $quantity : Money::of(1)), 'price_unit' => (string) ($isWhole ? $price : $amount),
            'tax_ids' => [[6, 0, $taxes]],
        ];
    }

    /** @return array{position: int|null, lines: array<string, list<int>>} by line of the bill */
    private function taxes(OdooScope $scope, SupplierBill $bill): array
    {
        $items = $bill->invoice->items;
        $isFreeOfTax = static fn (OperationalCostInvoiceItem $item): bool => Money::ofNullable($item->tax_amount)?->isZero() ?? false;
        // No tax written on a bill is a question, not a tax of nothing: the person who decides about the bill answers it.
        if ($bill->tax_state === SupplierBills::TAX_UNDECIDED && !$items->every($isFreeOfTax)) {
            throw new OdooStoppedHere('tax_undecided');
        }

        return $this->taxes->of($scope, $bill) ?? ['position' => null, 'lines' => $items->mapWithKeys(fn (OperationalCostInvoiceItem $item): array => [
            (string) $item->id => $item->tax_amount === null || $isFreeOfTax($item) ? [] : [(int) $this->places->required($scope, OdooDomain::Purchasing, 'purchase_tax')],
        ])->all()];
    }
}
