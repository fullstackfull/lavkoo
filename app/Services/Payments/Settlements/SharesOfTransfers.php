<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Data\ProviderLine;
use App\Services\Payments\Settlements\Data\ProviderTransfer;

/**
 * Shares a transfer out among the payments of its statement.
 *
 * A transfer of all that is owed gives each payment its own net. Where one settlement is paid by several, each of them carries the payments in the measure they
 * are owed, and the shares of all the transfers of a statement add up to the net of each payment to the coin. What came short at the bank is nobody's share:
 * it stays open on the transfer until there is evidence whose it was.
 */
final class SharesOfTransfers
{
    /** The lines of no payment carry their part, so that the shares of the payments are not made larger by them. */
    private const OF_NO_PAYMENT = 0;

    public function __construct(private readonly Rounded $rounded)
    {
    }

    /**
     * @param list<ProviderLine> $lines
     * @param list<ProviderTransfer> $transfers
     * @return list<int> the payments whose share changed
     */
    public function share(string $statement, array $lines, array $transfers): array
    {
        $payable = Money::sum(array_map(static fn (ProviderLine $line): string => $line->kind->isOwed() ? $line->amount : '0', $lines));
        $nets = $this->nets($statement);
        $touched = [];
        $kept = [];
        if ($nets !== [] && $payable->isPositive()) {
            $nets[self::OF_NO_PAYMENT] = $payable->minus(Money::sum($nets));
            $given = array_map(static fn (): Money => Money::zero(), $nets);
            $soFar = Money::zero();
            foreach ($transfers as $transfer) {
                $soFar = $soFar->plus($transfer->part)->min($payable);
                $until = $soFar->equals($payable) ? $nets : $soFar->acrossParts(
                    exactParts: array_map(static fn (Money $net): Money => $net->times($soFar)->dividedBy($payable, 12), $nets),
                    scale: $this->rounded->placesOf($transfer->currency),
                );
                foreach ($nets as $item => $net) {
                    $share = $until[$item]->minus($given[$item]);
                    $given[$item] = $until[$item];
                    if ($item !== self::OF_NO_PAYMENT && !$share->isZero()) {
                        $row = $this->write(item: $item, statement: $statement, transfer: $transfer, share: $share);
                        $kept[] = $row->id;
                        if ($row->wasRecentlyCreated || $row->wasChanged()) {
                            $touched[] = $item;
                        }
                    }
                }
            }
        }
        $gone = PaymentSettlementShare::query()->where('statement_key', $statement)->whereNotIn('id', $kept);
        $touched = [...$touched, ...$gone->pluck('item_id')->map(static fn (mixed $id): int => (int) $id)->all()];
        $gone->delete();

        return $touched;
    }

    /** @param list<string> $statements */
    public function forget(array $statements): void
    {
        PaymentSettlementShare::query()->whereIn('statement_key', $statements)->delete();
    }

    private function write(int $item, string $statement, ProviderTransfer $transfer, Money $share): PaymentSettlementShare
    {
        $came = Money::of($transfer->arrived);
        $arrived = match (true) {
            $came->isZero() => Money::zero(),
            $came->compareTo($transfer->amount) >= 0 => $share,
            $share->equals($transfer->amount) => $came,
            default => null,
        };

        return PaymentSettlementShare::updateOrCreate(['item_id' => $item, 'transfer_key' => $transfer->key, 'statement_key' => $statement], [
            'reference' => $transfer->reference, 'currency' => $transfer->currency, 'amount' => $share->toStorage(), 'arrived' => $arrived?->toStorage(),
            'announced_on' => $transfer->announcedOn, 'arrived_on' => $came->isZero() ? null : $transfer->arrivedOn, 'bank_reference' => $came->isZero() ? null : $transfer->bankReference,
        ]);
    }

    /** @return array<int, Money> what the statement comes to for each payment it names, held money taken off */
    private function nets(string $statement): array
    {
        return PaymentSettlementTie::query()->whereNotNull('in_force')->where('statement_key', $statement)->orderBy('item_id')->get()->groupBy('item_id')
            ->map(static fn ($ties): Money => Money::sum($ties->pluck('amount')))->all();
    }
}
