<?php

namespace App\Services\Fulfillment\Statements;

use App\Models\CarrierCashMovement;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStatement;
use App\Models\CarrierStatementLine;
use App\Models\CarrierTransferPart;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Ties the rows of a statement to the transfers they name, and keeps each transfer at what its parts add up to. A transfer the company told through its interface
 * keeps the amount it was told with. What the company kept for its fees is written beside the transfer, and each currency is a transfer of its own.
 */
class TransfersOfAStatement
{
    public function __construct(private readonly CarrierDesks $desks)
    {
    }

    /** @param Collection<int, CarrierStatementLine> $lines the lines of the statement as they were judged */
    public function write(CarrierStatement $statement, Collection $lines): void
    {
        $told = $lines->pluck('repeats_line_id')->filter();
        $transferBefore = CarrierStatementLine::query()->whereIn('id', $told)->pluck('transfer_reference', 'id');
        foreach ($lines->whereIn('state', [CarrierStatementLine::COUNTED, CarrierStatementLine::REPEATED])->whereNotNull('transfer_reference')->groupBy(['row_number', 'currency'], preserveKeys: false)->flatten(1) as $row) {
            $first = $row->firstWhere('kind', CarrierMoneyLine::CASH) ?? $row->first();
            if ($first->repeats_line_id !== null && $transferBefore[$first->repeats_line_id] === $first->transfer_reference) {
                continue;
            }
            $cash = self::sumOf($row, CarrierMoneyLine::CASH);
            $net = $row->firstWhere('kind', CarrierStatementLine::NET);
            CarrierTransferPart::create([
                'carrier_cash_movement_id' => $this->transferNamed($statement, $first)->id, 'carrier_statement_id' => $statement->id, 'row_number' => $first->row_number,
                'provider_fulfillment_id' => $first->provider_fulfillment_id, 'currency' => $first->currency, 'cash' => $cash->toStorage(),
                'net' => ($net !== null ? Money::of($net->amount) : ($statement->fees_are_kept_from_the_cash ? self::netOf($row) : $cash))->toStorage(),
            ]);
        }
        $this->report($statement, $lines);
        $this->addUp(CarrierTransferPart::query()->where('carrier_statement_id', $statement->id)->pluck('carrier_cash_movement_id'));
    }

    public function withdraw(CarrierStatement $statement): void
    {
        $parts = CarrierTransferPart::query()->where('carrier_statement_id', $statement->id);
        $movements = (clone $parts)->pluck('carrier_cash_movement_id');
        $parts->delete();
        CarrierCashMovement::query()->ofAccount($statement->provider, $statement->account_key)->where('kind', CarrierCashMovement::REPORT)->where('external_key', 'like', 'statement:' . $statement->id . ':%')->delete();
        $this->addUp($movements);
    }

    /** Cash, less what the company takes for it in the same row. */
    public static function netOf(Collection $row): Money
    {
        return self::sumOf($row, CarrierMoneyLine::CASH)->minus(self::sumOf($row, CarrierMoneyLine::CHARGE))->minus(self::sumOf($row, CarrierMoneyLine::TAX))->plus(self::sumOf($row, CarrierMoneyLine::REFUND));
    }

    private function transferNamed(CarrierStatement $statement, CarrierStatementLine $line): CarrierCashMovement
    {
        $ofAccount = CarrierCashMovement::query()->ofAccount($statement->provider, $statement->account_key)->where('kind', CarrierCashMovement::TRANSFER);
        $told = (clone $ofAccount)->where('external_key', $line->transfer_reference)->where(static fn ($same) => $same->whereNull('currency')->orWhere('currency', $line->currency))->first();

        return $told ?? CarrierCashMovement::query()->firstOrCreate(
            ['provider' => $statement->provider, 'account_key' => $statement->account_key, 'external_key' => self::keyOf('transfer', $line->transfer_reference, $line->currency)],
            ['kind' => CarrierCashMovement::TRANSFER, 'amount' => 0, 'asked' => 0, 'currency' => $line->currency, 'status' => CarrierCashMovement::COMPLETED, 'happened_at' => $line->day ?? now(), 'report_id' => $line->transfer_reference],
        );
    }

    /** @param Collection<int, int> $movements */
    private function addUp(Collection $movements): void
    {
        foreach (CarrierCashMovement::query()->whereIn('id', $movements->unique())->where('external_key', 'like', 'transfer:%')->get() as $movement) {
            $parts = CarrierTransferPart::query()->where('carrier_cash_movement_id', $movement->id)->get();
            $net = Money::sum($parts->pluck('net')->all());
            $kept = Money::sum($parts->pluck('cash')->all())->minus($net);
            $keptKey = ['provider' => $movement->provider, 'account_key' => $movement->account_key, 'external_key' => self::keyOf('kept', (string) $movement->report_id, (string) $movement->currency)];
            $kept->isZero() ? CarrierCashMovement::query()->where($keptKey)->delete() : CarrierCashMovement::query()->updateOrCreate($keptKey, [
                'kind' => CarrierCashMovement::TO_CREDIT, 'amount' => $kept->toStorage(), 'currency' => $movement->currency, 'status' => CarrierCashMovement::COMPLETED, 'happened_at' => $movement->happened_at, 'report_id' => $movement->report_id,
            ]);
            // What the bank of the shop showed of it stays, whatever becomes of the statement.
            $parts->isEmpty() && $movement->received_reference === null ? $movement->delete() : $movement->fill(['amount' => $net->toStorage(), 'asked' => $net->toStorage()])->save();
        }
    }

    /** What the statement says was collected, for the days it speaks of. An account whose reports are read through its interface has them already. */
    private function report(CarrierStatement $statement, Collection $lines): void
    {
        if ($this->desks->of($statement->provider, $statement->account_key)->reads_money) {
            return;
        }
        foreach ($lines->where('state', CarrierStatementLine::COUNTED)->where('kind', CarrierMoneyLine::CASH)->groupBy('currency') as $currency => $cash) {
            CarrierCashMovement::query()->create([
                'provider' => $statement->provider, 'account_key' => $statement->account_key, 'external_key' => self::keyOf('statement', (string) $statement->id, $currency), 'kind' => CarrierCashMovement::REPORT,
                'amount' => Money::sum($cash->pluck('amount')->all())->toStorage(), 'currency' => $currency, 'status' => CarrierCashMovement::COMPLETED, 'happened_at' => $statement->last_day ?? now(),
                'period_from' => $statement->first_day === null ? null : Carbon::parse($statement->first_day)->startOfDay(), 'period_until' => $statement->last_day === null ? null : Carbon::parse($statement->last_day)->endOfDay(),
            ]);
        }
    }

    private static function sumOf(Collection $lines, string $kind): Money
    {
        return Money::sum($lines->where('kind', $kind)->pluck('amount')->all());
    }

    private static function keyOf(string $what, string $name, string $currency): string
    {
        return $what . ':' . $name . ':' . $currency;
    }
}
