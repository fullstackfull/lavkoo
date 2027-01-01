<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\DirectSupply\SupplyRole;
use App\Enums\OperationalCosts\CostComponent;
use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Models\OperationalCostInvoice;
use App\Models\OperationalCostInvoiceItem;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierBillShare;
use App\Models\SupplierClaim;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\OperationalCosts\Invoices\InvoiceResult;
use App\Services\OperationalCosts\Invoices\InvoiceService;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Facades\DB;

/**
 * The bills and credit notes of suppliers for goods that went straight to customers.
 *
 * A bill is an invoice like every other one the shop receives, kept by InvoiceService: the same number twice is one bill. What is added here is whose books it is for and how each of
 * its lines is divided over the lines of the sales it is for. One bill may be for many orders, an order may have many bills, and what is divided never exceeds the line of the bill,
 * the units that were ordered, or (for a credit note) what was billed. A part nobody divided yet is owed to the supplier all the same, and is shown as not divided.
 */
class SupplierBills
{
    public const BILL = 'bill';
    public const CREDIT_NOTE = 'credit_note';

    public const GOODS = 'goods';
    public const SHIPPING = 'shipping';
    public const FEE = 'fee';

    private const COMPONENTS = [self::GOODS => CostComponent::SupplierCost, self::SHIPPING => CostComponent::Shipping, self::FEE => CostComponent::SpecialFee];

    /** What becomes of the tax on a bill is for the person who keeps the books to say, and until they do no cost it touches is final. */
    public const TAX_UNDECIDED = 'undecided';
    public const TAX_NOT_A_COST = 'not_a_cost';
    public const TAX_IS_A_COST = 'is_a_cost';
    public const TAX_STATES = [self::TAX_UNDECIDED, self::TAX_NOT_A_COST, self::TAX_IS_A_COST];

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly DirectBillPosting $posting,
        private readonly AuditLogger $audit,
        private readonly StorefrontCurrency $currencies,
    ) {
    }

    public static function kindOf(string $component): string
    {
        return array_search(CostComponent::tryFrom($component), self::COMPONENTS, true) ?: self::FEE;
    }

    /**
     * Keeps a bill as it was received. It is a draft that costs nothing until a person approves it.
     *
     * @param array<string, mixed> $data supplier_id, invoice_number, invoice_date, currency, [kind, legal_entity_id, due_on, tax_state, corrects_invoice_id, subtotal, tax_total, total, file_path, file_hash, file_name, notes]
     * @param list<array<string, mixed>> $items kind (goods, shipping, fee), quantity, unit_price, [discount, amount, tax_amount, description, sku, external_reference]
     */
    public function receive(array $data, array $items, ?int $adminId, string $source = 'manual'): InvoiceResult
    {
        $supplier = Supplier::query()->ownedBy(null)->find((int) ($data['supplier_id'] ?? 0)) ?? throw new SupplyRefusal('supplier_unknown');
        $kind = ($data['kind'] ?? self::BILL) === self::CREDIT_NOTE ? self::CREDIT_NOTE : self::BILL;
        if ($items === []) {
            throw new SupplyRefusal('bill_has_no_line');
        }
        $corrected = $this->corrected($data, $kind, $supplier);
        $unit = $this->smallestUnitOf((string) ($data['currency'] ?? ''));
        $rows = array_map(fn (array $item): array => $this->item($item, $kind, $unit), $items);
        $net = Money::sum(array_column($rows, 'amount'));
        $tax = Money::sum(array_filter(array_column($rows, 'tax_amount'), static fn (?string $amount): bool => $amount !== null));
        // A total that the supplier wrote and that their lines do not come to is kept as they wrote it, and the invoice is held for a person.
        $sign = $kind === self::CREDIT_NOTE ? -1 : 1;
        $written = Money::ofNullable(blank($data['total'] ?? null) ? null : $data['total'])?->abs()->times($sign);
        if ($written !== null && $written->minus($net->plus($tax))->abs()->compareTo($unit) > 0) {
            throw new SupplyRefusal('bill_does_not_add_up');
        }

        $result = $this->invoices->create([
            'kind' => $kind === self::BILL ? InvoiceService::DIRECT_BILL : InvoiceService::DIRECT_CREDIT_NOTE,
            'party_type' => 'supplier',
            'provider_code' => 'supplier:' . $supplier->id,
            'party_name' => $supplier->name,
            'supplier_id' => $supplier->id,
            'invoice_number' => $data['invoice_number'] ?? '',
            'invoice_date' => $data['invoice_date'] ?? '',
            'currency' => $data['currency'] ?? '',
            'subtotal' => $net->toStorage(),
            'tax_total' => $tax->toStorage(),
            'total' => $net->plus($tax)->toStorage(),
            'file_path' => $data['file_path'] ?? null,
            'file_hash' => $data['file_hash'] ?? null,
            'notes' => $data['notes'] ?? null,
        ], $rows, $adminId, $source);
        if ($result->result !== InvoiceResult::DUPLICATE) {
            SupplierBill::query()->firstOrCreate(['invoice_id' => $result->invoice->id], [
                'supplier_id' => $supplier->id,
                'legal_entity_id' => ((int) ($data['legal_entity_id'] ?? 0)) ?: $corrected?->legal_entity_id,
                'kind' => $kind,
                'corrects_invoice_id' => $corrected?->invoice_id,
                'due_on' => ($data['due_on'] ?? null) ?: null,
                'tax_state' => in_array($data['tax_state'] ?? '', self::TAX_STATES, true) ? $data['tax_state'] : self::TAX_UNDECIDED,
                'file_name' => $data['file_name'] ?? null,
            ]);
        }

        return $result;
    }

    /**
     * Says for which lines of which sales a line of the bill is. What was said before for the same line of a sale is replaced while the bill is a draft; on an approved bill parts are only added.
     *
     * @param list<array{line_id: int|string, quantity?: string|null, amount?: string|null, tax_amount?: string|null, claim_id?: int|string|null}> $parts
     */
    public function divide(OperationalCostInvoiceItem $item, array $parts, ?int $adminId): void
    {
        DB::transaction(function () use ($item, $parts, $adminId): void {
            $invoice = OperationalCostInvoice::query()->lockForUpdate()->findOrFail($item->invoice_id);
            $bill = SupplierBill::query()->where('invoice_id', $invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status === OperationalCostInvoice::STATUS_VOID) {
                throw new SupplyRefusal('bill_is_void');
            }
            $isApproved = $invoice->status === OperationalCostInvoice::STATUS_APPROVED;
            $sign = $bill->kind === self::CREDIT_NOTE ? -1 : 1;
            $kind = self::kindOf($item->cost_component);
            foreach ($parts as $part) {
                $line = DirectOrderLine::query()->lockForUpdate()->find((int) $part['line_id']) ?? throw new SupplyRefusal('line_unknown');
                $this->claimTheBooks($bill, $line->directOrder);
                $quantity = Money::of($part['quantity'] ?? 0)->abs()->times($sign);
                $amount = Money::ofNullable(blank($part['amount'] ?? null) ? null : $part['amount'])?->abs()->times($sign) ?? $this->amountOf($item, $quantity);
                $values = [
                    'invoice_id' => $invoice->id,
                    'claim_id' => $this->claimOf($bill, $line, $part['claim_id'] ?? null),
                    'kind' => $kind,
                    'quantity' => $quantity->toStorage(),
                    'amount' => $amount->toStorage(),
                    'tax_amount' => (Money::ofNullable(blank($part['tax_amount'] ?? null) ? null : $part['tax_amount'])?->abs()->times($sign) ?? $this->taxOf($item, $amount))?->toStorage(),
                    'currency' => $invoice->currency,
                    'created_by' => $adminId,
                ];
                $kept = SupplierBillShare::query()->where('invoice_item_id', $item->id)->where('direct_order_line_id', $line->id)->first();
                if ($kept?->counts) {
                    throw new SupplyRefusal('part_is_booked');
                }
                SupplierBillShare::query()->updateOrCreate(['invoice_item_id' => $item->id, 'direct_order_line_id' => $line->id], $values);
            }
            $this->mustFitTheBill($item);
            $this->posting->mustFitTheOrders($invoice);
            if ($isApproved) {
                $this->posting->post($invoice);
            }
            $this->audit->record(action: 'direct_supply.bill_divided', subject: $invoice, context: ['invoice_id' => $invoice->id, 'item_id' => $item->id, 'parts' => count($parts), 'by' => $adminId]);
        }, attempts: 3);
    }

    /**
     * Divides one line of a bill over lines by what their goods cost, to the last unit of the currency's smallest part.
     *
     * @param list<int> $lineIds
     */
    public function divideByCost(OperationalCostInvoiceItem $item, array $lineIds, ?int $adminId): void
    {
        $lines = DirectOrderLine::query()->whereIn('id', $lineIds)->orderBy('id')->get();
        if ($lines->isEmpty()) {
            throw new SupplyRefusal('line_unknown');
        }
        $weights = $lines->map(static fn (DirectOrderLine $line): Money => Money::of($line->unit_cost ?? 0)->times($line->quantity))->all();
        $weights = Money::sum($weights)->isZero() ? array_fill(0, count($weights), Money::of(1)) : $weights;
        $amounts = Money::of($item->amount)->abs()->allocate($weights);
        $this->divide($item, $lines->values()->map(static fn (DirectOrderLine $line, int $index): array => ['line_id' => $line->id, 'amount' => $amounts[$index]->toStorage()])->all(), $adminId);
    }

    /** Ties every goods line that names a request (ours or the supplier's number) and an article to the one line it can mean. What could mean two lines is left for a person. */
    public function divideByReference(OperationalCostInvoice $invoice, ?int $adminId): int
    {
        $bill = SupplierBill::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $divided = 0;
        foreach ($invoice->items()->whereNotNull('external_reference')->whereNotNull('sku')->get() as $item) {
            if (self::kindOf($item->cost_component) !== self::GOODS || SupplierBillShare::query()->where('invoice_item_id', $item->id)->exists()) {
                continue;
            }
            $lines = DirectOrderLine::query()->where('sku', $item->sku)->whereHas('directOrder', static fn ($order) => $order->where('supplier_id', $bill->supplier_id)
                ->where(static fn ($named) => $named->where('reference', $item->external_reference)->orWhere('supplier_order_number', $item->external_reference)))->limit(2)->get();
            if ($lines->count() !== 1) {
                continue;
            }
            try {
                $this->divide($item, [['line_id' => $lines->first()->id, 'quantity' => $item->quantity, 'amount' => $item->amount, 'tax_amount' => $item->tax_amount]], $adminId);
                $divided++;
            } catch (SupplyRefusal) {
                // It names a line that cannot take it (another company, more units than were ordered): the part stays undivided, and the page of the bill shows it.
                continue;
            }
        }

        return $divided;
    }

    public function approve(OperationalCostInvoice $invoice, ?int $adminId): int
    {
        return $this->invoices->approve($invoice, $adminId);
    }

    public function decideTax(SupplierBill $bill, string $taxState, ?int $adminId): void
    {
        if (!in_array($taxState, self::TAX_STATES, true)) {
            throw new SupplyRefusal('tax_not_understood');
        }
        DB::transaction(function () use ($bill, $taxState, $adminId): void {
            $before = $bill->tax_state;
            $bill->forceFill(['tax_state' => $taxState])->save();
            $this->posting->refresh(invoiceId: $bill->invoice_id);
            $this->audit->record(action: 'direct_supply.bill_tax_decided', subject: $bill, before: ['tax_state' => $before], after: ['tax_state' => $taxState], context: ['invoice_id' => $bill->invoice_id, 'by' => $adminId]);
        }, attempts: 3);
    }

    /** What of a line of a bill nobody divided yet. */
    public function notDivided(OperationalCostInvoiceItem $item): Money
    {
        return Money::of($item->amount)->minus(Money::sum(SupplierBillShare::query()->where('invoice_item_id', $item->id)->pluck('amount')));
    }

    /** @param array<string, mixed> $data */
    private function corrected(array $data, string $kind, Supplier $supplier): ?SupplierBill
    {
        if ($kind !== self::CREDIT_NOTE || blank($data['corrects_invoice_id'] ?? null)) {
            return null;
        }

        return SupplierBill::query()->where('invoice_id', (int) $data['corrects_invoice_id'])->where('supplier_id', $supplier->id)->where('kind', self::BILL)->first() ?? throw new SupplyRefusal('corrected_bill_unknown');
    }

    /** What a supplier may have rounded: one of the last place their currency has, so a thousandth of a dinar and a hundredth of a riyal. */
    private function smallestUnitOf(string $currency): Money
    {
        return Money::of(1)->dividedBy((string) (10 ** $this->currencies->decimalsOf($currency)));
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function item(array $item, string $kind, Money $unit): array
    {
        $component = self::COMPONENTS[$item['kind'] ?? self::GOODS] ?? throw new SupplyRefusal('bill_line_kind_unknown');
        $sign = $kind === self::CREDIT_NOTE ? -1 : 1;
        $quantity = Money::of(blank($item['quantity'] ?? null) ? 1 : $item['quantity']);
        $discount = Money::of(blank($item['discount'] ?? null) ? 0 : $item['discount']);
        $price = Money::ofNullable(blank($item['unit_price'] ?? null) ? null : $item['unit_price']);
        $amount = Money::ofNullable(blank($item['amount'] ?? null) ? null : $item['amount'])?->abs() ?? $price?->times($quantity)->minus($discount) ?? throw new SupplyRefusal('bill_line_without_amount');
        if (!$quantity->isPositive() || $discount->isNegative() || $amount->isNegative()) {
            throw new SupplyRefusal('figure_negative');
        }
        if ($price !== null && $price->times($quantity)->minus($discount)->minus($amount)->abs()->compareTo($unit) > 0) {
            throw new SupplyRefusal('bill_line_does_not_add_up');
        }
        $tax = Money::ofNullable(blank($item['tax_amount'] ?? null) ? null : $item['tax_amount'])?->abs()->times($sign);

        return [
            'cost_component' => $component->value,
            'description' => $item['description'] ?? null,
            'quantity' => $quantity->toStorage(),
            'unit_price' => $price?->toStorage(),
            'amount' => $amount->times($sign)->toStorage(),
            'tax_amount' => $tax?->toStorage(),
            'sku' => ($item['sku'] ?? null) ?: null,
            'external_reference' => ($item['external_reference'] ?? null) ?: null,
            'raw' => $discount->isZero() ? null : ['discount' => $discount->toStorage()],
        ];
    }

    /** One bill is for the books of one company, and only for goods that were bought from its own supplier. */
    private function claimTheBooks(SupplierBill $bill, DirectOrder $order): void
    {
        if ($order->supplier_id !== $bill->supplier_id) {
            throw new SupplyRefusal('line_of_another_supplier');
        }
        if ($order->role !== SupplyRole::BuysAndSells->value) {
            throw new SupplyRefusal('goods_were_only_mediated');
        }
        if ($order->state !== DirectOrderState::CalledOff->value && DirectOrderState::from($order->state)->isBeforeTheRequest()) {
            throw new SupplyRefusal('not_at_this_stage');
        }
        $isFirst = !SupplierBillShare::query()->where('invoice_id', $bill->invoice_id)->exists();
        if ($bill->legal_entity_id === null && $isFirst) {
            $bill->forceFill(['legal_entity_id' => $order->legal_entity_id])->save();
        }
        if ($bill->legal_entity_id !== $order->legal_entity_id) {
            throw new SupplyRefusal('line_of_another_company');
        }
    }

    private function claimOf(SupplierBill $bill, DirectOrderLine $line, int|string|null $claimId): ?int
    {
        if ($bill->kind !== self::CREDIT_NOTE) {
            return null;
        }
        $open = SupplierClaim::query()->where('direct_order_line_id', $line->id)->whereIn('state', SupplierClaims::STILL_OPEN);
        if (!blank($claimId)) {
            return $open->whereKey((int) $claimId)->value('id') ?? throw new SupplyRefusal('claim_is_closed');
        }

        // One open claim on the line is the one the note answers; where there are two, the person who divides says which.
        return $open->count() === 1 ? $open->value('id') : null;
    }

    private function amountOf(OperationalCostInvoiceItem $item, Money $quantity): Money
    {
        $units = Money::of($item->quantity ?? 1);

        return $quantity->isZero() ? Money::of($item->amount) : Money::of($item->amount)->times($quantity->abs())->dividedBy($units);
    }

    private function taxOf(OperationalCostInvoiceItem $item, Money $amount): ?Money
    {
        if ($item->tax_amount === null || Money::of($item->amount)->isZero()) {
            return Money::ofNullable($item->tax_amount);
        }

        return $amount->equals($item->amount) ? Money::of($item->tax_amount) : Money::of($item->tax_amount)->times($amount)->dividedBy($item->amount);
    }

    private function mustFitTheBill(OperationalCostInvoiceItem $item): void
    {
        $shares = SupplierBillShare::query()->where('invoice_item_id', $item->id)->get();
        if (Money::sum($shares->pluck('amount'))->abs()->compareTo(Money::of($item->amount)->abs()) > 0
            || Money::sum($shares->pluck('quantity'))->abs()->compareTo($item->quantity ?? 0) > 0
            || Money::sum($shares->pluck('tax_amount')->filter())->abs()->compareTo(Money::of($item->tax_amount ?? 0)->abs()) > 0) {
            throw new SupplyRefusal('more_than_the_bill_says');
        }
        if (self::kindOf($item->cost_component) === self::GOODS && $shares->contains(static fn (SupplierBillShare $share): bool => Money::of($share->quantity)->isZero())) {
            throw new SupplyRefusal('goods_without_units');
        }
    }
}
