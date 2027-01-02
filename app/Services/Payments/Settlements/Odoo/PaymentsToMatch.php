<?php

namespace App\Services\Payments\Settlements\Odoo;

use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Data\StandingOfAPayment;
use App\Services\Payments\Settlements\Enums\ItemKind;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Payments\Settlements\StandingOfPayments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Each payment of a gateway from three sides: what the shop expects of it, what the provider states of it, and its share of what the bank received.
 *
 * Whole settlements are compared by the general import; here it is payment by payment, so that a payment nobody stated is found although the sum looks right.
 */
final class PaymentsToMatch implements GivesRowsToMatch
{
    private const AT_A_TIME = 200;

    public function __construct(private readonly SettlementSwitches $switches, private readonly StandingOfPayments $standings)
    {
    }

    public function kind(): string
    {
        return 'gateway_payments';
    }

    public function needsSides(): array
    {
        return ['shop', 'gateway', 'bank'];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        if (!$this->switches->areKept()) {
            return;
        }
        $within = static fn (Builder $rows, string $day): Builder => $rows->whereDate($day, '>=', $period->from)->whereDate($day, '<=', $period->until);
        // One row of a payment within the days brings all its rows, those of other days too.
        $items = $this->of($scope)->where(static fn (Builder $either) => $either->where(static fn (Builder $items) => $within($items, 'happened_on'))
            ->orWhereHas('ties', static fn (Builder $ties) => $within($ties->counted(), 'happened_on'))
            ->orWhereHas('shares', static fn (Builder $shares) => $within($shares, 'arrived_on')));

        foreach ($items->lazyById(self::AT_A_TIME)->chunk(self::AT_A_TIME) as $some) {
            yield from $this->rowsFor(new Collection($some->all()));
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        return match (true) {
            !$this->switches->areKept() => [],
            $local->type === 'payment' => $this->rowsFor($this->of($scope)->where('payment_key', $local->id)->get()),
            $local->type === 'order' => $this->rowsFor($this->of($scope)->where('order_id', $local->id)->get()),
            default => [],
        };
    }

    /** @return Builder<PaymentSettlementItem> */
    private function of(OdooScope $scope): Builder
    {
        return PaymentSettlementItem::query()->ofLiveMoney()->where('company_id', $scope->legalEntityId)
            ->when($scope->storefrontCountry !== '', static fn (Builder $items) => $items->where('market', $scope->storefrontCountry))
            ->when($scope->channel !== '', static fn (Builder $items) => $items->where('channel', $scope->channel));
    }

    /** @param Collection<int, PaymentSettlementItem> $items @return iterable<MatchingRow> */
    private function rowsFor(Collection $items): iterable
    {
        foreach ($this->standings->of($items) as $standing) {
            $item = $standing->item;
            $event = $item->kind === ItemKind::Collected ? 'payment:' . $item->payment_key : 'payment:' . $item->payment_key . '#' . $item->event_key;
            $local = new LocalRef(type: 'payment', id: $item->payment_key, line: $item->kind === ItemKind::Collected ? '' : $item->event_key);
            $reference = $item->provider_reference ?? $item->attempt_key;

            yield $this->ofTheShop(standing: $standing, event: $event, reference: $reference, local: $local);
            if ($standing->real !== null) {
                yield $this->ofTheGateway(standing: $standing, event: $event, reference: $reference, local: $local);
            }
            foreach ($item->shares as $share) {
                if ($share->arrived_on !== null) {
                    yield $this->ofTheBank(share: $share, event: $event);
                }
            }
        }
    }

    private function ofTheShop(StandingOfAPayment $standing, string $event, string $reference, LocalRef $local): MatchingRow
    {
        $item = $standing->item;

        return new MatchingRow(
            side: 'shop', event: $event, reference: $reference, currency: $item->settled_currency ?? $item->paid_currency, amount: ($standing->expected ?? Money::of($item->settled_amount ?? $item->paid_amount))->toStorage(),
            happenedOn: $item->happened_on->toDateString(),
            figures: array_filter(['fee' => $item->expected_fee, 'fee_tax' => $item->expected_fee_tax, 'open' => $standing->open()?->toStorage(), 'company_amount' => $item->books_amount], static fn (?string $figure): bool => $figure !== null),
            local: $local, isFinal: $standing->expected !== null,
        );
    }

    private function ofTheGateway(StandingOfAPayment $standing, string $event, string $reference, LocalRef $local): MatchingRow
    {
        $lines = $standing->item->ties->filter(static fn (PaymentSettlementTie $tie): bool => $tie->in_force !== null && $tie->repeats === null);
        $sum = static fn (callable $which): string => Money::sum($lines->filter($which)->pluck('amount'))->negated()->toStorage();

        return new MatchingRow(
            side: 'gateway', event: $event, reference: $reference, currency: $standing->item->settled_currency ?? $standing->item->paid_currency, amount: $standing->real->plus($standing->held)->toStorage(),
            happenedOn: ($lines->max('happened_on') ?? $standing->item->happened_on)->toDateString(),
            figures: [
                'fee' => $sum(static fn (PaymentSettlementTie $tie): bool => $tie->kind->isFee()), 'fee_tax' => $sum(static fn (PaymentSettlementTie $tie): bool => $tie->kind === LineKind::FeeTax),
                'held' => $standing->held->toStorage(),
            ],
            local: new LocalRef(type: $local->type, id: $local->id, line: $local->line . '@gateway'),
        );
    }

    private function ofTheBank(PaymentSettlementShare $share, string $event): MatchingRow
    {
        $whole = PaymentSettlementShare::query()->where('transfer_key', $share->transfer_key)->pluck('amount');

        return new MatchingRow(
            side: 'bank', event: $event, reference: $share->bank_reference ?? $share->reference, currency: $share->currency, amount: $share->arrived ?? $share->amount, happenedOn: $share->arrived_on->toDateString(),
            figures: ['whole' => Money::sum($whole)->toStorage()], local: new LocalRef(type: 'payout', id: $share->transfer_key, line: (string) $share->id), isFinal: $share->arrived !== null,
        );
    }
}
