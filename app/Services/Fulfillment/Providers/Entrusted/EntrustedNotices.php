<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\EntrustedErrand;
use App\Models\EntrustedNotice;
use App\Models\EntrustedParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\FulfillmentQueue;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\ShipmentTracker;
use App\Services\Fulfillment\Support\AppTime;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Database\Eloquent\Builder;

/**
 * A company says that something moved. Neither of them signs what it sends, so nothing in a notice is believed: it is kept once, and it makes this shop ask
 * the company itself. A notice that is late, repeated or made up can therefore not move a parcel to where it is not.
 */
class EntrustedNotices
{
    public const MOST_TRIES = 8;

    private const PLACES_OF_A_NUMBER = ['trackingNumber', 'id', 'orderAlias', 'businessReference'];

    public function __construct(
        private readonly EntrustedCompanies $companies,
        private readonly EntrustedErrands $errands,
        private readonly ProviderRegistry $registry,
        private readonly ShipmentTracker $tracker,
        private readonly FulfillmentQueue $queue,
    ) {
    }

    /** The account this address belongs to, where it takes notices now. */
    public function listener(string $publicKey): ?ProviderConfig
    {
        $account = $this->companies->withPublicKey($publicKey);

        return $account !== null && $account->hasSecret(EntrustedCompanies::WEBHOOK_KEY) && $this->listening($account) !== [] ? $account : null;
    }

    /**
     * Bosta's courier service sends back the header it was given. Its fulfilment service documents no header at all, so what comes without one is let in to
     * be kept, since all it can do is make this shop ask.
     */
    public function mayComeFrom(ProviderConfig $account, string $authorization): bool
    {
        return ($authorization === '' && in_array(EntrustedService::Fulfilment, $this->listening($account), true)) || hash_equals((string) $account->secret(EntrustedCompanies::WEBHOOK_KEY), $authorization);
    }

    /** @param array<string, mixed> $body @return string|null kept, repeated, unknown, or null where the message names nothing */
    public function keep(ProviderConfig $account, array $body): ?string
    {
        $numbers = array_values(array_unique(array_filter(array_map(static fn (string $place): ?string => CompanyAnswer::word($body[$place] ?? null), self::PLACES_OF_A_NUMBER))));
        if ($numbers === []) {
            return null;
        }
        // Nothing is kept for a number of somebody else's: this address is open to the internet, and a table that anybody can fill is not.
        $number = $this->ours((int) $account->accountId, $numbers);
        if ($number === null) {
            return 'unknown';
        }
        $word = CompanyAnswer::word($body['state'] ?? null) ?? CompanyAnswer::word($body['status'] ?? null);
        $told = is_numeric($body['timeStamp'] ?? null) ? (int) $body['timeStamp'] : null;
        $notice = EntrustedNotice::firstOrCreate([
            'carrier_account_id' => $account->accountId,
            // One without a time of its own is told apart by the quarter of an hour it came in.
            'dedupe_key' => hash('sha256', implode('|', [$number, $word, $told ?? intdiv(now()->getTimestamp(), 900)])),
        ], [
            'remote_reference' => $number, 'status_word' => $word === null ? null : mb_substr($word, 0, 160), 'happened_at' => $told === null ? null : AppTime::fromMilliseconds($told),
        ]);
        if (!$notice->wasRecentlyCreated) {
            return 'repeated';
        }
        $this->queue->dispatchEntrustedNotice($notice->id);

        return 'kept';
    }

    public function work(int $id): void
    {
        $notice = EntrustedNotice::find($id);
        if ($notice === null || $notice->handled_at !== null || $notice->tries >= self::MOST_TRIES) {
            return;
        }
        $notice->increment('tries');
        $outcome = $this->outcomeOf($notice);
        if ($outcome !== null) {
            $notice->update(['outcome' => $outcome, 'handled_at' => now()]);
        }
    }

    /** Notices that were kept and not worked on: no worker ran, or the company did not answer the question that followed. */
    public function workOnWaiting(int $most = 50): int
    {
        $waiting = EntrustedNotice::whereNull('handled_at')->where('tries', '<', self::MOST_TRIES)->where('created_at', '<', now()->subMinute())->orderBy('id')->limit($most)->pluck('id');
        $waiting->each(fn (int $id) => rescue(fn () => $this->work($id)));

        return $waiting->count();
    }

    public function shipmentOf(int $noticeId): ?int
    {
        $notice = EntrustedNotice::find($noticeId, ['carrier_account_id', 'remote_reference']);

        return $notice === null ? null : $this->parcels($notice->carrier_account_id, [$notice->remote_reference])->value('provider_fulfillment_id');
    }

    /** @return string|null null where the company has to be asked again */
    private function outcomeOf(EntrustedNotice $notice): ?string
    {
        $errand = self::errand($notice->carrier_account_id, [$notice->remote_reference])->first();
        if ($errand !== null) {
            $this->errands->refresh($errand);

            return 'errand_read';
        }
        $parcel = $this->parcels($notice->carrier_account_id, [$notice->remote_reference])->first();
        $shipment = $parcel === null ? null : ProviderFulfillment::find($parcel->provider_fulfillment_id);
        if ($shipment === null) {
            return 'unknown_number';
        }
        // A parcel whose booking is still being looked for is settled by that, and not by a notice that overtook it.
        if ($shipment->status->isSendOutcomeUnknown()) {
            return null;
        }
        $account = $this->companies->whole($notice->carrier_account_id);
        $adapter = $account === null ? null : $this->registry->adapter($account->provider, $account->account());
        $seen = $adapter?->fetchStatus($shipment);
        if ($seen === null) {
            return null;
        }
        $status = $adapter->mapStatus($seen->providerStatus);
        if ($status === null) {
            $this->tracker->noteUnmappedStatus($shipment->id, $seen->providerStatus);

            return 'status_not_known';
        }

        return $this->tracker->applyProviderStatus($shipment->id, $status, $seen->observedAt, 'webhook', $seen->providerStatus);
    }

    /** @return list<EntrustedService> the services of the account whose messages are taken now */
    private function listening(ProviderConfig $account): array
    {
        return array_map(EntrustedCompanies::serviceOf(...), array_values(array_filter($this->companies->servicesIn($account), fn (ProviderConfig $one): bool => $this->companies->isOpen($one, CarrierOperation::ReceiveEvents))));
    }

    /** @param list<string> $numbers */
    private function ours(int $accountId, array $numbers): ?string
    {
        foreach ($numbers as $number) {
            if ($this->parcels($accountId, [$number])->exists() || self::errand($accountId, [$number])->exists()) {
                return $number;
            }
        }

        return null;
    }

    /** @param list<string> $numbers */
    private function parcels(int $accountId, array $numbers): Builder
    {
        return EntrustedParcel::where('carrier_account_id', $accountId)->where(static fn (Builder $any): Builder => $any->whereIn('remote_id', $numbers)->orWhereIn('our_number', $numbers));
    }

    /** @param list<string> $numbers */
    private static function errand(int $accountId, array $numbers): Builder
    {
        return EntrustedErrand::where('carrier_account_id', $accountId)
            ->where(static fn (Builder $any): Builder => $any->whereIn('remote_id', $numbers)->orWhereIn('our_number', $numbers)->orWhereIn('tracking_number', $numbers));
    }
}
