<?php

namespace App\Http\Middleware;

use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Traits\Processor;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Str;

use function App\Utils\payment_gateways;

/**
 * Stands in front of the addresses of the payment gateways under /payment.
 *
 * Every gateway the code base knows has its addresses registered whether the shop uses that gateway or not. So an address of
 * a gateway is answered only while the shop has that gateway switched on, which is the rule a customer is offered a gateway
 * by, and a payment that the request names is touched only by the gateway it was started with. Whether the money was taken is
 * asked after that, by each gateway of its own provider (App\Services\Payments\ConcludesAGatewayReturn).
 *
 * A payment also belongs to one company's account at that gateway (D2-07). A payment stamped with one account is reachable at
 * this gateway's addresses only while that account is still the gateway's own: a request for a payment of another company's
 * account, or for a payment whose account has been deleted, is answered the same 404 as a payment of another gateway. The
 * stamp is read, never re-resolved, so a company's payment stays its company's after the registry has been changed.
 *
 * And no payment is STARTED that names no currency (axis-d:811): its amount is not an amount of anything, and a provider asked for it would take it in a
 * currency nobody chose. That is asked at the addresses that ask for money and at no other. A return, a notification and a refusal are about money that
 * may have been taken already, so they reach their gateway whatever the payment is missing, and a payment that is paid is left to its gateway too.
 * A payment that names a currency goes on: whether this gateway takes that one is the gateway's own to say.
 */
class EnsureGatewayTakesThisPayment
{
    use Processor;

    /** The addresses of a gateway under /payment, and the key its settings and its payments are stored under (App\Traits\Payment). */
    public const GATEWAY_OF_ADDRESS = [
        'sslcommerz' => 'ssl_commerz',
        'stripe' => 'stripe',
        'razor-pay' => 'razor_pay',
        'paypal' => 'paypal',
        'senang-pay' => 'senang_pay',
        'paytm' => 'paytm',
        'flutterwave-v3' => 'flutterwave',
        'paystack' => 'paystack',
        'bkash' => 'bkash',
        'liqpay' => 'liqpay',
        'mercadopago' => 'mercadopago',
        'paymob' => 'paymob_accept',
        'paytabs' => 'paytabs',
        'mtn-cash' => 'mtn_cash',
        'paymera' => 'paymera',
        'ziina' => 'ziina',
    ];

    /**
     * The addresses that ask a provider for money, or show the page it is asked from, by what stands after /payment. A customer's browser is at the first
     * kind and is shown the page of a failed payment; a page of the shop's calls the second kind and is answered in words.
     *
     * Paying later is not among them: it is refused by its own eligibility, which asks the stored currency of its provider before anything else.
     */
    private const STARTS_WITH_A_PAGE = [
        'sslcommerz/pay', 'stripe/pay', 'razor-pay/pay', 'paypal/pay', 'senang-pay/pay', 'paytm/pay', 'flutterwave-v3/pay', 'paystack/pay',
        'bkash/make-payment', 'liqpay/pay', 'liqpay/payment', 'mercadopago/pay', 'paymob/pay', 'paytabs/pay', 'myfatoorah/pay', 'fatoorah/pay',
        'mtn-cash/pay', 'paymera/pay',
    ];

    private const STARTS_FROM_A_PAGE = ['stripe/token', 'razor-pay/create-order', 'mercadopago/make-payment', 'mtn-cash/initiate'];

    /** What the addresses call a payment of the shop's. RazorPay has payments of its own by the first name, and its addresses use the second. */
    private const NAMES_OF_A_PAYMENT = ['payment_id', 'payment_request_id'];

    public function handle(Request $request, Closure $next): mixed
    {
        $gateway = self::GATEWAY_OF_ADDRESS[$request->segment(2)] ?? null;
        if ($gateway !== null) {
            abort_unless(($this->isSwitchedOn(gateway: $gateway) || $this->wasChosenByAssignment(request: $request)) && $this->mayTouchThePaymentsNamed(request: $request, gateway: $gateway), 404);
        }

        return $this->refusalOfAStartWithoutACurrency(request: $request) ?? $next($request);
    }

    /**
     * The answer to a request that would start an unpaid payment naming no currency, or null where there is nothing to refuse.
     *
     * No failure hook runs, as none does where a gateway refuses a payment before it has asked for it: nothing has happened to the payment.
     */
    private function refusalOfAStartWithoutACurrency(Request $request): JsonResponse|RedirectResponse|Redirector|null
    {
        $address = $request->segment(2) . '/' . $request->segment(3);
        $isFromAPage = in_array($address, self::STARTS_FROM_A_PAGE, true);
        if (!$isFromAPage && !in_array($address, self::STARTS_WITH_A_PAGE, true)) {
            return null;
        }

        $payment = PaymentRequest::query()
            ->whereIn('id', array_filter($request->only(self::NAMES_OF_A_PAYMENT), Str::isUuid(...)))
            ->where('is_paid', 0)
            ->get()
            ->first(static fn (PaymentRequest $payment): bool => blank($payment->currency_code));

        return match (true) {
            $payment === null => null,
            $isFromAPage => $this->inWords(),
            default => $this->payment_response($payment, ConcludesAGatewayReturn::FAIL),
        };
    }

    /** The pages that call these addresses read `status` and `message`, as they do of every other refusal of theirs. */
    private function inWords(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => translate('this_store_cannot_tell_which_currency_to_charge_this_payment_in')], 422);
    }

    /** A gateway that assignments govern is switched on by them; its old switch says nothing of a payment they chose it for. */
    private function wasChosenByAssignment(Request $request): bool
    {
        $named = array_filter($request->only(self::NAMES_OF_A_PAYMENT), Str::isUuid(...));

        return $named !== [] && app(PaymentAttempts::class)->ofPayment((string) reset($named)) !== null;
    }

    /**
     * A gateway of the engine has no row of its own to be switched on by. Its address answers for an attempt the engine opened and for nothing else, and
     * the engine opens none for a gateway the shop does not offer.
     */
    private function isSwitchedOn(string $gateway): bool
    {
        return in_array($gateway, PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE, true) || payment_gateways()->contains('key_name', $gateway);
    }

    /** A request that names no payment is left to its gateway; one that names a payment must name it by its id and belong to this gateway. */
    private function mayTouchThePaymentsNamed(Request $request, string $gateway): bool
    {
        foreach (self::NAMES_OF_A_PAYMENT as $name) {
            if ($request->has($name) && !$this->mayTouch(paymentId: $request->input($name), gateway: $gateway)) {
                return false;
            }
        }

        return true;
    }

    private function mayTouch(mixed $paymentId, string $gateway): bool
    {
        if (!is_string($paymentId) || !Str::isUuid($paymentId)) {
            return false;
        }

        $payment = PaymentRequest::query()->find($paymentId);

        if ($payment === null) {
            return true;
        }

        return $payment->payment_method === $gateway && $this->accountIsThisGateways(payment: $payment, gateway: $gateway);
    }

    /**
     * Whether the account this payment was stamped with is an account of THIS gateway.
     *
     * A payment with no stamp passes, which is every payment while per-company accounts are off. A payment whose stamped account row is gone does not:
     * the account it was taken through can no longer be named, and settling it through whatever the registry holds now would charge it to a company it
     * was not taken for.
     */
    private function accountIsThisGateways(PaymentRequest $payment, string $gateway): bool
    {
        $binding = app(PaymentAccountBinding::class);
        $record = $binding->of(payment: $payment);

        if ($record === null || $record->accountId === null) {
            return true;
        }

        $account = $binding->accountOf(payment: $payment);

        return $account !== null && $account->gateway === $gateway;
    }
}
