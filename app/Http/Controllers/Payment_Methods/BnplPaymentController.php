<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Enums\Bnpl\Conclusion;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplPaymentConclusion;
use App\Services\Payments\Bnpl\BnplPaymentStart;
use App\Traits\Processor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

/**
 * The two pages of paying later, the same two for every provider (D2-09).
 *
 *   GET payment/bnpl/pay?payment_id=<uuid>   sends the customer to the provider's page
 *   GET payment/bnpl/return?reference=…      where the provider sends them back, whatever was decided
 *
 * Neither names a provider: which one it is stands on the payment's own row. And neither believes its address beyond which payment it is
 * about: the first reads the amount from the stored row, the second asks the provider what happened ({@see BnplPaymentConclusion}), because
 * anybody can type either of them.
 *
 * The addresses name no outcome on purpose. The customer app shows both in a web view and closes it on an address that says how a payment
 * ended, so the only address that may say so is the one the shared {@see Processor::payment_response()} answers with, after the provider was asked.
 *
 * Both are a flat 404 while `gcc.payments.bnpl.mode` is `off`, which is how it ships, and nothing is looked up.
 */
class BnplPaymentController extends Controller
{
    use Processor;

    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplPaymentStart $start,
        private readonly BnplPaymentConclusion $conclusion,
    ) {
    }

    public function pay(Request $request): RedirectResponse
    {
        abort_unless($this->mode->isOn(), 404);

        $id = $request->query('payment_id');
        $payment = is_string($id) && Str::isUuid($id) ? PaymentRequest::find($id) : null;
        abort_unless($payment !== null && $this->mode->concerns((string) $payment->payment_method), 404);

        $started = $this->start->start($payment);

        if ($started->address !== null) {
            return redirect()->away($started->address);
        }

        $this->conclusion->failed($payment->refresh());

        // What was paid while it was being started did not fail, whatever it was paid with.
        return $this->payment_response($payment, (int) $payment->is_paid === 1 ? 'success' : 'fail');
    }

    public function comeBack(Request $request): RedirectResponse|Response
    {
        abort_unless($this->mode->isOn(), 404);

        $reference = $request->query('reference');
        $attempt = is_string($reference) ? BnplPaymentAttempt::query()->where('external_identifier', $reference)->first() : null;
        $payment = $attempt?->paymentRequest();
        abort_if($payment === null, 404);

        return match ($this->conclusion->of($attempt, $payment)) {
            Conclusion::Paid => $this->payment_response($payment->refresh(), 'success'),
            Conclusion::Refused => $this->payment_response($payment->refresh(), 'fail'),
            Conclusion::Undecided => $this->stillBeingDecided($attempt),
        };
    }

    /** The page every gateway that cannot answer at once shows. It opens this address again, which asks again. */
    private function stillBeingDecided(BnplPaymentAttempt $attempt): Response
    {
        return response()
            ->view('payment.myfatoorah-pending', [
                'reference' => $attempt->external_identifier,
                'amount' => (string) $attempt->requested_amount,
                'currency' => (string) $attempt->requested_currency,
                'retryUrl' => route('bnpl.return', ['reference' => $attempt->external_identifier]),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }
}
