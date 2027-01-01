<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Enums\Payments\PaymentState;
use App\Http\Controllers\Controller;
use App\Http\Requests\MtnCashCodeRequest;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\MtnCash\MtnCashPhoneStep;
use App\Services\Payments\Local\MtnCash\MtnCashStep;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** The page an attempt through MTN Cash sends the customer to: the number of the wallet, then the code. There is none for a payment the engine did not start. */
class MtnCashCodeController extends Controller
{
    private const PHONE_IN_SESSION = 'mtn_cash_phone.';

    public function __construct(private readonly PaymentAttempts $attempts, private readonly MerchantAccounts $accounts)
    {
    }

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
        $attempt = $this->attempts->ofPayment($paymentId);
        $account = $attempt?->route->gateway === MtnCashConnector::KEY ? PaymentGatewayAccount::query()->find($attempt->route->accountId) : null;
        abort_if($account === null, 404);

        return [$attempt, $this->accounts->open(account: $account)];
    }

    /** What the invoice said is heard by the engine, which alone settles; the page is told in words, and where to go once it is paid. */
    private function told(Attempt $attempt, MtnCashStep $step): JsonResponse
    {
        $heard = $attempt;

        if ($step->answer !== null || $step->keep !== []) {
            $heard = $this->attempts->hear($attempt, $step->answer ?? new ProviderAnswer(state: $attempt->state, reference: $attempt->providerReference, keep: $step->keep));
        }

        // Money the engine leaves to a person is no reason to stay on this page: the shop says there that it is being checked.
        $isOver = $step->isDone && in_array($heard->state, [PaymentState::COLLECTED, PaymentState::IN_REVIEW], true);
        $isGood = $isOver || ($step->isDone && $step->answer === null);

        return response()->json(array_filter([
            'status' => $isGood,
            'message' => $step->isDone && $step->answer !== null && !$heard->state->isMoneyTaken() ? translate('we_are_checking_your_payment_do_not_pay_again') : $step->sentence(),
            'redirect_url' => $isOver ? ($attempt->kept[MtnCashConnector::KEPT_RETURN] ?? null) : null,
        ], static fn (mixed $value): bool => $value !== null), $isGood ? 200 : 422);
    }
}
