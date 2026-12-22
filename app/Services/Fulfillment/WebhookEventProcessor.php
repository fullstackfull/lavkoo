<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\EventOutcome;
use App\Jobs\Concerns\MarketOfTheWork;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentEvent;
use App\Services\Fulfillment\Contracts\HandlesWebhooks;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Data\NormalizedEvent;
use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\AppTime;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderSyncRecorder;
use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Fulfillment\Support\SecretRedactor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Inbound provider events, in two steps so the HTTP endpoint stays trivial and safe to repeat.
 *
 *  ingest()  Called by the webhook controller. Stores the event exactly once (the dedupe key is unique:
 *            a provider that retries gets the same answer and no second row) and queues processing.
 *  process() Runs from the queue. Finds OUR fulfillment, optionally confirms the claim with the provider,
 *            and hands the status to ShipmentTracker, whose state machine refuses stale and terminal moves.
 *
 * An event that matches nothing is kept, not discarded: it is retried while it is young, because the
 * reference that identifies it (a barcode we learn later) may simply not be known yet.
 *
 * An event is the word of ONE account of the carrier, the one whose secret signed it, and it keeps which one that was. It is read, confirmed
 * and applied as that account's, and it can move no shipment another account sent, whatever reference it names.
 */
class WebhookEventProcessor
{
    public const UNMATCHED_RETRY_HOURS = 24;

    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly ShipmentTracker $tracker,
        private readonly FulfillmentQueue $queue,
        private readonly ProviderSyncRecorder $sync,
    ) {
    }

    /**
     * @param array<array-key, mixed> $payload
     * @param ProviderConfig|null $signer the account whose secret the call carried; the platform-wide one where the caller names none
     * @return array{status: string, event_id: int|null}
     */
    public function ingest(ProviderIdentity $provider, string $type, array $payload, ?ProviderConfig $signer = null): array
    {
        try {
            $adapter = $this->registry->adapter($provider, $signer?->account());
        } catch (ProviderUnavailableException) {
            $adapter = null;
        }
        if (!$adapter instanceof HandlesWebhooks) {
            return ['status' => 'unsupported', 'event_id' => null];
        }

        $normalized = $adapter->normalizeWebhook($type, $payload);
        if ($normalized === null) {
            return ['status' => 'invalid', 'event_id' => null];
        }

        $this->sync->ofAccount($signer->country ?? ProviderConnectionManager::PLATFORM_WIDE)->received($provider->code(), ProviderSyncRecorder::WEBHOOKS);

        try {
            $event = ProviderFulfillmentEvent::create([
                'provider' => $provider->code(),
                'source' => 'webhook',
                'event_type' => $type,
                'dedupe_key' => $normalized->dedupeKey,
                'external_reference' => $normalized->reference('barcode'),
                'provider_status' => $normalized->providerStatus === null ? null : PiiRedactor::scrubToFit($normalized->providerStatus, 100),
                'occurred_at' => AppTime::local($normalized->occurredAt),
                'received_at' => now(),
                'outcome' => EventOutcome::RECEIVED,
                'payload' => SecretRedactor::redact($adapter->storablePayload($payload)),
            ] + ($signer === null ? [] : ShipmentAccounts::stamp($signer)));
        } catch (UniqueConstraintViolationException) {
            return ['status' => 'duplicate', 'event_id' => null];
        }

        $this->queue->dispatchEvent($event->id);

        return ['status' => 'accepted', 'event_id' => $event->id];
    }

    /** Process one stored event. Returns the outcome recorded. */
    public function process(int $eventId): string
    {
        $event = ProviderFulfillmentEvent::find($eventId);
        if ($event === null || !in_array($event->outcome, [EventOutcome::RECEIVED, EventOutcome::IGNORED_UNMATCHED], true)) {
            return $event?->outcome ?? EventOutcome::FAILED;
        }

        $provider = $this->registry->identity($event->provider);

        if ($provider === null) {
            // A stored event whose carrier this installation no longer knows: its configuration entry was
            // removed between the event arriving and this run. Nothing can be done with it, and guessing a
            // carrier would apply one carrier's status map to another's shipment.
            return $this->close($event, EventOutcome::FAILED, 'provider_no_longer_configured');
        }

        $adapter = $this->registry->adapter($provider, $event->accountOf($provider));
        if (!$adapter instanceof HandlesWebhooks) {
            return $this->close($event, EventOutcome::FAILED, 'adapter_cannot_handle_webhooks');
        }

        try {
            return $this->apply(event: $event, provider: $provider, adapter: $adapter);
        } catch (ProviderAccountMissingException) {
            // Nobody is left to confirm the claim with, and no other account may be asked about it.
            return $this->close($event, EventOutcome::FAILED, 'account_no_longer_configured');
        }
    }

    private function apply(ProviderFulfillmentEvent $event, ProviderIdentity $provider, HandlesWebhooks&ProviderAdapter $adapter): string
    {
        $normalized = $adapter->normalizeWebhook($event->event_type, (array) $event->payload);
        if ($normalized === null) {
            return $this->close($event, EventOutcome::FAILED, 'payload_not_understood');
        }

        $fulfillment = $adapter->locateFulfillment($normalized);
        if ($fulfillment === null) {
            return $this->close($event, EventOutcome::IGNORED_UNMATCHED, 'no_fulfillment_for_references');
        }
        if ($fulfillment->provider !== $provider->code()) {
            // Never apply one provider's event to another provider's fulfillment.
            return $this->close($event, EventOutcome::IGNORED_UNMATCHED, 'provider_mismatch');
        }
        if (!ShipmentAccounts::sentIt(account: $event->accountOf($provider), shipment: $fulfillment)) {
            return $this->close($event, EventOutcome::IGNORED_UNMATCHED, 'account_mismatch');
        }

        return MarketOfTheWork::runForFulfillment(
            fulfillmentId: $fulfillment->id,
            work: fn (): string => $this->applyTo(fulfillment: $fulfillment, event: $event, normalized: $normalized, adapter: $adapter),
        );
    }

    /**
     * What the event does to the shipment it was found to be about, in the market of that shipment's order: the address a provider calls, the
     * worker and the sweep all serve every country, so nothing before this point knows whose it is.
     */
    private function applyTo(
        ProviderFulfillment $fulfillment,
        ProviderFulfillmentEvent $event,
        NormalizedEvent $normalized,
        HandlesWebhooks&ProviderAdapter $adapter,
    ): string {
        $adapter->learnReferences($fulfillment, $normalized);
        $fulfillment = ProviderFulfillment::findOrFail($fulfillment->id);

        if ($normalized->informational) {
            return $this->applyInformational($event, $fulfillment, $normalized->warehouseStatus, $normalized->occurredAt);
        }

        $status = $normalized->providerStatus === null ? null : $adapter->mapStatus($normalized->providerStatus);
        if ($status === null) {
            $shown = PiiRedactor::scrubToFit((string) $normalized->providerStatus, 100);
            DB::table('provider_fulfillments')->where('id', $fulfillment->id)->update(['provider_status' => $shown, 'last_received_at' => now()]);

            return $this->close($event, EventOutcome::IGNORED_UNMAPPED, 'status_not_mapped:' . $shown, $fulfillment->id);
        }

        $confirmed = $adapter->confirmStatus($fulfillment, $normalized);
        if ($confirmed === false) {
            return $this->close($event, EventOutcome::REJECTED_UNVERIFIED, 'provider_contradicts_event', $fulfillment->id);
        }
        if ($confirmed === null) {
            // We tried to confirm it with the provider and could not. A claim we cannot check waits; it is
            // never applied on trust, and the recovery sweep re-queues it.
            $event->forceFill(['outcome_note' => 'verification_unavailable', 'provider_fulfillment_id' => $fulfillment->id])->save();

            return EventOutcome::RECEIVED;
        }

        return $this->tracker->applyProviderStatus(
            fulfillmentId: $fulfillment->id,
            incoming: $status,
            occurredAt: $normalized->occurredAt,
            source: 'webhook',
            providerStatus: $normalized->providerStatus,
            event: $event,
            extra: $normalized->meta,
            attentionNote: $normalized->note,
        );
    }

    /**
     * Re-run young events that are still waiting: ones that matched nothing (the reference that identifies
     * them may be known by now) and ones waiting for the provider to confirm their claim.
     */
    public function retryUnmatched(): int
    {
        $ids = ProviderFulfillmentEvent::query()
            ->where('received_at', '>=', now()->subHours(self::UNMATCHED_RETRY_HOURS))
            ->where(static function ($query): void {
                $query->where('outcome', EventOutcome::IGNORED_UNMATCHED)
                    ->orWhere(static fn ($waiting) => $waiting->where('outcome', EventOutcome::RECEIVED)->where('received_at', '<=', now()->subMinute()));
            })
            ->orderByDesc('id')
            ->limit(200)
            ->pluck('id');

        foreach ($ids as $id) {
            $this->process((int) $id);
        }

        return $ids->count();
    }

    private function applyInformational(ProviderFulfillmentEvent $event, ProviderFulfillment $fulfillment, ?string $warehouseStatus, mixed $occurredAt): string
    {
        // Warehouse progress (created / picked / packed) is display-only. It is never delivery.
        if ($warehouseStatus !== null) {
            $warehouseStatus = PiiRedactor::scrubToFit($warehouseStatus, 32);
            DB::table('provider_fulfillments')->where('id', $fulfillment->id)->update([
                'warehouse_status' => strtolower($warehouseStatus),
                'last_received_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $this->close($event, EventOutcome::INFORMATIONAL, 'warehouse_status:' . $warehouseStatus, $fulfillment->id);
    }

    private function close(ProviderFulfillmentEvent $event, string $outcome, string $note, ?int $fulfillmentId = null): string
    {
        $event->forceFill([
            'outcome' => $outcome,
            'outcome_note' => mb_substr($note, 0, 255),
            'provider_fulfillment_id' => $fulfillmentId ?? $event->provider_fulfillment_id,
            'processed_at' => now(),
        ])->save();

        return $outcome;
    }
}
