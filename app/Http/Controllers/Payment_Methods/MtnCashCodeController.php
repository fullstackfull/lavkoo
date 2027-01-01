<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Http\Controllers\Controller;
use App\Http\Requests\MtnCashCodeRequest;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\MtnCash\MtnCashPhoneStep;
use App\Services\Payments\Local\MtnCash\MtnCashStep;
use App\Services\Payments\Local\OpensTheAccountOfAnAttempt;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** The page an attempt through MTN Cash sends the customer to: the number of the wallet, then the code. There is none for a payment the engine did not start. */
class MtnCashCodeController extends Controller
{
    private const PHONE_IN_SESSION = 'mtn_cash_phone.';

    public function show(string $payment): View
    {
        $this->attemptOf(paymentId: $payment);

        return view('payment-methods.mtn-cash.payment', [
            'payment' => PaymentRequest::query()->findOrFail($payment),
            'fatalError' => null,
            'sendAddress' => route('mtn-cash.code.send', ['payment' => $payment]),
            'confirmAddress' => route('mtn-cash.code.confirm', ['payment' => $payment]),
        ]);
    }

    public function send(MtnCashCodeRequest $request, MtnCashPhoneStep $steps, string $payment): JsonResponse
    {
        [$attempt, $account] = $this->attemptOf(paymentId: $payment);
        $phone = (string) $request->validated('phone');
        $step = $steps->send(account: $account, attempt: $attempt, phone: $phone);
        $request->session()->put(self::PHONE_IN_SESSION . $payment, $phone);

        return $this->told(attempt: $attempt, step: $step);
    }

    public function confirm(MtnCashCodeRequest $request, MtnCashPhoneStep $steps, string $payment): JsonResponse
    {
        [$attempt, $account] = $this->attemptOf(paymentId: $payment);

        return $this->told(attempt: $attempt, step: $steps->confirm(
            account: $account,
            attempt: $attempt,
            phone: (string) $request->session()->get(self::PHONE_IN_SESSION . $payment),
            operation: (string) ($attempt->kept[MtnCashPhoneStep::KEPT_OPERATION] ?? ''),
            code: (string) $request->validated('otp'),
        ));
    }

    /** @return array{0: Attempt, 1: AccountInUse} */
    private function attemptOf(string $paymentId): array
    {
        abort_unless(app()->bound(PaymentAttempts::class) && app()->bound(OpensTheAccountOfAnAttempt::class), 404);

        $attempt = app(PaymentAttempts::class)->ofPayment($paymentId);
        $account = $attempt?->route->gateway === MtnCashConnector::KEY ? app(OpensTheAccountOfAnAttempt::class)->of($attempt) : null;
        abort_if($account === null, 404);

        return [$attempt, $account];
    }

    /** What the invoice said is heard by the engine, which alone settles; the page is told in words, and where to go once it is paid. */
    private function told(Attempt $attempt, MtnCashStep $step): JsonResponse
    {
        $heard = $attempt;

        if ($step->answer !== null || $step->keep !== []) {
            $heard = app(PaymentAttempts::class)->hear($attempt, $step->answer ?? new ProviderAnswer(state: $attempt->state, reference: $attempt->providerReference, keep: $step->keep));
        }

        $isPaid = $heard->state->isMoneyTaken();
        $isGood = $isPaid || ($step->isDone && $step->answer === null);

        return response()->json(array_filter([
            'status' => $isGood,
            'message' => $step->isDone && !$isGood ? translate('we_are_checking_your_payment_do_not_pay_again') : $step->sentence(),
            'redirect_url' => $isPaid ? ($attempt->kept[MtnCashConnector::KEPT_RETURN] ?? null) : null,
        ], static fn (mixed $value): bool => $value !== null), $isGood ? 200 : 422);
    }
}
