<?php

namespace App\Services\DirectSupply;

use App\Models\OperationalCostInvoice;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierClaim;
use App\Models\SupplierMoney;
use App\Models\SupplierMoneyUse;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Data\SupplierBalance;
use App\Services\DirectSupply\Support\OnceKey;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What is owed to a supplier and what they hold of ours, by company and currency.
 *
 * Money handed to a supplier is written down once, whatever it is for: ahead of a bill, into their wallet, or for a bill. Paying a bill is a USE of that money, not more of it, so
 * a top-up and what is bought with it are never both counted. Neither is a cost: the bill is. Nothing here moves any money; it says what a person did.
 */
class SupplierAccounts
{
    public const TOP_UP = 'top_up';
    public const PREPAYMENT = 'prepayment';
    public const PAYMENT = 'payment';
    public const KINDS = [self::TOP_UP, self::PREPAYMENT, self::PAYMENT];

    /** The supplier gave some of it back. */
    public const GIVEN_BACK = 'given_back';

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param string $reference the number of the transfer: the same one told again is the same money */
    public function moneyGiven(Supplier $supplier, ?int $companyId, string $kind, string $amount, string $currency, string $happenedOn, string $reference, ?int $adminId, ?string $note = null): SupplierMoney
    {
        if (!in_array($kind, [...self::KINDS, self::GIVEN_BACK], true) || trim($reference) === '' || preg_match('/^[A-Za-z]{3,8}$/', $currency) !== 1) {
            throw new SupplyRefusal('money_not_understood');
        }
        $given = Money::of($amount);
        if (!$given->isPositive()) {
            throw new SupplyRefusal('figure_negative');
        }

        return DB::transaction(function () use ($supplier, $companyId, $kind, $given, $currency, $happenedOn, $reference, $adminId, $note): SupplierMoney {
            Supplier::query()->whereKey($supplier->id)->lockForUpdate()->first();
            $onceKey = OnceKey::of('supplier-money', $supplier->id, (int) $companyId, $kind, $reference);
            $kept = SupplierMoney::query()->where('once_key', $onceKey)->first();
            if ($kept !== null) {
                if (!$given->equals(Money::of($kept->amount)->abs()) || $kept->currency !== strtoupper($currency)) {
                    throw new SupplyRefusal('reference_holds_another_amount');
                }

                return $kept;
            }
            // One transfer is one sum however it is called: told as a top-up and then as a payment it would be held twice.
            if ($kind !== self::GIVEN_BACK && SupplierMoney::query()->whereIn('once_key', array_map(static fn (string $other): string => OnceKey::of('supplier-money', $supplier->id, (int) $companyId, $other, $reference), self::KINDS))->exists()) {
                throw new SupplyRefusal('transfer_is_kept_as_another_kind');
            }
            if ($kind === self::GIVEN_BACK && $given->compareTo($this->balance($supplier->id, $companyId, strtoupper($currency))->held) > 0) {
                throw new SupplyRefusal('more_than_they_hold');
            }
            $money = SupplierMoney::create([
                'supplier_id' => $supplier->id, 'legal_entity_id' => $companyId, 'kind' => $kind, 'once_key' => $onceKey, 'reference' => trim($reference),
                'amount' => ($kind === self::GIVEN_BACK ? $given->negated() : $given)->toStorage(), 'currency' => strtoupper($currency), 'happened_on' => $happenedOn, 'note' => $note, 'created_by' => $adminId,
            ]);
            $this->audit->record(action: 'direct_supply.money_' . $kind, subject: $money, context: ['supplier_id' => $supplier->id, 'amount' => $money->amount, 'currency' => $money->currency, 'reference' => $reference, 'by' => $adminId]);

            return $money;
        }, attempts: 3);
    }

    /** Pays a bill, or part of it, out of money the supplier already holds. */
    public function use(SupplierMoney $money, OperationalCostInvoice $invoice, string $amount, string $usedOn, string $reference, ?int $adminId): SupplierMoneyUse
    {
        $wanted = Money::of($amount);
        if (!$wanted->isPositive() || trim($reference) === '') {
            throw new SupplyRefusal('figure_negative');
        }

        return DB::transaction(function () use ($money, $invoice, $wanted, $usedOn, $reference, $adminId): SupplierMoneyUse {
            Supplier::query()->whereKey($money->supplier_id)->lockForUpdate()->first();
            $bill = SupplierBill::query()->where('invoice_id', $invoice->id)->firstOrFail();
            $onceKey = OnceKey::of('money-use', $money->id, $invoice->id, $reference);
            $kept = SupplierMoneyUse::query()->where('once_key', $onceKey)->first();
            if ($kept !== null) {
                if (!$wanted->equals($kept->amount)) {
                    throw new SupplyRefusal('reference_holds_another_amount');
                }

                return $kept;
            }
            if ($bill->supplier_id !== $money->supplier_id || $bill->legal_entity_id !== $money->legal_entity_id || $invoice->currency !== $money->currency) {
                throw new SupplyRefusal('money_of_another_account');
            }
            $held = $this->balance($money->supplier_id, $money->legal_entity_id, $money->currency)->held;
            if ($wanted->compareTo($this->leftOf($money)->min($held)) > 0) {
                throw new SupplyRefusal('more_than_they_hold');
            }
            if ($invoice->refresh()->status !== OperationalCostInvoice::STATUS_APPROVED || $wanted->compareTo($this->unpaid($invoice)) > 0) {
                throw new SupplyRefusal('more_than_is_owed');
            }
            $use = SupplierMoneyUse::create([
                'supplier_money_id' => $money->id, 'invoice_id' => $invoice->id, 'once_key' => $onceKey, 'amount' => $wanted->toStorage(), 'currency' => $money->currency, 'used_on' => $usedOn, 'created_by' => $adminId,
            ]);
            $this->audit->record(action: 'direct_supply.money_used', subject: $use, context: ['supplier_money_id' => $money->id, 'invoice_id' => $invoice->id, 'amount' => $use->amount, 'by' => $adminId]);

            return $use;
        }, attempts: 3);
    }

    public function leftOf(SupplierMoney $money): Money
    {
        return Money::of($money->amount)->minus(Money::sum($money->uses()->pluck('amount')));
    }

    /** What of a bill is not paid, after the credit notes that put it right. */
    public function unpaid(OperationalCostInvoice $invoice): Money
    {
        $credited = OperationalCostInvoice::query()->where('status', OperationalCostInvoice::STATUS_APPROVED)
            ->whereIn('id', SupplierBill::query()->where('corrects_invoice_id', $invoice->id)->select('invoice_id'))->pluck('total');

        return Money::of($invoice->total)->plus(Money::sum($credited))->minus(Money::sum(SupplierMoneyUse::query()->where('invoice_id', $invoice->id)->pluck('amount')));
    }

    public function balance(int $supplierId, ?int $companyId, string $currency): SupplierBalance
    {
        $bills = OperationalCostInvoice::query()->where('status', OperationalCostInvoice::STATUS_APPROVED)->where('currency', $currency)
            ->whereIn('id', SupplierBill::query()->where('supplier_id', $supplierId)->where('legal_entity_id', $companyId)->select('invoice_id'))->pluck('total');
        $money = SupplierMoney::query()->where('supplier_id', $supplierId)->where('legal_entity_id', $companyId)->where('currency', $currency)->get();
        $given = Money::sum($money->pluck('amount'));
        $used = Money::sum(SupplierMoneyUse::query()->whereIn('supplier_money_id', $money->modelKeys())->pluck('amount'));
        $claims = SupplierClaim::query()->where('supplier_id', $supplierId)->where('currency', $currency)->whereIn('state', SupplierClaims::STILL_OPEN)
            ->whereHas('line.directOrder', static fn ($order) => $order->where('legal_entity_id', $companyId))->with('shares')->get();

        return new SupplierBalance(
            supplierId: $supplierId,
            companyId: $companyId,
            currency: $currency,
            owed: Money::sum($bills)->minus($used),
            held: $given->minus($used),
            claimed: Money::sum($claims->map(static fn (SupplierClaim $claim): Money => Money::of($claim->amount ?? 0)
                ->plus(Money::sum($claim->shares->where('counts', true)->pluck('amount')))->max(Money::zero()))),
            claimsWithoutAFigure: $claims->whereNull('amount')->count(),
        );
    }

    /** @return Collection<int, SupplierBalance> one for each company and currency of a supplier there is anything to say about */
    public function balances(int $supplierId): Collection
    {
        $bills = OperationalCostInvoice::query()->join('supplier_bills', 'supplier_bills.invoice_id', '=', 'operational_cost_invoices.id')->where('supplier_bills.supplier_id', $supplierId)
            ->distinct()->get(['supplier_bills.legal_entity_id', 'operational_cost_invoices.currency']);
        $money = SupplierMoney::query()->where('supplier_id', $supplierId)->distinct()->get(['legal_entity_id', 'currency']);

        return $bills->concat($money)->unique(static fn ($row): string => (int) $row->legal_entity_id . '|' . $row->currency)->values()
            ->map(fn ($row): SupplierBalance => $this->balance($supplierId, $row->legal_entity_id === null ? null : (int) $row->legal_entity_id, $row->currency));
    }
}
