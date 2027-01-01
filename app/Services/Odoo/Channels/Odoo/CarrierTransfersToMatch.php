<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Models\CarrierCashMovement;
use App\Models\ChannelBankUse;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Odoo\Channels\Bank\TransfersOfCarriers;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Database\Eloquent\Builder;

/**
 * What shipping companies paid over by their own statements, beside what the bank shows of it. The statements are read where they are kept, on the page of the
 * account; nothing of them is written down here.
 */
final class CarrierTransfersToMatch implements GivesRowsToMatch
{
    private const TRANSFER = 'carrier_transfer';

    private const AT_A_TIME = 200;

    public function __construct(private readonly CarrierDesks $desks, private readonly LegalEntityRegistry $companies)
    {
    }

    public function kind(): string
    {
        return 'carrier_settlements';
    }

    public function needsSides(): array
    {
        return ['carrier', 'bank'];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        if (!TransfersOfCarriers::isReady()) {
            return;
        }
        $within = [$period->from, $period->until];
        $transfers = $this->transfers()->where(static fn (Builder $either) => $either
            ->where(static fn (Builder $paid) => $paid->whereDate('happened_at', '>=', $period->from)->whereDate('happened_at', '<=', $period->until))
            ->orWhereBetween('received_day', $within)
            ->orWhereHas('bankUses', static fn (Builder $uses) => $uses->whereNull('taken_back_at')->whereHas('bankLine', static fn (Builder $line) => $line->whereBetween('booked_on', $within))));

        foreach ($transfers->lazyById(self::AT_A_TIME) as $transfer) {
            if ($this->isOf($scope, $transfer)) {
                yield from $this->rowsFor($transfer);
            }
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        $transfer = $local->type === self::TRANSFER && TransfersOfCarriers::isReady() ? $this->transfers()->find($local->id) : null;

        return $transfer !== null && $this->isOf($scope, $transfer) ? $this->rowsFor($transfer) : [];
    }

    /** @return Builder<CarrierCashMovement> */
    private function transfers(): Builder
    {
        return CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->whereNotNull('currency')->with(['bankUses' => static fn ($uses) => $uses->standing()->with('bankLine')]);
    }

    private function isOf(OdooScope $scope, CarrierCashMovement $transfer): bool
    {
        $market = $this->desks->marketOf($transfer->provider, $transfer->account_key);

        return $market !== null && $this->companies->forCountry($market)?->id === $scope->legalEntityId
            && in_array($scope->storefrontCountry, ['', $market], true) && in_array($scope->channel, ['', $transfer->provider], true);
    }

    /** @return iterable<MatchingRow> */
    private function rowsFor(CarrierCashMovement $transfer): iterable
    {
        $event = self::TRANSFER . ':' . $transfer->id;
        $local = new LocalRef(type: self::TRANSFER, id: (string) $transfer->id);
        $came = Money::of($transfer->received_amount ?? 0);
        yield new MatchingRow(
            side: 'carrier', event: $event, reference: $transfer->nameOfIt(), currency: $transfer->currency, amount: Money::of($transfer->amount)->toStorage(), happenedOn: ($transfer->happened_at ?? $transfer->created_at)->toDateString(),
            figures: ['open' => Money::of($transfer->amount)->minus($came)->toStorage()], local: $local, isFinal: $transfer->status === CarrierCashMovement::COMPLETED,
        );
        if ($transfer->bankUses->isEmpty() && $transfer->received_reference !== null) {
            yield new MatchingRow(side: 'bank', event: $event, reference: $transfer->received_reference, currency: $transfer->currency, amount: $came->toStorage(), happenedOn: $transfer->received_day->toDateString(), local: $local);
        }
        foreach ($transfer->bankUses as $use) {
            yield $this->shown(use: $use, event: $event, transfer: $transfer);
        }
    }

    private function shown(ChannelBankUse $use, string $event, CarrierCashMovement $transfer): MatchingRow
    {
        return new MatchingRow(
            side: 'bank', event: $event, reference: (string) $use->bankLine->reference, currency: $transfer->currency, amount: Money::of($use->settled)->toStorage(), happenedOn: $use->bankLine->booked_on->toDateString(),
            figures: ['fee' => Money::of($use->bank_fee)->toStorage()], local: new LocalRef(type: self::TRANSFER, id: (string) $transfer->id, line: (string) $use->id),
        );
    }
}
