<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxTreatment;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxPartySeat;
use App\Models\OperationalCostInvoiceItem;
use App\Models\SupplierBill;
use App\Models\SupplierBillShare;
use App\Services\DirectSupply\SupplierBills;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\Sources\GoodsClasses;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Ties\TaxesOfADocument;
use App\Services\Odoo\Taxes\Who\PartySeats;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;

/**
 * Asks the tax rules of the company about every line of a supplier's bill. What the supplier charged stays on the bill as they wrote it; where the rules come to another
 * tax, or to none that is decided, the bill waits. Until the company lets its documents wait, the one tax a person set for purchases is used as before.
 */
class TaxesOfABill
{
    private const TYPE = 'supplier_bill';

    private const SUBJECTS = ['shipping' => TaxQuestion::SHIPPING, 'fee' => TaxQuestion::FEE];

    public function __construct(
        private readonly TaxDesk $desk,
        private readonly TaxSwitches $switches,
        private readonly TaxesOfADocument $taxes,
        private readonly GoodsClasses $classes,
        private readonly StorefrontCurrency $currencies,
        private readonly PartySeats $seats,
    ) {
    }

    /** @return array{position: int|null, lines: array<string, list<int>>}|null the taxes of Odoo by line of the bill; null while the company does not let documents wait for its rules */
    public function of(OdooScope $scope, SupplierBill $bill): ?array
    {
        if ($this->switches->isOn(TaxSwitches::DECIDE, $bill->legal_entity_id)) {
            $bill->kind === SupplierBills::CREDIT_NOTE ? $this->giveBack($bill) : $this->desk->ask($this->questionsOf($bill));
        }
        if (!$this->switches->isOn(TaxSwitches::HOLD, $bill->legal_entity_id)) {
            return null;
        }
        $document = $this->taxes->of($scope, self::TYPE, (string) $bill->invoice_id);
        $because = $document['held'] ?? $this->whyItCannotBeWritten($bill, $document['lines']);
        if ($because !== null) {
            throw new OdooStoppedHere($because);
        }

        return ['position' => $document['position'], 'lines' => array_map(static fn (array $line): array => $line['tax_ids'], $document['lines'])];
    }

    /** @param array<string, array{tax_ids: list<int>, net: string, tax: string, includes_tax: bool|null, includes_tax_there: bool|null}> $lines */
    private function whyItCannotBeWritten(SupplierBill $bill, array $lines): ?string
    {
        $isComplete = $bill->invoice->items->every(static fn (OperationalCostInvoiceItem $item): bool => isset($lines[(string) $item->id]));
        $isInsideThePriceThere = collect($lines)->contains(static fn (array $line): bool => $line['includes_tax_there'] === true);

        return match (true) {
            !$isComplete => 'tax_never_asked',
            $isInsideThePriceThere => 'purchase_tax_is_inside_the_price_there',
            $bill->kind === SupplierBills::CREDIT_NOTE && !$this->givesBackWhatTheSupplierDid($bill) => 'tax_total_is_not_what_was_charged',
            default => null,
        };
    }

    private function givesBackWhatTheSupplierDid(SupplierBill $bill): bool
    {
        $rows = OdooTaxDecision::query()->standing()->ofDocument($bill->legal_entity_id, self::TYPE, (string) $bill->invoice_id)->get();
        $decided = Money::sum($rows->reject(static fn (OdooTaxDecision $row): bool => $row->treatment === TaxTreatment::ReverseCharge)->map(static fn (OdooTaxDecision $row): string => (string) ($row->tax ?? '0')));

        return $decided->abs()->equals(Money::of($bill->invoice->tax_total)->abs());
    }

    /** @return list<TaxQuestion> */
    private function questionsOf(SupplierBill $bill): array
    {
        $invoice = $bill->invoice;
        $country = LegalEntity::query()->whereKey($bill->legal_entity_id)->value('country');
        $decimals = $this->currencies->decimalsOf($invoice->currency);
        $from = $this->seats->countryOf(party: OdooTaxPartySeat::SUPPLIER, partyId: $bill->supplier_id);
        $shares = $this->sharesOf($bill);
        $classes = $this->classes->of(legalEntityId: (int) $bill->legal_entity_id, country: (string) $country, productIds: $shares->flatten()->pluck('line.product_id')->filter()->unique()->values()->all());

        return $invoice->items->map(function (OperationalCostInvoiceItem $item) use ($bill, $invoice, $country, $decimals, $shares, $classes, $from): TaxQuestion {
            $parts = $shares->get($item->id, collect());

            return new TaxQuestion(
                of: $this->line($bill, $item->id),
                direction: TaxDirection::Purchase,
                subject: self::SUBJECTS[SupplierBills::kindOf($item->cost_component)] ?? TaxQuestion::GOODS,
                amount: (string) Money::of($item->amount)->abs(),
                legalEntityId: $bill->legal_entity_id,
                country: $country,
                taxDate: $invoice->invoice_date->toDateString(),
                currency: $invoice->currency,
                decimals: $decimals,
                priceIncludesTax: false,
                chargedTax: (string) Money::of($item->tax_amount ?? 0)->abs(),
                quantity: (string) Money::of($item->quantity ?? 1),
                facts: [
                    'from' => $from,
                    'to' => $this->theOne($parts->map(static fn (SupplierBillShare $share): ?string => $share->line->directOrder->storefront_country ?: null)),
                    'goods_class' => $this->theOne($parts->map(static fn (SupplierBillShare $share): ?string => $classes[(int) $share->line->product_id] ?? null)),
                    'role' => 'own_goods',
                ],
                evidence: ['source' => 'supplier_bills', 'company' => 'supplier_bills.legal_entity_id', 'day' => 'the date the supplier wrote on the bill', 'destination' => 'direct_orders.storefront_country', 'origin' => 'the country written for the supplier'],
            );
        })->values()->all();
    }

    /** A credit note is taxed as the line it takes back was. A line that takes back parts of several, or nobody knows of which, is asked about by nobody and the note waits. */
    private function giveBack(SupplierBill $bill): void
    {
        $corrected = $bill->corrects_invoice_id === null ? null : SupplierBill::query()->with('invoice.items')->where('invoice_id', $bill->corrects_invoice_id)->first();
        if ($corrected === null) {
            return;
        }
        $shares = $this->sharesOf($bill);
        $billed = $this->sharesOf($corrected)->flatten();
        foreach ($bill->invoice->items as $item) {
            $parts = $shares->get($item->id, collect());
            $original = $parts->isEmpty() && $corrected->invoice->items->count() === 1
                ? $corrected->invoice->items->first()->id
                : $this->theOne($parts->map(static fn (SupplierBillShare $part): ?int => $billed->first(
                    static fn (SupplierBillShare $share): bool => $share->direct_order_line_id === $part->direct_order_line_id && $share->kind === $part->kind,
                )?->invoice_item_id));
            if ($original !== null) {
                $this->desk->giveBack(
                    legalEntityId: (int) $bill->legal_entity_id,
                    original: $this->line($corrected, $original),
                    correction: $this->line($bill, $item->id),
                    amount: (string) Money::of($item->amount)->abs(),
                    taxDate: $bill->invoice->invoice_date->toDateString(),
                );
            }
        }
    }

    /** @return Collection<int, Collection<int, SupplierBillShare>> by line of the bill */
    private function sharesOf(SupplierBill $bill): Collection
    {
        return SupplierBillShare::query()->where('invoice_id', $bill->invoice_id)->where('counts', true)->with('line.directOrder')->orderBy('id')->get()->groupBy('invoice_item_id');
    }

    /** What every part says alike; null where they differ or one does not know, because a tax is not chosen by the first of several. */
    private function theOne(Collection $said): mixed
    {
        return $said->uniqueStrict()->count() === 1 ? $said->first() : null;
    }

    private function line(SupplierBill $bill, int $itemId): LocalRef
    {
        return new LocalRef(type: self::TYPE, id: (string) $bill->invoice_id, line: (string) $itemId);
    }
}
