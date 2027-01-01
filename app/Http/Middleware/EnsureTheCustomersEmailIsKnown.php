<?php

namespace App\Http\Middleware;

use App\Services\Checkout\EmailOfTheCustomer;
use App\Services\Markets\CustomerEmailRule;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses to place an order or start a payment for a customer whose e-mail address is not known, in a market that asks for it. It runs after the storefront
 * middleware, so it judges the market the request was bound to. A market that decided nothing is let through before anything is read.
 */
class EnsureTheCustomersEmailIsKnown
{
    public function __construct(private readonly CustomerEmailRule $rule, private readonly EmailOfTheCustomer $email)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $method = $request->input('payment_method');

        if (!$this->rule->asksForIt(gateway: is_string($method) ? $method : null)) {
            return $next($request);
        }

        $known = $this->email->known(request: $request);
        $typed = $known === null ? $this->email->typed(request: $request) : null;

        if ($known === null && $typed === null) {
            return $this->refusal(request: $request);
        }

        if ($typed !== null) {
            $this->email->keep(request: $request, email: $typed);
        } else {
            $request->attributes->set(EmailOfTheCustomer::FIELD, $known);
        }

        return $next($request);
    }

    private function refusal(Request $request): Response
    {
        $message = blank($request->input(EmailOfTheCustomer::FIELD))
            ? translate('write_your_email_address_to_complete_the_order')
            : translate('this_email_address_is_not_written_correctly');

        if ($request->is('api/*') || $request->input('payment_request_from') === 'app') {
            return response()->json(['message' => $message, 'errors' => [['code' => EmailOfTheCustomer::FIELD, 'message' => $message]]], 403);
        }

        if ($request->ajax()) {
            return response()->json(['status' => 0, 'message' => $message, 'code' => EmailOfTheCustomer::FIELD]);
        }

        return redirect()->back()->with('error', $message)->withErrors([EmailOfTheCustomer::FIELD => $message])->withInput([EmailOfTheCustomer::FIELD => $request->input(EmailOfTheCustomer::FIELD)]);
    }
}
