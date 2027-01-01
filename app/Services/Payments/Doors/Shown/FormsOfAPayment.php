<?php

namespace App\Services\Payments\Doors\Shown;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\StartsAPayment;
use SensitiveParameter;

/** A code to scan and a request on the customer's phone are two forms of one payment: the customer has one of them, and goes over to the other. */
final readonly class FormsOfAPayment
{
    public function __construct(private PaymentConnectors $connectors, private StartsAPayment $starts)
    {
    }

    /**
     * Another form is offered only where the first one can be ended at the provider. The way back to a code is one of InstaPay alone: a wallet without a
     * number may be a page of the provider and no code.
     *
     * @return list<string> forms of {@see ShownToPay}
     */
    public function othersOf(Attempt $attempt): array
    {
        $kind = $attempt->route->way?->kind;
        if (!$this->connectors->connector($attempt->route->gateway) instanceof EndsWhatWaits) {
            return [];
        }

        return match (true) {
            $attempt->shown?->as === ShownToPay::QR && in_array($kind, [PaymentMethodKind::INSTAPAY, PaymentMethodKind::MOBILE_WALLET], true) => [ShownToPay::REQUEST_SENT],
            $attempt->shown?->as === ShownToPay::REQUEST_SENT && $kind === PaymentMethodKind::INSTAPAY => [ShownToPay::QR],
            default => [],
        };
    }

    /**
     * Starts the same payment again in the other form. The engine ends the first one at the provider before it opens this one, so one of the two can be paid
     * and never both.
     *
     * @param string|null $address whom the request goes to, where it is one; it is handed on and not kept here
     * @return string the address the customer goes on to
     * @throws PaymentIsStillDecidedException where the first one could not be ended, and stands
     * @throws PaymentWayNotOfferedException
     */
    public function goOver(Attempt $attempt, #[SensitiveParameter] ?string $address): string
    {
        $first = PaymentRequest::query()->findOrFail($attempt->paymentRequestId);
        $payment = new PaymentRequest($first->only([
            'payer_id', 'receiver_id', 'payment_amount', 'currency_code', 'payment_method', 'payment_platform', 'success_hook', 'failure_hook',
            'payer_information', 'receiver_information', 'external_redirect_link', 'attribute', 'attribute_id',
        ]));
        $way = $attempt->route->way;
        $payment->additional_data = json_encode([
            ...(json_decode((string) $first->additional_data, true) ?: []),
            StartsAPayment::WAY => array_filter(['kind' => $way->kind->value, 'programme' => $way->programme], filled(...)),
            StartsAPayment::PAYS_FROM => $address === null ? null : ['address' => $address, 'agreed' => true],
        ]);
        $this->standWhereItBegan(channel: $attempt->route->channel);

        return $this->starts->begin(payment: $payment);
    }

    /** The window of an app is a browser that does not say which app it is in, and the first attempt knows. The engine reads it off the request served. */
    private function standWhereItBegan(string $channel): void
    {
        if (in_array($channel, [PaymentChannel::ANDROID->value, PaymentChannel::IOS->value], true)) {
            request()->merge(['payment_request_from' => 'app']);
            request()->headers->set('X-Platform', $channel);
        }
    }
}
