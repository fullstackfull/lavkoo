<?php

namespace App\Services\Fulfillment\Statements;

use App\Models\CarrierMoneyLine;
use App\Models\CarrierStatement;
use App\Models\CarrierStatementLine;
use App\Models\CarrierTransferPart;
use App\Models\ProviderFulfillment;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Depots\CashPaidOver;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** Works the four facts of each parcel out of the statements and the transfers. Nothing of it is kept, so nothing of it can be out of date. */
class CashOfParcels
{
    public function __construct(private readonly CashPaidOver $cash, private readonly AuditLogger $audit)
    {
    }

    public static function isReady(): bool
    {
        return Schema::hasTable('carrier_transfer_parts');
    }

    /**
     * @param Collection<int, ProviderFulfillment> $parcels
     * @return Collection<int, CashOfAParcel> by the id of the parcel, for those that were to collect cash or did
     */
    public function of(Collection $parcels): Collection
    {
        if (!self::isReady()) {
            return collect();
        }
        $ids = $parcels->pluck('id');
        $lines = CarrierStatementLine::query()->whereIn('provider_fulfillment_id', $ids)->where('state', CarrierStatementLine::COUNTED)->where('kind', CarrierMoneyLine::CASH)
            ->whereIn('carrier_statement_id', CarrierStatement::query()->where('state', CarrierStatement::TAKEN)->select('id'))->orderBy('id')->get()->groupBy('provider_fulfillment_id');
        $parts = CarrierTransferPart::query()->with('movement')->whereIn('provider_fulfillment_id', $ids)->get()->groupBy('provider_fulfillment_id');
        $settled = $parts->flatten()->pluck('movement')->filter()->unique('id')->mapWithKeys(fn ($movement): array => [$movement->id => !$this->cash->isOpen($movement)]);

        return $parcels->filter(static fn (ProviderFulfillment $parcel): bool => (float) $parcel->cod_amount > 0 || $lines->has($parcel->id))->mapWithKeys(static function (ProviderFulfillment $parcel) use ($lines, $parts, $settled): array {
            // Cash in another money than the parcel was to collect is no answer to it, and is never added to it.
            $told = $lines->get($parcel->id, collect())->where('currency', $parcel->currency);
            $paid = $parts->get($parcel->id, collect())->where('currency', $parcel->currency);
            $inTheBank = $paid->filter(static fn (CarrierTransferPart $part): bool => $part->movement?->received_reference !== null);

            return [$parcel->id => new CashOfAParcel(
                currency: (string) $parcel->currency,
                due: Money::of($parcel->cod_amount ?? 0),
                deliveredAt: $parcel->delivered_at,
                taken: $told->isEmpty() ? null : Money::sum($told->pluck('amount')->all()),
                announced: Money::sum($paid->pluck('cash')->all()),
                received: Money::sum($inTheBank->pluck('cash')->all()),
                transfersAreSettled: $paid->isNotEmpty() && $paid->every(static fn (CarrierTransferPart $part): bool => $settled[$part->carrier_cash_movement_id] ?? false),
                lineOfTheDifference: $told->last()?->id,
                proofOfTheDifference: $told->last()?->difference_proof,
            )];
        });
    }

    public function closeDifference(ProviderFulfillment $parcel, string $proof, ?int $by): void
    {
        $facts = $this->of(collect([$parcel]))->first();
        if ($facts === null || !$facts->isOpen()) {
            throw new NotDone(translate('there_is_no_difference_to_close'));
        }
        $line = CarrierStatementLine::findOrFail($facts->lineOfTheDifference);
        $line->fill(['difference_proof' => $proof, 'difference_closed_at' => now(), 'difference_closed_by' => $by])->save();
        $this->audit->record(action: 'carrier_cash.parcel_difference_closed', subject: $line, after: ['parcel' => $parcel->id, 'difference' => $facts->difference()?->toStorage(), 'proof' => $proof]);
    }
}
