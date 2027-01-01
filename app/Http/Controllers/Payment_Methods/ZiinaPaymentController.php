<?php

namespace App\Http\Controllers\Payment_Methods;

use App\Enums\Payments\PaymentState;
use App\Http\Controllers\Controller;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Ziina\ZiinaAddresses;
use App\Services\Payments\Ziina\ZiinaConnector;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Takes a customer to the page Ziina already gave their payment. It starts nothing: a payment starts through the engine and nowhere else. */
class ZiinaPaymentController extends Controller
{
    public function __construct(private readonly Container $container)
    {
    }

    public function pay(Request $request): RedirectResponse
    {
        $payment = $request->query('payment_id');
        abort_unless(is_string($payment) && Str::isUuid($payment) && $this->container->bound(PaymentAttempts::class), 404);

        $attempt = $this->container->make(PaymentAttempts::class)->ofPayment(paymentRequestId: $payment);
        $page = (string) ($attempt?->kept['page'] ?? '');

        abort_unless(
            $attempt?->route->gateway === ZiinaConnector::KEY && $attempt->state === PaymentState::WAITING && ZiinaAddresses::isTheirs($page),
            404,
        );

        return redirect()->away($page);
    }
}
