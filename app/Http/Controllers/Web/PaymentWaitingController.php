<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Payments\Doors\OpenPayment;
use App\Services\Payments\Doors\OpenPayments;
use App\Services\Payments\Doors\StartAtTheDoor;
use App\Services\Payments\Doors\WordsOfAPayment;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Where a customer waits for the end of a payment: back from the provider, after closing the page, or in another market than the one they paid in. */
class PaymentWaitingController extends Controller
{
    public function __construct(private readonly StartAtTheDoor $door, private readonly OpenPayments $openPayments)
    {
    }

    public function show(Request $request): View|RedirectResponse
    {
        [$payerId, $isGuest] = $this->door->payerOf($request);
        $open = $this->openPayments->of(payerId: $payerId, isGuest: $isGuest);
        $named = $request->query('payment');
        $shown = collect($open)->first(static fn (OpenPayment $payment): bool => $named === null || $payment->id === $named);

        return match (true) {
            $shown === null => $this->whereItEnded($request),
            $shown->page !== null => redirect()->to($shown->page),
            default => view(VIEW_FILE_NAMES['payment_waiting'], ['openPayment' => $shown]),
        };
    }

    public function state(Request $request): JsonResponse
    {
        return response()->json(data: ['state' => $this->stateOf($request)], headers: ['Cache-Control' => 'no-store, private']);
    }

    private function whereItEnded(Request $request): RedirectResponse
    {
        $state = $this->stateOf($request);
        if ($state === WordsOfAPayment::PAID) {
            Toastr::success(translate('Payment_success'));

            return redirect()->route(auth('customer')->check() ? 'account-oder' : 'home');
        }

        return redirect()->route($state === WordsOfAPayment::NOT_PAID ? 'payment-fail' : 'home');
    }

    private function stateOf(Request $request): ?string
    {
        [$payerId, $isGuest] = $this->door->payerOf($request);
        $paymentId = $request->query('payment');

        return is_string($paymentId) ? $this->openPayments->stateOf(paymentId: $paymentId, payerId: $payerId, isGuest: $isGuest) : null;
    }
}
