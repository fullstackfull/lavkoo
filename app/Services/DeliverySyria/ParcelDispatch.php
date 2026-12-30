<?php

namespace App\Services\DeliverySyria;

use App\Jobs\Concerns\MarketOfTheWork;
use App\Models\DeliverySyriaParcel;
use App\Models\Order;
use App\Services\Payments\WhatTheCourierCollects;
use App\Support\AfterTheAnswer;
use App\Support\WorkForTheClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Sends the parcels of the courier Delivery Syria: once each, never while a customer waits, and never before the money that has to come first.
 *
 * The parcel is written down when the order is placed and sent by the queue afterwards; on the `sync` driver after the answer has gone out, or by
 * the clock where the server cannot close the answer first ({@see WorkForTheClock}). Its
 * row is the lock: whoever turns it from "waits to be sent" into "is being sent" sends it, and nobody else can. A courier that cannot be reached
 * is tried again by the clock (`fulfillment:recover`, every minute); one that says no is not, and the order's page shows what it said. The invoice
 * number is the order's own on every try, and the courier takes a number only once: see {@see NumberOfAParcel} for a parcel whose answer was lost.
 */
class ParcelDispatch
{
    /** Minutes to the next try, after the first, the second and so on; the one after the last has failed. */
    private const PAUSES = [2, 10, 30, 120, 360];

    /** A try nobody heard from again: longer than the call's own time limit by far, so the process that made it is gone. */
    private const FORGOTTEN_AFTER_MINUTES = 10;

    /** Due so long and never tried: neither a worker nor the clock came for it. */
    private const LEFT_LYING_AFTER_MINUTES = 15;

    /** Tries of one pass of the clock, which wakes every minute: a courier that does not answer costs each its whole time limit. */
    private const TRIES_AT_ONE_TIME = 5;

    private const RELEASED_AT_ONE_TIME = 100;

    private const OVER = ['canceled', 'returned', 'failed', 'delivered'];

    public function __construct(
        private readonly DeliverySyriaClient $client,
        private readonly DeliverySyriaConfigService $config,
        private readonly ParcelOfAnOrder $parcels,
        private readonly NumberOfAParcel $numbers,
    ) {
    }

    /** Whether the row can say how far its sending is; false until the migration has run. */
    public static function isRecorded(): bool
    {
        return Schema::hasTable('delivery_syria_parcels') && Schema::hasColumn('delivery_syria_parcels', 'dispatch_state');
    }

    /** @param list<int|string> $orderIds orders just committed by the checkout */
    public function ordersPlaced(array $orderIds): void
    {
        if (!$this->config->isReadyForOutbound()) {
            return;
        }

        foreach ($orderIds as $orderId) {
            $this->safely(orderId: $orderId, work: fn () => $this->writeDown(order: Order::find($orderId)));
        }
    }

    /** The payment of an order was written: the parcel that waited for it goes. */
    public function paymentWritten(int|string $orderId): void
    {
        $this->safely(orderId: $orderId, work: function () use ($orderId): void {
            if (self::isRecorded() && $this->release(orderId: (int) $orderId)) {
                $this->handOn(orderId: (int) $orderId);
            }
        });
    }

    /** The same for a process that serves no market of its own: a queue worker and the clock. */
    public function sendInTheMarketOfItsOrder(int $orderId): void
    {
        $this->safely(orderId: $orderId, work: fn () => MarketOfTheWork::runForOrder(orderId: $orderId, work: fn () => $this->send(orderId: $orderId)));
    }

    /** One try at the parcel of an order the checkout wrote down. Whoever comes second finds nothing to do. */
    public function send(int $orderId): void
    {
        $order = Order::find($orderId);
        $method = $order === null || $this->isNoLongerOurs(order: $order) ? null : $this->parcels->methodOf(order: $order);

        if ($method === null || !$this->mayLeave(order: $order)) {
            $this->standDown(orderId: $orderId, waits: $method !== null);

            return;
        }

        if ($this->claim(orderId: $orderId, from: [DeliverySyriaParcel::QUEUED])) {
            $this->sendClaimed(
                order: $order,
                governorate: $this->parcels->governorateOf(order: $order),
                weight: $this->parcels->weightOf(order: $order),
                deliveryCost: (float) $method->cost,
            );
        }
    }

    /**
     * The parcel a person of the administration sends, with the governorate and the weight they chose.
     *
     * @return array{success: bool, message: string, refused?: bool, wallet_status?: mixed}
     */
    public function sendByHand(Order $order, string $governorate, float $weight, float $deliveryCost): array
    {
        if (DeliverySyriaParcel::where('invoice_no', (string) $order->id)->first()?->isWithTheCourier()) {
            return ['success' => false, 'refused' => true, 'message' => translate('this_order_has_already_been_dispatched_to_delivery_syria')];
        }

        if (!$this->mayLeave(order: $order)) {
            return ['success' => false, 'refused' => true, 'message' => translate('this_parcel_waits_until_the_payment_of_the_order_is_confirmed')];
        }

        $this->remember(order: $order, state: DeliverySyriaParcel::QUEUED);

        if (!$this->claim(orderId: $order->id, from: DeliverySyriaParcel::NOT_WITH_THE_COURIER)) {
            return ['success' => false, 'refused' => true, 'message' => translate('this_parcel_is_being_sent_to_the_courier_right_now')];
        }

        return $this->sendClaimed(order: $order, governorate: $governorate, weight: $weight, deliveryCost: $deliveryCost, mayBeTriedAgain: false);
    }

    /** What the clock does: lets go what was paid for since, takes up what was left lying, sends what is due, and looks for the numbers that are missing. Returns how many tries it made. */
    public function sendWaiting(): int
    {
        if (!$this->config->isReadyForOutbound() || !self::isRecorded()) {
            return 0;
        }

        DeliverySyriaParcel::where('dispatch_state', DeliverySyriaParcel::SENDING)
            ->where('claimed_at', '<', now()->subMinutes(self::FORGOTTEN_AFTER_MINUTES))
            ->update(['dispatch_state' => DeliverySyriaParcel::QUEUED, 'next_attempt_at' => now()]);

        // Written down before the row could say how far it is, and not sent then: no parcel of an earlier version stands here without its governorate.
        DeliverySyriaParcel::whereNull(['dispatch_state', 'parcel_id', 'tracking_number', 'courier_status', 'governorate'])
            ->update(['dispatch_state' => DeliverySyriaParcel::WAITS_FOR_PAYMENT, 'attempts' => 1]);

        foreach ($this->idsOfThoseWaitingForAPaymentThatCame() as $orderId) {
            $this->release(orderId: $orderId);
        }

        $due = DeliverySyriaParcel::where('dispatch_state', DeliverySyriaParcel::QUEUED)->where('next_attempt_at', '<=', now())
            ->orderBy('next_attempt_at')->limit(self::TRIES_AT_ONE_TIME)->pluck('order_id');

        foreach ($due as $orderId) {
            $this->sendInTheMarketOfItsOrder(orderId: (int) $orderId);
        }

        $this->numbers->lookForThoseUnknown();

        return $due->count();
    }

    /** @return Collection<int, DeliverySyriaParcel> what the administration has to look at: failed for good first, then what is tried again or was fetched by nobody */
    public function thatDidNotGo(): Collection
    {
        return !self::isRecorded() ? new Collection() : DeliverySyriaParcel::where('dispatch_state', DeliverySyriaParcel::FAILED)
            ->orWhere(static fn (Builder $again): Builder => $again->where('dispatch_state', DeliverySyriaParcel::QUEUED)->where(
                static fn (Builder $tried): Builder => $tried->where('attempts', '>', 0)->orWhere('next_attempt_at', '<', now()->subMinutes(self::LEFT_LYING_AFTER_MINUTES)),
            ))
            ->orderBy('dispatch_state')->latest('id')->limit(50)->get();
    }

    private function writeDown(?Order $order): void
    {
        if ($order === null || $this->parcels->methodOf(order: $order) === null) {
            return;
        }

        $mayLeave = $this->mayLeave(order: $order);
        $isNew = $this->remember(order: $order, state: $mayLeave ? DeliverySyriaParcel::QUEUED : DeliverySyriaParcel::WAITS_FOR_PAYMENT);

        if ($mayLeave && $isNew) {
            $this->handOn(orderId: $order->id);
        }
    }

    /** True where the parcel was not known yet. The number of the invoice is unique, so of two submits of one basket one is first. */
    private function remember(Order $order, string $state): bool
    {
        $row = ['order_id' => $order->id, 'invoice_no' => (string) $order->id, 'created_at' => now(), 'updated_at' => now()];
        // The clock leaves a new row to the queue for a moment and takes it up where no worker does.
        $progress = self::isRecorded() ? ['dispatch_state' => $state, 'next_attempt_at' => now()->addMinutes(self::PAUSES[0])] : [];

        return DeliverySyriaParcel::query()->insertOrIgnore($row + $progress) === 1;
    }

    private function handOn(int $orderId): void
    {
        if (self::isRecorded() && WorkForTheClock::isExpected(task: WorkForTheClock::SENDS_THE_PARCELS)) {
            DeliverySyriaParcel::where('invoice_no', (string) $orderId)->where('dispatch_state', DeliverySyriaParcel::QUEUED)->update(['next_attempt_at' => now()]);

            return;
        }

        if (WorkForTheClock::hasNoWorker()) {
            AfterTheAnswer::run(fn () => $this->send(orderId: $orderId));

            return;
        }

        dispatch(static fn () => app(self::class)->sendInTheMarketOfItsOrder(orderId: $orderId))->afterCommit();
    }

    private function mayLeave(Order $order): bool
    {
        return WhatTheCourierCollects::theParcelMayLeave(order: $order) || $this->config->sendsBeforeThePaymentIsConfirmed();
    }

    /** Closed, or given to a rider or another company by hand while the parcel waited. */
    private function isNoLongerOurs(Order $order): bool
    {
        return in_array($order->order_status, self::OVER, true) || !empty($order->delivery_man_id) || !empty($order->delivery_type);
    }

    /** @param list<string> $from */
    private function claim(int $orderId, array $from): bool
    {
        $row = DeliverySyriaParcel::where('invoice_no', (string) $orderId)->whereNull('parcel_id');

        if (!self::isRecorded()) {
            return $row->exists();
        }

        return $row->where(static fn (Builder $states): Builder => $states->whereIn('dispatch_state', $from)
            ->when($from !== [DeliverySyriaParcel::QUEUED], static fn (Builder $older): Builder => $older->orWhereNull('dispatch_state')))
            ->update(['dispatch_state' => DeliverySyriaParcel::SENDING, 'claimed_at' => now(), 'attempts' => DB::raw('attempts + 1')]) === 1;
    }

    /** @return array{success: bool, message: string, wallet_status?: mixed} */
    private function sendClaimed(Order $order, string $governorate, float $weight, float $deliveryCost, bool $mayBeTriedAgain = true): array
    {
        try {
            $answer = $this->client->createParcel($this->parcels->payload(order: $order, governorate: $governorate, weight: $weight, deliveryCost: $deliveryCost));
        } catch (Throwable $failure) {
            report($failure);
            $answer = ['success' => false, 'message' => class_basename($failure)];
        }
        $answer = $this->asTheCourierHoldsIt(orderId: $order->id, answer: $answer);

        empty($answer['success'])
            ? $this->itFailed(orderId: $order->id, message: (string) $answer['message'], mayBeTriedAgain: $mayBeTriedAgain && ($answer['is_worth_another_try'] ?? false))
            : $this->itIsWithTheCourier(order: $order, answer: $answer, governorate: $governorate, weight: $weight, deliveryCost: $deliveryCost);

        return $answer;
    }

    /**
     * An invoice number the courier knows already, after an earlier try of ours: that try arrived and its answer was lost. The parcel is with the
     * courier, under the number its list gives or under none yet.
     *
     * @param array<string, mixed> $answer
     * @return array<string, mixed>
     */
    private function asTheCourierHoldsIt(int $orderId, array $answer): array
    {
        if (!empty($answer['success']) || ($answer['is_worth_another_try'] ?? false) || !self::isRecorded() || !NumberOfAParcel::saysItIsKnown(message: (string) $answer['message'])
            || DeliverySyriaParcel::where('invoice_no', (string) $orderId)->where('attempts', '>', 1)->doesntExist()) {
            return $answer;
        }

        return ['success' => true, 'message' => translate('the_courier_has_this_parcel_already_from_an_earlier_try')] + ($this->numbers->lookUp(invoiceNo: (string) $orderId) ?? []);
    }

    /** @param array<string, mixed> $answer */
    private function itIsWithTheCourier(Order $order, array $answer, string $governorate, float $weight, float $deliveryCost): void
    {
        $this->numbers->write(orderId: $order->id, trackingNumber: empty($answer['tracking_number']) ? null : (string) $answer['tracking_number'], columns: [
            'parcel_id' => $answer['parcel_id'] ?? null,
            'wallet_status' => $answer['wallet_status'] ?? null,
            'delivery_charge' => $answer['calculation']['calculated_delivery_charge'] ?? $deliveryCost,
            'company_type' => $answer['calculation']['company_type'] ?? null,
            'governorate' => $governorate,
            'weight' => $weight,
        ]);
    }

    private function itFailed(int $orderId, string $message, bool $mayBeTriedAgain): void
    {
        Log::error('Delivery Syria: parcel creation failed', ['order_id' => $orderId, 'message' => $message]);

        if (!self::isRecorded()) {
            return;
        }

        $parcel = DeliverySyriaParcel::where('invoice_no', (string) $orderId)->first();
        $pause = $mayBeTriedAgain ? (self::PAUSES[$parcel->attempts - 1] ?? null) : null;

        $parcel->update([
            'dispatch_state' => $pause === null ? DeliverySyriaParcel::FAILED : DeliverySyriaParcel::QUEUED,
            'next_attempt_at' => $pause === null ? null : now()->addMinutes($pause),
            'last_error' => mb_substr($message, 0, 250),
        ]);
    }

    /** A parcel that does not go: its order is closed or taken over, or its payment is open again. */
    private function standDown(int $orderId, bool $waits): void
    {
        if (self::isRecorded()) {
            DeliverySyriaParcel::where('invoice_no', (string) $orderId)->where('dispatch_state', DeliverySyriaParcel::QUEUED)
                ->update(['dispatch_state' => $waits ? DeliverySyriaParcel::WAITS_FOR_PAYMENT : DeliverySyriaParcel::NOT_NEEDED, 'next_attempt_at' => null]);
        }
    }

    private function release(int $orderId): bool
    {
        $order = Order::find($orderId);

        return $order !== null && $this->mayLeave(order: $order)
            && DeliverySyriaParcel::where('invoice_no', (string) $orderId)->where('dispatch_state', DeliverySyriaParcel::WAITS_FOR_PAYMENT)
                ->update(['dispatch_state' => DeliverySyriaParcel::QUEUED, 'next_attempt_at' => now()]) === 1;
    }

    /** @return list<int> */
    private function idsOfThoseWaitingForAPaymentThatCame(): array
    {
        return DeliverySyriaParcel::where('dispatch_state', DeliverySyriaParcel::WAITS_FOR_PAYMENT)
            ->when(
                !$this->config->sendsBeforeThePaymentIsConfirmed(),
                static fn (Builder $waiting): Builder => $waiting->whereIn('order_id', Order::query()->where('payment_status', 'paid')->select('id')),
            )
            ->orderBy('id')->limit(self::RELEASED_AT_ONE_TIME)->pluck('order_id')->all();
    }

    /** The order stands whatever the courier or this row does. */
    private function safely(int|string $orderId, callable $work): void
    {
        try {
            $work();
        } catch (Throwable $failure) {
            Log::error('Delivery Syria: the parcel of an order was not taken up', ['order_id' => $orderId, 'message' => $failure->getMessage()]);
        }
    }
}
