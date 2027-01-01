<?php

namespace App\Services\Payments\Gateways\Notifications;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentNotice;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use UnexpectedValueException;

/** The notices of the providers, one row for one thing that was said to one account, however often it is delivered. */
final class PaymentNotices
{
    private const LONGEST_REFERENCE = 191;

    public function isReady(): bool
    {
        return Schema::hasTable('payment_notices');
    }

    public function keep(AccountInUse $account, Notice $notice): PaymentNotice
    {
        $said = [
            'gateway' => $account->gateway,
            'event' => $notice->event,
            'event_id' => $notice->eventId,
            'provider_reference' => $notice->providerReference,
            'our_reference' => $notice->ourReference,
            'refund_reference' => $notice->refundReference,
        ];
        foreach ($said as $name => $value) {
            // A reference that was cut would be the reference of something else.
            if (strlen((string) $value) > self::LONGEST_REFERENCE) {
                throw new UnexpectedValueException("The {$name} of a notification is longer than any reference.");
            }
        }
        $says = $notice->says === null ? null : $this->asStored(answer: $notice->says);

        $kept = PaymentNotice::query()->createOrFirst(
            ['fingerprint' => hash('sha256', (string) json_encode([$account->id, $said, $says], JSON_THROW_ON_ERROR))],
            [
                ...$said,
                'payment_gateway_account_id' => $account->id,
                'says' => $says,
                'state' => $notice->refundReference === null ? PaymentNotice::WAITING : PaymentNotice::WAITING_FOR_REFUNDS,
            ],
        );
        if (!$kept->wasRecentlyCreated) {
            $kept->newQuery()->whereKey($kept->id)->increment('deliveries');
        }

        return $kept;
    }

    public function asNotice(PaymentNotice $kept): Notice
    {
        $says = $kept->says;

        return new Notice(
            event: $kept->event,
            eventId: $kept->event_id,
            providerReference: $kept->provider_reference,
            ourReference: $kept->our_reference,
            refundReference: $kept->refund_reference,
            says: $says === null ? null : new ProviderAnswer(
                state: PaymentState::from($says['state']),
                reference: $says['reference'],
                units: $says['units'],
                currency: $says['currency'],
                externalMerchant: $says['external_merchant'],
                ourReference: $says['our_reference'],
                keep: $says['keep'],
            ),
        );
    }

    public function heard(PaymentNotice $kept): void
    {
        $this->mark(kept: $kept, state: PaymentNotice::HEARD, reason: null);
    }

    /** One that was heard by another delivery of it in the meantime stays heard. */
    public function waits(PaymentNotice $kept, string $reason, int $mostTries): void
    {
        $this->mark(kept: $kept, state: $kept->tries + 1 >= $mostTries ? PaymentNotice::GIVEN_UP : PaymentNotice::WAITING, reason: $reason);
    }

    /** @return Collection<int, PaymentNotice> the oldest first */
    public function waiting(int $limit, int $minutesSinceTheLastTry): Collection
    {
        return PaymentNotice::query()
            ->where('state', PaymentNotice::WAITING)
            ->where('updated_at', '<=', now()->subMinutes($minutesSinceTheLastTry))
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    private function mark(PaymentNotice $kept, string $state, ?string $reason): void
    {
        PaymentNotice::query()
            ->whereKey($kept->id)
            ->when($state !== PaymentNotice::HEARD, static fn ($query) => $query->where('state', '!=', PaymentNotice::HEARD))
            ->update(['state' => $state, 'waits_for' => $reason, 'tries' => $kept->tries + 1]);
    }

    /** @return array<string, mixed> without the provider's own words, which may name a customer, and without an address to send anybody to */
    private function asStored(ProviderAnswer $answer): array
    {
        return [
            'state' => $answer->state->value,
            'reference' => $answer->reference,
            'units' => $answer->units,
            'currency' => $answer->currency,
            'external_merchant' => $answer->externalMerchant,
            'our_reference' => $answer->ourReference,
            'keep' => $answer->keep,
        ];
    }
}
