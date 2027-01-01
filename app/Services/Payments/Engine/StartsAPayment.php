<?php

namespace App\Services\Payments\Engine;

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
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Storefront\PaymentStorefront;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\Singleton;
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
     * Saves the payment and its attempt together, or neither, and answers with the address the customer is sent to.
     *
     * @throws PaymentWayNotOfferedException
     * @throws PaymentIsStillDecidedException
     */
    public function begin(PaymentRequest $payment): string
    {
        $additionalData = json_decode((string) $payment->additional_data, true) ?: [];
        $this->askAboutEarlierOnes(payment: $payment);
        $payment->payment_method = $this->door->keyOf(gateway: (string) $payment->payment_method);

        $attempt = DB::transaction(function () use ($payment, $additionalData): Attempt {
            $payment->save();
            $context = $this->contextOf(payment: $payment->refresh(), additionalData: $additionalData);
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
        );
    }

    /** Any payment of the same thing that nobody has heard of since is asked about first, so that a customer who has paid is not sent to pay again. */
    private function askAboutEarlierOnes(PaymentRequest $payment): void
    {
        $subject = $this->paidFor->subjectOf(payment: $payment);
        if ($subject === null) {
            return;
        }
        PaymentAttempt::query()->where('subject', $subject)->whereNull('carried_out_at')
            ->whereIn('state', [PaymentState::SENT, PaymentState::WAITING, PaymentState::UNKNOWN, PaymentState::AUTHORISED])
            ->orderBy('created_at')->pluck('id')
            ->each(fn (string $attemptId): Attempt => $this->provider->read(attemptId: $attemptId));
    }

    private function addressOf(Attempt $attempt, PaymentRequest $payment): string
    {
        if ($this->connectors->connector($attempt->route->gateway) !== null) {
            return route(self::START, ['attempt' => $attempt->id]);
        }
        $this->attempts->handOver(attemptId: $attempt->id);

        return url(PaymentGatewayCatalog::startRoutes()[$attempt->route->gateway] . '/?payment_id=' . $payment->id);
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
