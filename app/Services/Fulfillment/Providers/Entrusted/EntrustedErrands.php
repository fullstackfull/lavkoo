<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\EntrustedErrand;
use App\Models\EntrustedErrandUnit;
use App\Models\EntrustedParcel;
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
class EntrustedErrands
{
    private const OPERATIONS = [
        EntrustedErrand::TAKE_BACK => CarrierOperation::BookReturn, EntrustedErrand::EXCHANGE => CarrierOperation::BookExchange, EntrustedErrand::COLLECT_CASH => CarrierOperation::BookParcel,
    ];
    private const WITH_THE_CUSTOMER = [FulfillmentStatus::Delivered, FulfillmentStatus::PartiallyDelivered];

    public function __construct(
        private readonly EntrustedCompanies $companies,
        private readonly EntrustedMoney $money,
        private readonly FulfillmentStateMachine $machine,
    ) {
    }

    /**
     * @param array<int, int> $units how many of each order line go back; empty for all that are still with the customer
     * @param float $cash what the customer pays at the door, for an errand that collects it and for no other
     * @throws EntrustedRefusal where nothing was asked
     */
    public function send(int $fulfillmentId, string $kind, array $units = [], ?string $reason = null, float $cash = 0.0, ?int $madeBy = null): EntrustedErrand
    {
        $parcel = EntrustedParcel::ofShipment($fulfillmentId) ?? throw EntrustedRefusal::because('entrusted_parcel_was_not_planned');
        $operation = self::OPERATIONS[$kind] ?? throw EntrustedRefusal::because('entrusted_company_has_no_such_errand');
        $account = $this->companies->accountOrRefuse($parcel->carrier_account_id, $parcel->service);
        $desk = $this->deskOf($account);
        if (!in_array($kind, $desk->errands(), true)) {
            throw EntrustedRefusal::because('entrusted_company_has_no_such_errand');
        }
        $this->companies->mustBeOpen($account, $operation);
        $this->companies->mustBook($account, to: $account->country, cash: $cash);
        $refusal = $desk->cannotRun($kind, $parcel);
        if ($refusal !== null) {
            throw EntrustedRefusal::because($refusal);
        }
        if ($desk->reasons($kind) !== [] && !in_array($reason, $desk->reasons($kind), true)) {
            throw EntrustedRefusal::because('entrusted_reason_is_missing');
        }

        $errand = DB::transaction(function () use ($parcel, $kind, $units, $reason, $cash, $madeBy, $account): EntrustedErrand {
            $order = Order::whereKey($parcel->order_id)->lockForUpdate()->firstOrFail();
            if (!in_array($parcel->fulfillment->status, self::WITH_THE_CUSTOMER, true)) {
                throw EntrustedRefusal::because('entrusted_parcel_is_not_with_the_customer');
            }
            $errand = EntrustedErrand::create([
                'carrier_account_id' => $parcel->carrier_account_id, 'order_id' => $parcel->order_id, 'provider_fulfillment_id' => $parcel->provider_fulfillment_id, 'kind' => $kind, 'reason' => $reason,
                'our_number' => $parcel->our_number . '-E' . (EntrustedErrand::where('provider_fulfillment_id', $parcel->provider_fulfillment_id)->count() + 1), 'currency' => $account->string('currency'),
                'cash' => $this->cashOf($kind, $cash, $order, $account), 'made_by' => $madeBy,
            ]);
            if ($kind !== EntrustedErrand::COLLECT_CASH) {
                $this->writeUnits($errand, $parcel, $units);
            }

            return $errand;
        });

        try {
            $answer = $desk->run($errand, $parcel, Order::findOrFail($errand->order_id), $account);
        } catch (ProviderUnavailableException $shut) {
            $errand->update(['state' => EntrustedErrand::REFUSED, 'last_error' => mb_substr($shut->getMessage(), 0, 255)]);
            throw EntrustedRefusal::because('entrusted_errand_was_not_sent', $shut->getMessage());
        }
        if ($answer->ok()) {
            $this->learn($errand, $desk->ranAs($answer), $desk);
        } else {
            $errand->update(['state' => $answer->isUnknown() ? EntrustedErrand::ASKED : EntrustedErrand::REFUSED, 'last_error' => mb_substr((string) $answer->message, 0, 255)]);
        }

        return $errand->refresh();
    }

    /** Asks the company where an errand stands, or whether one whose answer was lost is there. */
    public function refresh(EntrustedErrand $errand): void
    {
        $service = EntrustedParcel::ofShipment($errand->provider_fulfillment_id)?->service ?? throw EntrustedRefusal::because('entrusted_parcel_was_not_planned');
        $account = $this->companies->accountOrRefuse($errand->carrier_account_id, $service);
        if ($errand->state === EntrustedErrand::REFUSED || !$this->companies->isOpen($account, CarrierOperation::Track)) {
            return;
        }
        $desk = $this->deskOf($account);
        $seen = $desk->lookForErrand($errand, $account);
        if ($seen->isFound()) {
            $this->learn($errand, $seen->facts, $desk);
        }
    }

    /** What a person found in the company's panel: the number of an errand whose answer was lost, or that there is none. @throws EntrustedRefusal */
    public function settle(int $errandId, ?string $remoteId): void
    {
        $settled = EntrustedErrand::whereKey($errandId)->where('state', EntrustedErrand::ASKED)
            ->update($remoteId === null ? ['state' => EntrustedErrand::REFUSED] : ['state' => EntrustedErrand::MADE, 'remote_id' => $remoteId, 'last_error' => null]);
        if ($settled !== 1) {
            throw EntrustedRefusal::because('entrusted_errand_is_settled_already');
        }
    }

    private function deskOf(ProviderConfig $account): CompanyDesk&RunsErrands
    {
        $desk = $this->companies->desk($account);

        return $desk instanceof RunsErrands ? $desk : throw EntrustedRefusal::because('entrusted_company_has_no_such_errand');
    }

    private function cashOf(string $kind, float $cash, Order $order, ProviderConfig $account): float
    {
        if ($kind !== EntrustedErrand::COLLECT_CASH) {
            // What a customer gets back or pays on top of an exchange is settled by the shop's own refunds, and never at the door by this.
            return $cash === 0.0 ? 0.0 : throw EntrustedRefusal::because('entrusted_errand_moves_no_money');
        }

        return $cash > 0 && $cash <= $this->money->notAskedForYet($order, $account) ? $cash : throw EntrustedRefusal::because('entrusted_cash_is_not_owed');
    }

    /** @param array<int, int> $units */
    private function writeUnits(EntrustedErrand $errand, EntrustedParcel $parcel, array $units): void
    {
        $gone = EntrustedErrandUnit::query()->join('entrusted_errands', 'entrusted_errands.id', '=', 'entrusted_errand_units.entrusted_errand_id')
            ->where('entrusted_errands.provider_fulfillment_id', $parcel->provider_fulfillment_id)->where('entrusted_errands.kind', EntrustedErrand::TAKE_BACK)
            ->where('entrusted_errands.state', '!=', EntrustedErrand::REFUSED)
            ->where(static fn ($open) => $open->whereNull('entrusted_errands.status')->orWhere('entrusted_errands.status', '!=', FulfillmentStatus::Cancelled->value))
            ->groupBy('order_detail_id')->selectRaw('order_detail_id, sum(quantity) as units')->pluck('units', 'order_detail_id');
        $left = $parcel->units->mapWithKeys(static fn ($unit): array => [$unit->order_detail_id => $unit->quantity - (int) ($gone[$unit->order_detail_id] ?? 0)]);
        $units = array_filter($units === [] ? $left->all() : array_map(intval(...), $units), static fn (int $quantity): bool => $quantity !== 0);
        if ($units === []) {
            throw EntrustedRefusal::because('entrusted_nothing_left_to_take_back');
        }
        $known = $parcel->units->keyBy('order_detail_id');
        foreach ($units as $lineId => $quantity) {
            if ($quantity < 0 || $quantity > ($left[$lineId] ?? 0)) {
                throw EntrustedRefusal::because('entrusted_units_are_not_free', $known[$lineId]->title ?? '#' . $lineId);
            }
            // An exchange here is of like for like. Other goods have another price, and that is a sale and not an errand.
            foreach ($errand->kind === EntrustedErrand::EXCHANGE ? [true, false] : [true] as $goesBack) {
                $errand->units()->create(['order_detail_id' => $lineId, 'goes_back' => $goesBack, 'sku' => $known[$lineId]->company_sku ?? $known[$lineId]->sku, 'quantity' => $quantity]);
            }
        }
    }

    private function learn(EntrustedErrand $errand, ParcelFacts $facts, RunsErrands $desk): void
    {
        $status = $facts->word === null ? null : $desk->statusOfErrand($errand, $facts->word);
        $moves = $status !== null && ($errand->status === null || $this->machine->decide($errand->status, $status, $errand->status_read_at, now()) === FulfillmentStateMachine::APPLY);
        $errand->update(array_filter([
            'remote_id' => $errand->remote_id ?? $facts->remoteId,
            'tracking_number' => $errand->tracking_number ?? $facts->trackingNumber,
            'status_word' => $facts->word === null ? null : mb_substr($facts->word, 0, 160),
            'status' => $moves ? $status : null,
            'status_read_at' => $facts->word === null ? null : now(),
        ], static fn (mixed $value): bool => $value !== null) + ['state' => EntrustedErrand::MADE, 'last_error' => null]);
    }
}
