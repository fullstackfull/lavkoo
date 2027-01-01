<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectErrand;
use App\Models\DirectErrandUnit;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FulfillmentStateMachine;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Facades\DB;

/**
 * Sends a company back to the door of a customer: for goods, for an exchange, or for cash.
 *
 * It is written down before it is asked, once. An errand whose answer was lost stays open and is looked for, or settled by a person, and is not asked again.
 * What comes back changes no stock here and gives no money back: both wait for somebody who has the goods in hand.
 */
class DirectErrands
{
    private const OPERATIONS = [
        DirectErrand::TAKE_BACK => CarrierOperation::BookReturn, DirectErrand::EXCHANGE => CarrierOperation::BookExchange, DirectErrand::COLLECT_CASH => CarrierOperation::BookParcel,
    ];
    private const WITH_THE_CUSTOMER = [FulfillmentStatus::Delivered, FulfillmentStatus::PartiallyDelivered];

    public function __construct(
        private readonly DirectCompanies $companies,
        private readonly DirectMoney $money,
        private readonly FulfillmentStateMachine $machine,
    ) {
    }

    /**
     * @param array<int, int> $units how many of each order line go back; empty for all that are still with the customer
     * @param float $cash what the customer pays at the door, for an errand that collects it and for no other
     * @throws DirectRefusal where nothing was asked
     */
    public function send(int $fulfillmentId, string $kind, array $units = [], ?string $reason = null, float $cash = 0.0, ?int $madeBy = null): DirectErrand
    {
        $parcel = DirectParcel::ofShipment($fulfillmentId) ?? throw DirectRefusal::because('direct_parcel_was_not_planned');
        $operation = self::OPERATIONS[$kind] ?? throw DirectRefusal::because('direct_company_has_no_such_errand');
        $account = $this->companies->accountOrRefuse($parcel->carrier_account_id, $parcel->service);
        $desk = $this->deskOf($account);
        if (!in_array($kind, $desk->errands(), true)) {
            throw DirectRefusal::because('direct_company_has_no_such_errand');
        }
        $this->companies->mustBeOpen($account, $operation);
        $this->companies->mustBook($account, to: $account->country, cash: $cash);
        $refusal = $desk->cannotRun($kind, $parcel);
        if ($refusal !== null) {
            throw DirectRefusal::because($refusal);
        }
        if ($desk->reasons($kind) !== [] && !in_array($reason, $desk->reasons($kind), true)) {
            throw DirectRefusal::because('direct_reason_is_missing');
        }

        $errand = DB::transaction(function () use ($parcel, $kind, $units, $reason, $cash, $madeBy, $account): DirectErrand {
            $order = Order::whereKey($parcel->order_id)->lockForUpdate()->firstOrFail();
            if (!in_array($parcel->fulfillment->status, self::WITH_THE_CUSTOMER, true)) {
                throw DirectRefusal::because('direct_parcel_is_not_with_the_customer');
            }
            $errand = DirectErrand::create([
                'carrier_account_id' => $parcel->carrier_account_id, 'order_id' => $parcel->order_id, 'provider_fulfillment_id' => $parcel->provider_fulfillment_id, 'kind' => $kind, 'reason' => $reason,
                'our_number' => $parcel->our_number . '-E' . (DirectErrand::where('provider_fulfillment_id', $parcel->provider_fulfillment_id)->count() + 1), 'currency' => $account->string('currency'),
                'cash' => $this->cashOf($kind, $cash, $order, $account), 'made_by' => $madeBy,
            ]);
            if ($kind !== DirectErrand::COLLECT_CASH) {
                $this->writeUnits($errand, $parcel, $units);
            }

            return $errand;
        });

        try {
            $answer = $desk->run($errand, $parcel, Order::findOrFail($errand->order_id), $account);
        } catch (ProviderUnavailableException $shut) {
            $errand->update(['state' => DirectErrand::REFUSED, 'last_error' => mb_substr($shut->getMessage(), 0, 255)]);
            throw DirectRefusal::because('direct_errand_was_not_sent', $shut->getMessage());
        }
        if ($answer->ok()) {
            $this->learn($errand, $desk->ranAs($answer), $desk);
        } else {
            $errand->update(['state' => $answer->isUnknown() ? DirectErrand::ASKED : DirectErrand::REFUSED, 'last_error' => mb_substr((string) $answer->message, 0, 255)]);
        }

        return $errand->refresh();
    }

    /** Asks the company where an errand stands, or whether one whose answer was lost is there. */
    public function refresh(DirectErrand $errand): void
    {
        $service = DirectParcel::ofShipment($errand->provider_fulfillment_id)?->service ?? throw DirectRefusal::because('direct_parcel_was_not_planned');
        $account = $this->companies->accountOrRefuse($errand->carrier_account_id, $service);
        if ($errand->state === DirectErrand::REFUSED || !$this->companies->isOpen($account, CarrierOperation::Track)) {
            return;
        }
        $desk = $this->deskOf($account);
        $seen = $desk->lookForErrand($errand, $account);
        if ($seen->isFound()) {
            $this->learn($errand, $seen->facts, $desk);
        }
    }

    /** What a person found in the company's panel: the number of an errand whose answer was lost, or that there is none. @throws DirectRefusal */
    public function settle(int $errandId, ?string $remoteId): void
    {
        $settled = DirectErrand::whereKey($errandId)->where('state', DirectErrand::ASKED)
            ->update($remoteId === null ? ['state' => DirectErrand::REFUSED] : ['state' => DirectErrand::MADE, 'remote_id' => $remoteId, 'last_error' => null]);
        if ($settled !== 1) {
            throw DirectRefusal::because('direct_errand_is_settled_already');
        }
    }

    private function deskOf(ProviderConfig $account): CompanyDesk&RunsErrands
    {
        $desk = $this->companies->desk($account);

        return $desk instanceof RunsErrands ? $desk : throw DirectRefusal::because('direct_company_has_no_such_errand');
    }

    private function cashOf(string $kind, float $cash, Order $order, ProviderConfig $account): float
    {
        if ($kind !== DirectErrand::COLLECT_CASH) {
            // What a customer gets back or pays on top of an exchange is settled by the shop's own refunds, and never at the door by this.
            return $cash === 0.0 ? 0.0 : throw DirectRefusal::because('direct_errand_moves_no_money');
        }

        return $cash > 0 && $cash <= $this->money->notAskedForYet($order, $account) ? $cash : throw DirectRefusal::because('direct_cash_is_not_owed');
    }

    /** @param array<int, int> $units */
    private function writeUnits(DirectErrand $errand, DirectParcel $parcel, array $units): void
    {
        $gone = DirectErrandUnit::query()->join('direct_errands', 'direct_errands.id', '=', 'direct_errand_units.direct_errand_id')
            ->where('direct_errands.provider_fulfillment_id', $parcel->provider_fulfillment_id)->where('direct_errands.kind', DirectErrand::TAKE_BACK)
            ->where('direct_errands.state', '!=', DirectErrand::REFUSED)
            ->where(static fn ($open) => $open->whereNull('direct_errands.status')->orWhere('direct_errands.status', '!=', FulfillmentStatus::Cancelled->value))
            ->groupBy('order_detail_id')->selectRaw('order_detail_id, sum(quantity) as units')->pluck('units', 'order_detail_id');
        $left = $parcel->units->mapWithKeys(static fn ($unit): array => [$unit->order_detail_id => $unit->quantity - (int) ($gone[$unit->order_detail_id] ?? 0)]);
        $units = array_filter($units === [] ? $left->all() : array_map(intval(...), $units), static fn (int $quantity): bool => $quantity !== 0);
        if ($units === []) {
            throw DirectRefusal::because('direct_nothing_left_to_take_back');
        }
        $known = $parcel->units->keyBy('order_detail_id');
        foreach ($units as $lineId => $quantity) {
            if ($quantity < 0 || $quantity > ($left[$lineId] ?? 0)) {
                throw DirectRefusal::because('direct_units_are_not_free', $known[$lineId]->title ?? '#' . $lineId);
            }
            // An exchange here is of like for like. Other goods have another price, and that is a sale and not an errand.
            foreach ($errand->kind === DirectErrand::EXCHANGE ? [true, false] : [true] as $goesBack) {
                $errand->units()->create(['order_detail_id' => $lineId, 'goes_back' => $goesBack, 'sku' => $known[$lineId]->company_sku ?? $known[$lineId]->sku, 'quantity' => $quantity]);
            }
        }
    }

    private function learn(DirectErrand $errand, ParcelFacts $facts, RunsErrands $desk): void
    {
        $status = $facts->word === null ? null : $desk->statusOfErrand($errand, $facts->word);
        $moves = $status !== null && ($errand->status === null || $this->machine->decide($errand->status, $status, $errand->status_read_at, now()) === FulfillmentStateMachine::APPLY);
        $errand->update(array_filter([
            'remote_id' => $errand->remote_id ?? $facts->remoteId,
            'tracking_number' => $errand->tracking_number ?? $facts->trackingNumber,
            'status_word' => $facts->word === null ? null : mb_substr($facts->word, 0, 160),
            'status' => $moves ? $status : null,
            'status_read_at' => $facts->word === null ? null : now(),
        ], static fn (mixed $value): bool => $value !== null) + ['state' => DirectErrand::MADE, 'last_error' => null]);
    }
}
