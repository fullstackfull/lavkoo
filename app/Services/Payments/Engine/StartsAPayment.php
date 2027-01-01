<?php

namespace App\Services\Payments\Engine;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Models\ShippingAddress;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\AttemptRegister;
use App\Services\Payments\Engine\Attempts\WhatIsPaidFor;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\PaysFrom;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Storefront\PaymentStorefront;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where every door that starts a payment meets the one choice: the checkout, the top-up of a wallet, the due of an order, a pay link and paying again all
 * come through App\Traits\Payment::generate_link(), and that asks here.
 *
 * What is paid for says the market and the company: an order says its own, and a basket is of the shop it is paid in.
 */
#[Singleton]
final class StartsAPayment
{
    /** The page of ours that sends the customer on, once the attempt is stored. */
    public const START = 'payments.attempt.start';

    public const RETURN = 'payments.attempt.return';

    /** Where a door keeps what the customer chose: `kind`, `programme` and `plan`, and nothing else is read of it. */
    public const WAY = 'way';

    /** Beside it, where the customer wants the request on their phone: `address` and `agreed`. Taken out before the payment is stored. */
    public const PAYS_FROM = 'pays_from';

    public function __construct(
        private readonly DoorOfAPayment $door,
        private readonly WhoSells $sellers,
        private readonly WhatIsPaidFor $paidFor,
        private readonly AttemptRegister $attempts,
        private readonly AsksTheProvider $provider,
        private readonly PaymentConnectors $connectors,
        private readonly PaymentAccountBinding $binding,
    ) {
    }

    /**
     * Saves the payment and its attempt together, or neither, and answers with the address the customer is sent to. A customer who asks again for what they
     * were shown already is sent to that, and nothing is saved.
     *
     * @throws PaymentWayNotOfferedException
     * @throws PaymentIsStillDecidedException
     */
    public function begin(PaymentRequest $payment): string
    {
        $additionalData = json_decode((string) $payment->additional_data, true) ?: [];
        $payment->payment_method = $this->door->keyOf(gateway: (string) $payment->payment_method);
        $way = $this->wayOf(additionalData: $additionalData, gateway: $payment->payment_method);
        $paysFrom = $this->payerOf(additionalData: $additionalData, way: $way, gateway: $payment->payment_method);
        unset($additionalData[self::PAYS_FROM]);
        $payment->additional_data = json_encode($additionalData);
        $shown = $this->askAboutEarlierOnes(payment: $payment, way: $way, paysFrom: $paysFrom);
        if ($shown !== null) {
            return route(self::START, ['attempt' => $shown]);
        }

        $attempt = DB::transaction(function () use ($payment, $additionalData, $paysFrom): Attempt {
            $payment->save();
            $context = $this->contextOf(payment: $payment->refresh(), additionalData: $additionalData)->from(payer: $paysFrom);
            $attempt = $this->attempts->open(context: $context, gateway: $payment->payment_method, paymentRequestId: (string) $payment->id);
            $payment->additional_data = json_encode($this->binding->stamp(
                additionalData: PaymentStorefront::record(additionalData: $additionalData),
                account: PaymentGatewayAccount::query()->findOrFail($attempt->route->accountId),
                market: $context->market,
                currencyCode: $context->currency,
            ));
            $payment->save();

            return $attempt;
        });

        return $this->addressOf(attempt: $attempt, payment: $payment);
    }

    /** What the server knows of a stored payment, and nothing the client said but where it stands. */
    public function contextOf(PaymentRequest $payment, array $additionalData): PaymentContext
    {
        $order = $this->door->orderOf(additionalData: $additionalData);
        $market = $this->door->marketOf(additionalData: $additionalData);

        $channel = ChannelOfTheRequest::of(request: request());

        return new PaymentContext(
            market: $market,
            company: $order === null ? $this->sellers->in(market: $market) : $this->sellers->of(order: $order),
            currency: strtoupper((string) $payment->currency_code),
            amount: (string) BigDecimal::of((string) $payment->payment_amount)->strippedOfTrailingZeros(),
            channel: $channel,
            deliverTo: $this->countryOfDelivery(additionalData: $additionalData, order: $order),
            goods: $this->paidFor->goodsOf(payment: $payment),
            order: $this->paidFor->orderOf(payment: $payment),
            site: $channel === PaymentChannel::WEB ? request()->getHost() : null,
            way: $this->wayOf(additionalData: $additionalData, gateway: (string) $payment->payment_method),
        );
    }

    /**
     * Any payment of the same thing that nobody has heard of since is asked about first, so that a customer who has paid is not sent to pay again. What a
     * customer holds to pay with is ended at the provider before another way opens, and answered with where it is the very same one they ask for. What could
     * not be ended and can be paid without coming back here holds the next one back.
     */
    private function askAboutEarlierOnes(PaymentRequest $payment, ?ChosenWay $way, ?PaysFrom $paysFrom): ?string
    {
        $subject = $this->paidFor->subjectOf(payment: $payment);
        if ($subject === null) {
            return null;
        }
        $open = PaymentAttempt::query()->where('subject', $subject)->whereNull('carried_out_at')
            ->whereIn('state', [PaymentState::SENT, PaymentState::WAITING, PaymentState::UNKNOWN, PaymentState::AUTHORISED])
            ->orderBy('created_at')->pluck('id');
        $open->each(fn (string $attemptId): Attempt => $this->provider->read(attemptId: $attemptId));
        $asked = $this->notPaidJustNow(attemptIds: $open->all());
        $shown = $asked->filter(static fn (PaymentAttempt $one): bool => $one->mayBePaidElsewhere());
        $same = $shown->first(fn (PaymentAttempt $one): bool => $this->isTheSamePayment(attempt: $one, payment: $payment, way: $way, paysFrom: $paysFrom));
        $others = $asked->where('id', '!=', $same?->id)->where('state', PaymentState::WAITING)
            ->each(fn (PaymentAttempt $one): Attempt => $this->provider->end(attemptId: (string) $one->id));
        $this->notPaidJustNow(attemptIds: $others->modelKeys());

        return $same?->id;
    }

    /**
     * One that turned out to be paid while it was asked about has paid for this, also where its order was written at once.
     *
     * @param list<string> $attemptIds
     * @return Collection<int, PaymentAttempt>
     * @throws PaymentIsStillDecidedException
     */
    private function notPaidJustNow(array $attemptIds): Collection
    {
        $attempts = PaymentAttempt::query()->whereKey($attemptIds)->orderBy('created_at')->get();
        $paid = $attempts->first(static fn (PaymentAttempt $one): bool => $one->state->isMoneyTaken());
        if ($paid !== null) {
            throw new PaymentIsStillDecidedException(attemptId: (string) $paid->id, isTaken: true);
        }

        return $attempts;
    }

    private function isTheSamePayment(PaymentAttempt $attempt, PaymentRequest $payment, ?ChosenWay $way, ?PaysFrom $paysFrom): bool
    {
        $known = $attempt->chosenWay();

        return $attempt->gateway === $payment->payment_method
            && ($way === null || $way->name() === $known?->name())
            && $way?->plan === null && $known?->plan === null
            && $attempt->payer_mark === $paysFrom?->mark()
            && $attempt->currency === strtoupper((string) $payment->currency_code)
            && BigDecimal::of($attempt->amount)->isEqualTo((string) $payment->payment_amount);
    }

    /**
     * The way a door was told, under `way` in what it keeps with the payment.
     *
     * @param array<string, mixed> $additionalData
     * @throws PaymentWayNotOfferedException where something was named that is no way
     */
    private function wayOf(array $additionalData, string $gateway): ?ChosenWay
    {
        if (blank($additionalData[self::WAY] ?? null)) {
            return null;
        }

        return ChosenWay::named(said: $additionalData[self::WAY]) ?? throw new PaymentWayNotOfferedException(gateway: $gateway, reason: ExclusionReason::METHOD);
    }

    private function addressOf(Attempt $attempt, PaymentRequest $payment): string
    {
        if ($this->connectors->connector($attempt->route->gateway) !== null) {
            return route(self::START, ['attempt' => $attempt->id]);
        }
        $this->attempts->handOver(attemptId: $attempt->id);

        return url(PaymentGatewayCatalog::startRoutes()[$attempt->route->gateway] . '/?payment_id=' . $payment->id);
    }

    /**
     * @param array<string, mixed> $additionalData
     * @throws PaymentWayNotOfferedException where an address was given that is none, or without the customer's word that they may be asked there
     */
    private function payerOf(array $additionalData, ?ChosenWay $way, string $gateway): ?PaysFrom
    {
        $said = $additionalData[self::PAYS_FROM] ?? null;
        if (blank($said) || $way?->kind->mayAskThePayer() !== true) {
            return null;
        }

        return PaysFrom::said(said: $said) ?? throw new PaymentWayNotOfferedException(gateway: $gateway, reason: ExclusionReason::PAYER_NOT_NAMED);
    }

    /** @param array<string, mixed> $additionalData */
    private function countryOfDelivery(array $additionalData, ?object $order): ?string
    {
        if ($order !== null) {
            return json_decode((string) ($order->shipping_address_data ?? ''), true)['country'] ?? null;
        }
        $addressId = $additionalData['address_id'] ?? null;

        return $addressId ? ShippingAddress::query()->find($addressId)?->country : null;
    }
}
