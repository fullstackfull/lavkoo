<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\SupplyRole;
use App\Models\DirectOrderLine;
use App\Models\SupplierBillShare;
use App\Models\SupplierClaim;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Support\OnceKey;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * What a supplier owes us back. A return of the customer or a cancellation does not make the supplier's bill smaller: a claim stands beside it, open, until a credit note of the
 * supplier covers it or a person gives it up and says why.
 */
class SupplierClaims
{
    public const RETURNED = 'returned';
    public const CALLED_OFF = 'called_off';
    public const PRICE = 'price';
    public const SHORT = 'short';
    public const REASONS = [self::RETURNED, self::CALLED_OFF, self::PRICE, self::SHORT];

    public const OPEN = 'open';
    public const PARTLY = 'partly';
    public const SETTLED = 'settled';
    public const GIVEN_UP = 'given_up';
    public const STILL_OPEN = [self::OPEN, self::PARTLY];

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** Null for goods that were never ours: what the shop only mediates is between the customer and the supplier. */
    public function open(DirectOrderLine $line, string $reason, string $quantity, string $reference, ?int $adminId, ?string $amount = null): ?SupplierClaim
    {
        if (!in_array($reason, self::REASONS, true)) {
            throw new SupplyRefusal('reason_missing');
        }
        if ($line->directOrder->role !== SupplyRole::BuysAndSells->value) {
            return null;
        }
        $claim = SupplierClaim::query()->firstOrCreate(['once_key' => OnceKey::of('claim', $line->id, $reason, $reference)], [
            'supplier_id' => $line->directOrder->supplier_id, 'direct_order_line_id' => $line->id, 'reason' => $reason, 'reference' => $reference, 'quantity' => Money::of($quantity)->toStorage(),
            'amount' => (Money::ofNullable($amount) ?? $this->costOf($line)?->times($quantity))?->toStorage(), 'currency' => $line->currency, 'opened_on' => now()->toDateString(), 'opened_by' => $adminId,
        ]);
        if ($claim->wasRecentlyCreated) {
            $this->audit->record(action: 'direct_supply.claim_opened', subject: $claim, context: ['claim_id' => $claim->id, 'reason' => $reason, 'quantity' => $claim->quantity, 'amount' => $claim->amount]);
        }

        return $claim;
    }

    /** Units that were billed and are called off now are owed back to us. */
    public function forWhatWasBilledAndCalledOff(DirectOrderLine $line, ?int $adminId): void
    {
        $billed = Money::sum(SupplierBillShare::query()->where('direct_order_line_id', $line->id)->where('kind', SupplierBills::GOODS)->where('counts', true)->where('quantity', '>', 0)->pluck('quantity'));
        $asked = Money::sum(SupplierClaim::query()->where('direct_order_line_id', $line->id)->where('reason', self::CALLED_OFF)->pluck('quantity'));
        $over = $billed->minus(Money::of($line->quantity)->minus($line->quantity_called_off))->minus($asked);
        if ($over->isPositive()) {
            $this->open(line: $line, reason: self::CALLED_OFF, quantity: $over->toStorage(), reference: 'called-off-' . $line->quantity_called_off, adminId: $adminId);
        }
    }

    /** Reads again how much of a claim the credit notes of the supplier cover. Nothing but such a note, or a person, ever closes one. */
    public function weigh(SupplierClaim $claim): SupplierClaim
    {
        return DB::transaction(function () use ($claim): SupplierClaim {
            $held = SupplierClaim::query()->lockForUpdate()->findOrFail($claim->id);
            if ($held->state === self::GIVEN_UP) {
                return $held;
            }
            $credited = $this->credited($held);
            $held->forceFill(['state' => match (true) {
                $held->amount !== null && $credited->isPositive() && $credited->compareTo($held->amount) >= 0 => self::SETTLED,
                $credited->isPositive() => self::PARTLY,
                default => self::OPEN,
            }])->save();

            return $held;
        }, attempts: 3);
    }

    public function giveUp(SupplierClaim $claim, string $why, ?int $adminId): SupplierClaim
    {
        if (trim($why) === '') {
            throw new SupplyRefusal('reason_missing');
        }
        if (!in_array($claim->state, self::STILL_OPEN, true)) {
            throw new SupplyRefusal('claim_is_closed');
        }
        $claim->forceFill(['state' => self::GIVEN_UP, 'closed_by' => $adminId, 'closed_at' => now(), 'closed_why' => trim($why)])->save();
        $this->audit->record(action: 'direct_supply.claim_given_up', subject: $claim, context: ['claim_id' => $claim->id, 'by' => $adminId, 'why' => $why]);

        return $claim;
    }

    public function credited(SupplierClaim $claim): Money
    {
        return Money::sum($claim->shares()->where('counts', true)->pluck('amount'))->negated();
    }

    /** What is still owed to us; null where nobody knows what the goods cost. */
    public function left(SupplierClaim $claim): ?Money
    {
        if (!in_array($claim->state, self::STILL_OPEN, true)) {
            return Money::zero();
        }

        return $claim->amount === null ? null : Money::of($claim->amount)->minus($this->credited($claim))->max(Money::zero());
    }

    /** What a unit was billed at, else what the supplier said it costs. */
    private function costOf(DirectOrderLine $line): ?Money
    {
        $billed = SupplierBillShare::query()->where('direct_order_line_id', $line->id)->where('kind', SupplierBills::GOODS)->where('counts', true)->where('quantity', '>', 0)->where('currency', $line->currency)->get();
        $units = Money::sum($billed->pluck('quantity'));

        return $units->isPositive() ? Money::sum($billed->pluck('amount'))->dividedBy($units) : Money::ofNullable($line->unit_cost);
    }
}
