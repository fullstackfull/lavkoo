<?php

namespace App\Services\Checkout;

use App\Exceptions\CheckoutRefusedException;
use App\Services\Identity\GuestIdentifier;
use App\Services\Monitoring\VisitorsBehindOneServer;
use App\Services\Platform\Policy;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;

/**
 * How often one customer, and one address, may send an order or try a coupon within ten minutes. The figures are the operator's and far above
 * what a person does by hand; an address has a figure of its own, because many customers of one telephone company share one. It is wider where every
 * visitor comes from one server nobody named ({@see VisitorsBehindOneServer}).
 */
class TriesAtCheckout
{
    private const SECONDS = 600;

    public function __construct(
        private readonly RateLimiter $tries,
        private readonly Policy $policy,
        private readonly GuestIdentifier $guests,
        private readonly VisitorsBehindOneServer $visitors,
    ) {
    }

    public function countAnOrder(Request $request): void
    {
        $this->count(request: $request, what: 'orders', ofACustomer: $this->policy->int('checkout_orders_per_customer'), ofAnAddress: $this->policy->int('checkout_orders_per_address'));
    }

    public function countACoupon(Request $request): void
    {
        $this->count(request: $request, what: 'coupons', ofACustomer: $this->policy->int('checkout_coupons_per_customer'), ofAnAddress: $this->policy->int('checkout_coupons_per_address'));
    }

    private function count(Request $request, string $what, int $ofACustomer, int $ofAnAddress): void
    {
        $customer = $this->customer($request);
        $allowed = array_filter([
            "checkout|{$what}|address|" . $request->ip() => $this->visitors->limitOfAnAddress(request: $request, ofOneVisitor: $ofAnAddress),
            "checkout|{$what}|{$customer}" => $customer === null ? null : $ofACustomer,
        ]);

        foreach ($allowed as $key => $most) {
            if ($this->tries->tooManyAttempts(key: $key, maxAttempts: $most)) {
                throw new CheckoutRefusedException(
                    message: translate('too_many_requests_in_a_short_time'),
                    reason: 'too-many-requests',
                    status: 429,
                    retryAfter: $this->tries->availableIn($key),
                );
            }
        }

        foreach (array_keys($allowed) as $key) {
            $this->tries->hit(key: $key, decaySeconds: self::SECONDS);
        }
    }

    /** Whoever is signed in, or the guest of this session or of this app. A guest the caller cannot prove counts for the address alone. */
    private function customer(Request $request): ?string
    {
        $signedIn = $request->is('api/*') ? auth('api')->id() : auth('customer')->id();
        $guest = $request->is('api/*') ? $this->guests->idNamedByTheCaller($request['guest_id']) : (int) session('guest_id');

        return match (true) {
            $signedIn !== null => 'customer|' . $signedIn,
            $guest > 0 => 'guest|' . $guest,
            default => null,
        };
    }
}
