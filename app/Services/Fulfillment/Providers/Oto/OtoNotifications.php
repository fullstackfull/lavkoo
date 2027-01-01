<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoAccount;
use App\Models\OtoNotification;
use App\Models\OtoParcel;
use App\Models\OtoReturn;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\FulfillmentQueue;
use App\Services\Fulfillment\ShipmentTracker;
use App\Services\Fulfillment\Support\AppTime;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Carbon;

/**
 * What OTO tells the shop by itself.
 *
 * Its signature covers three things, the number of the order, the status and the time (docs.tryoto.com/api-reference, Webhook events and payloads, read
 * 2027-01-01). Only those are believed, and only those are kept. A tracking number, a price, a driver or an address in the same message could have been
 * changed on the way, so what matters of it is asked of OTO. Two kinds are a hint and no more: OTO shows `newOrders` without a signature, and signs
 * a `shipmentError` over a status its message does not contain.
 */
class OtoNotifications
{
    public const KINDS = ['orderStatus', 'shipmentError', 'newOrders', 'walletTransaction'];
    public const MOST_TRIES = 8;

    private const SIGNED = ['orderStatus', 'walletTransaction'];
    private const MOST_AHEAD_MINUTES = 5;
    private const MOST_LATE_HOURS = 24;

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoBooking $booking,
        private readonly OtoReturns $returns,
        private readonly ShipmentTracker $tracker,
        private readonly FulfillmentQueue $queue,
    ) {
    }

    /** The account this address belongs to, where it takes such messages now. */
    public function listener(string $publicKey, string $kind): ?ProviderConfig
    {
        $account = OtoSchema::ready() ? OtoAccount::where('public_key', $publicKey)->where('enabled', true)->first() : null;
        $config = $account === null ? null : $this->accounts->configOf($account);

        return $config !== null && $this->accounts->isOpen($config, $kind === 'walletTransaction' ? OtoSwitch::Collecting : OtoSwitch::Tracking) ? $config : null;
    }

    /** @param array<string, mixed> $body */
    public function isFromOto(ProviderConfig $account, string $kind, string $authorization, array $body): bool
    {
        $expected = $account->secret(OtoAccounts::WEBHOOK_AUTHORIZATION);
        if ($expected === null || !hash_equals($expected, $authorization)) {
            return false;
        }

        return !in_array($kind, self::SIGNED, true) || $this->isSigned($account, $kind, $body);
    }

    /**
     * @param array<string, mixed> $body
     * @return string|null kept, repeated, or null where the message does not say what it must
     */
    public function keep(ProviderConfig $account, string $kind, array $body): ?string
    {
        $reference = self::word($kind === 'newOrders' ? ($body['order']['incrementId'] ?? null) : ($body['orderId'] ?? null));
        $at = is_numeric($body['timestamp'] ?? null) ? AppTime::fromMilliseconds($body['timestamp']) : null;
        if ($reference === null || $at === null || $at->gt(now()->addMinutes(self::MOST_AHEAD_MINUTES))) {
            return null;
        }
        $word = self::word(match ($kind) {
            'walletTransaction' => $body['transactionStatus'] ?? null,
            'orderStatus' => $body['status'] ?? null,
            default => null,
        });
        $row = OtoNotification::firstOrCreate([
            'oto_account_id' => $account->accountId,
            'dedupe_key' => hash('sha256', implode('|', [$kind, $reference, $word, (string) $body['timestamp']])),
        ], [
            'kind' => $kind, 'order_reference' => mb_substr($reference, 0, 120), 'status_word' => $word === null ? null : mb_substr($word, 0, 60), 'happened_at' => $at,
            'is_signed' => in_array($kind, self::SIGNED, true),
        ]);
        if (!$row->wasRecentlyCreated) {
            return 'repeated';
        }
        $this->queue->dispatchOtoNotification($row->id);

        return 'kept';
    }

    public function work(int $id): void
    {
        $row = OtoNotification::find($id);
        if ($row === null || $row->handled_at !== null || $row->tries >= self::MOST_TRIES) {
            return;
        }
        $row->increment('tries');
        $account = $this->accounts->account($row->oto_account_id);
        if ($account === null || !$account->enabled) {
            return;
        }
        $row->update(['outcome' => $this->outcomeOf($row, $account), 'handled_at' => now()]);
    }

    /** Messages that were kept and never worked on: the worker was down, or OTO did not answer the question that followed. */
    public function workOnWaiting(int $most = 100): int
    {
        $waiting = OtoNotification::whereNull('handled_at')->where('tries', '<', self::MOST_TRIES)->where('created_at', '<', now()->subMinute())->orderBy('id')->limit($most)->pluck('id');
        $waiting->each(fn (int $id) => rescue(fn () => $this->work($id)));

        return $waiting->count();
    }

    private function outcomeOf(OtoNotification $row, ProviderConfig $account): string
    {
        // The money of an account is read from OTO by whoever settles it; the amount in the message is not covered by its signature.
        if ($row->kind === 'walletTransaction') {
            return OtoMoneyNotices::WAITS;
        }
        $return = OtoReturn::where('oto_account_id', $account->accountId)->where('return_reference', $row->order_reference)->first();
        if ($return !== null) {
            $this->returns->refresh($return);

            return 'return_read';
        }
        $parcel = OtoParcel::where('oto_account_id', $account->accountId)->where('order_number', $row->order_reference)->first();
        $shipment = $parcel === null ? null : ProviderFulfillment::find($parcel->provider_fulfillment_id);
        if ($shipment === null) {
            return $row->kind === 'newOrders' ? 'not_an_order_of_ours' : 'unknown_order';
        }

        return match ($row->kind) {
            'newOrders' => 'our_own_order',
            'shipmentError' => $this->refusedByTheCarrier($shipment, $parcel, $account),
            default => $this->moved($row, $shipment, $parcel, $account),
        };
    }

    private function moved(OtoNotification $row, ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): string
    {
        // A parcel whose sending is still being looked for is settled by that, and not by a message that overtook it.
        if ($shipment->status->isSendOutcomeUnknown()) {
            return 'sending_is_being_settled';
        }
        $status = OtoStatusMap::map((string) $row->status_word);
        if ($status === null) {
            $this->tracker->noteUnmappedStatus($shipment->id, (string) $row->status_word);
        } elseif ($row->happened_at->gt(now()->subHours(self::MOST_LATE_HOURS))) {
            $this->tracker->applyProviderStatus($shipment->id, $status, $row->happened_at, 'webhook', $row->status_word);
        }
        if (!$shipment->refresh()->isTerminal()) {
            $this->booking->status($shipment, $parcel, $account);
        }

        return $status === null ? 'status_not_known' : 'applied';
    }

    private function refusedByTheCarrier(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): string
    {
        if (!$this->booking->carrierRefused($shipment, $parcel, $account)) {
            return 'refusal_not_confirmed';
        }
        $this->tracker->applyProviderStatus($shipment->id, OtoStatusMap::map(OtoStatusMap::SHIPMENT_NOT_MADE), Carbon::now(), 'webhook', OtoStatusMap::SHIPMENT_NOT_MADE);

        return 'refusal_confirmed';
    }

    /** @param array<string, mixed> $body */
    private function isSigned(ProviderConfig $account, string $kind, array $body): bool
    {
        $secret = $account->secret(OtoAccounts::WEBHOOK_SECRET);
        $parts = array_map(self::word(...), [$body['orderId'] ?? null, $body[$kind === 'walletTransaction' ? 'transactionStatus' : 'status'] ?? null, $body['timestamp'] ?? null]);
        if ($secret === null || in_array(null, $parts, true) || !is_string($body['signature'] ?? null)) {
            return false;
        }

        return hash_equals(base64_encode(hash_hmac('sha256', implode(':', $parts), $secret, true)), $body['signature']);
    }

    private static function word(mixed $value): ?string
    {
        $word = is_scalar($value) ? trim((string) $value) : '';

        return $word === '' ? null : $word;
    }
}
