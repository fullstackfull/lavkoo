<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentChannel;
use App\Exceptions\CheckoutRefusedException;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\Cart;
use App\Models\Order;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\Identity\GuestIdentifier;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\PaymentStartRefused;
use App\Utils\CartManager;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The start of a payment, asked again what is offered now. A page may be an hour old and an app may have been left open for a day: a way that is gone, a sum
 * that moved, another market and a first payment that is still undecided are each refused here, with the ways there are now, before anything is written.
 */
final readonly class StartAtTheDoor
{
    /** What the customer had in front of them, sent back with their choice ({@see OfferedWays::seen()}). An older app sends none and is not asked. */
    public const SEEN = 'payment_seen';

    /** The plan of a way that is paid in parts, as the list of plans gave it out. It is asked about again before anything is sent. */
    public const PLAN = 'payment_plan';

    private const CHOSEN = 'way_chosen_at_the_door';

    public function __construct(
        private WaysToPayHere $ways,
        private OpenPayments $openPayments,
        private ContextOfADoor $context,
        private GuestIdentifier $guests,
        private PlansToChoose $plans,
    ) {
    }

    /** Whether the gateway this request names is chosen the new way here, and so is judged by nothing of the old one. */
    public function governs(Request $request): bool
    {
        return is_string($request['payment_method']) && $this->ways->governs(gateway: $request['payment_method'], market: $this->context->market());
    }

    /** @param float $amount what the basket comes to, as the shop keeps money */
    public function refusalOfTheBasket(Request $request, float $amount, int|string|null $addressId): ?PaymentStartRefused
    {
        return $this->refusalWhileOpen($this->openPaymentOf($request)) ?? $this->refusalOf(
            request: $request,
            offered: $this->waysOfTheBasket(request: $request, amount: $amount, addressId: $addressId),
            route: 'checkout-payment',
        );
    }

    /** @param float $amount what the basket comes to, as the shop keeps money */
    public function waysOfTheBasket(Request $request, float $amount, int|string|null $addressId): ?OfferedWays
    {
        return $this->offeredFor($request, fn (PaymentChannel $channel): PaymentContext => $this->context->here(
            channel: $channel, amount: $amount, shoppingIn: $this->currencyNamedIn($request), addressId: $addressId, goods: $this->goodsOfTheBasket($request),
        ));
    }

    /**
     * The plans of the way this request names, for the sum its customer has in front of them. Where that sum is another by now there are none: the start
     * will say so, and the page is read anew.
     *
     * @return list<array<string, mixed>>
     */
    public function plansOfTheBasket(Request $request, ?string $couponCode, int|string|null $addressId, bool $withTheSign): array
    {
        $offered = $this->ways->areAskedIn($this->context->market())
            ? $this->waysOfTheBasket(request: $request, amount: $this->amountOfTheBasket(request: $request, couponCode: $couponCode), addressId: $addressId)
            : null;

        return $offered === null || $this->hasAnotherSum(request: $request, offered: $offered)
            ? []
            : $this->plans->of(offered: $offered, key: (string) $request['payment_method'], withTheSign: $withTheSign);
    }

    /** @param Order|array<string, mixed> $order as the page of an edited order holds it */
    public function refusalOfTheOrder(Request $request, Order|array $order): ?PaymentStartRefused
    {
        return $this->refusalWhileOpen($this->openPaymentOfTheOrder($order)) ?? $this->refusalOf(
            request: $request,
            offered: $this->waysOfTheOrder(request: $request, order: $order),
            route: 'account-oder',
        );
    }

    public function refusalOfATopUp(Request $request): ?PaymentStartRefused
    {
        return $this->refusalOf(
            request: $request,
            offered: $this->offeredFor($request, fn (PaymentChannel $channel): PaymentContext => $this->context->ofATypedAmount(
                channel: $channel, typed: (string) $request['amount'], shoppingIn: $this->currencyNamedIn($request),
            ))?->withoutPayingLater(),
            route: 'wallet',
        );
    }

    /**
     * An order that is paid without a gateway: in cash, from the wallet or by hand. Its own conditions were asked already.
     *
     * @throws CheckoutRefusedException
     */
    public function assertMayPayWithoutAGateway(Request $request, string $method, ?string $couponCode, int|string|null $addressId): void
    {
        $refusal = $this->refusalWhileOpen($this->openPaymentOf($request));

        if ($refusal === null && $this->ways->areAskedIn($this->context->market())) {
            $offered = $this->waysOfTheBasket(request: $request, amount: $this->amountOfTheBasket(request: $request, couponCode: $couponCode), addressId: $addressId);
            $refusal = $this->refusalOfAnotherSum(request: $request, offered: $offered, route: 'checkout-payment') ?? ($offered->allowsOwnWay($method) ? null : $this->refused(offered: $offered, code: 'payment-method', message: translate('this_payment_method_is_not_available_for_this_order'), route: 'checkout-payment'));
        }

        if ($refusal !== null) {
            throw new CheckoutRefusedException(message: $refusal->message, reason: $refusal->code);
        }
    }

    /** What a page shows for the rest of an order of its reader, or null while its market runs on its old settings. */
    public function waysOfTheOrder(Request $request, Order|array $order): ?OfferedWays
    {
        $order = $order instanceof Order ? $order : Order::hydrate([$order])->first();

        return $this->offeredFor(
            request: $request,
            contextOn: fn (PaymentChannel $channel): PaymentContext => $this->context->ofTheOrder(order: $order, channel: $channel, shoppingIn: $this->currencyNamedIn($request)),
            market: $this->context->marketOfTheOrder($order),
        );
    }

    public function openPaymentOfTheOrder(Order|array $order): ?OpenPayment
    {
        return $this->openPayments->forTheOrder((int) ($order['id'] ?? 0));
    }

    /** The payment of this very basket that is still undecided. */
    public function openPaymentOf(Request $request): ?OpenPayment
    {
        if (!$this->ways->wereEverAsked()) {
            return null;
        }

        [$payerId, $isGuest] = $this->payerOf($request);

        return $this->openPayments->forTheBasket(payerId: $payerId, isGuest: $isGuest, lines: fn (): Collection => $this->linesOfTheBasket($request));
    }

    /** The last payment of this customer that is still undecided, whatever it is for and in whatever market it was started. */
    public function newestOpenPaymentOf(Request $request): ?OpenPayment
    {
        if (!$this->ways->wereEverAsked()) {
            return null;
        }

        [$payerId, $isGuest] = $this->payerOf($request);

        return $this->openPayments->of(payerId: $payerId, isGuest: $isGuest)[0] ?? null;
    }

    /** @return array{0: int|string|null, 1: bool} whoever pays, and whether they are a guest */
    public function payerOf(Request $request): array
    {
        $customer = Helpers::getCustomerInformation($request);

        return $customer !== 'offline'
            ? [$customer['id'], false]
            : [session('guest_id') ?? ($this->guests->idNamedByTheCaller($request['guest_id']) ?: null), true];
    }

    /** @return Collection<int, int> */
    private function linesOfTheBasket(Request $request): Collection
    {
        return Cart::query()->whereIn('cart_group_id', CartManager::get_cart_group_ids(request: $request, type: 'checked'))->where('is_checked', 1)->pluck('id');
    }

    /** @return list<int> the products that are about to be paid for */
    public function goodsOfTheBasket(Request $request): array
    {
        return Cart::query()->whereKey($this->linesOfTheBasket($request))->distinct()->pluck('product_id')->map(intval(...))->values()->all();
    }

    public function amountOfTheBasket(Request $request, ?string $couponCode): float
    {
        return WhatTheCustomerPays::ofTheOrders(OrderManager::processOrderGenerateData(data: ['coupon_code' => $couponCode ?? '', 'requestObj' => $request]));
    }

    /** @param callable(PaymentChannel): PaymentContext $contextOn */
    public function offeredFor(Request $request, callable $contextOn, ?string $market = null): ?OfferedWays
    {
        $market ??= $this->context->market();

        return $request->is('api/*') || $request['payment_request_from'] === 'app'
            ? $this->ways->ofAnApp(request: $request, market: $market, contextOn: $contextOn)
            : $this->ways->of(market: $market, context: static fn (): PaymentContext => $contextOn(PaymentChannel::WEB));
    }

    public function currencyNamedIn(Request $request): ?string
    {
        $named = $request['current_currency_code'] ?? session('currency_code');

        return is_string($named) ? $named : null;
    }

    private function refusalWhileOpen(?OpenPayment $open): ?PaymentStartRefused
    {
        return $open === null || !$open->holdsBack() ? null : new PaymentStartRefused(
            code: PaymentIsStillDecidedException::CODE,
            message: translate('your_first_payment_is_still_being_confirmed_do_not_pay_again'),
            route: 'checkout-payment',
        );
    }

    private function refusalOf(Request $request, ?OfferedWays $offered, string $route): ?PaymentStartRefused
    {
        if ($offered === null) {
            return null;
        }

        $chosen = $offered->named($this->keyOf((string) $request['payment_method']));
        $refusal = $this->refusalOfAnotherSum(request: $request, offered: $offered, route: $route) ?? ($chosen !== null
            ? null
            : $this->refused(offered: $offered, code: PaymentWayNotOfferedException::CODE, message: translate('this_payment_method_is_not_available_for_this_order'), route: $route));
        if ($refusal !== null) {
            return $refusal;
        }

        $plan = $request[self::PLAN];
        $carriedBy = blank($plan) ? null : $this->accountOfThePlan(offered: $offered, chosen: $chosen, plan: $plan);
        if (filled($plan) && $carriedBy === null) {
            return $this->refused(offered: $offered, code: 'payment-plan-changed', message: translate('the_plan_you_chose_is_no_longer_offered_look_at_the_plans_again'), route: $route);
        }
        if ($chosen->way !== null) {
            $this->settle(request: $request, chosen: $chosen, gateway: $carriedBy?->gateway ?? $chosen->gateway);
        }

        return null;
    }

    /** A plan goes to the account that gave it out, which need not be the one that carries the way first. */
    private function accountOfThePlan(OfferedWays $offered, WayToPay $chosen, mixed $plan): ?RoutingOffer
    {
        return $chosen->way === null || !is_string($plan) ? null : $this->plans->accountOf(context: $offered->context, way: $chosen->way, plan: $plan);
    }

    /** From here on the request names the gateway whose account was chosen for the way, as every door that starts a payment reads it. */
    private function settle(Request $request, WayToPay $chosen, string $gateway): void
    {
        $request->merge(['payment_method' => $gateway]);
        $request->attributes->set(self::CHOSEN, $chosen->way);
    }

    /** @return array<string, array<string, string>> what a door keeps with the payment of the way that was chosen, read by {@see StartsAPayment} */
    public function toKeep(Request $request): array
    {
        $way = $request->attributes->get(self::CHOSEN);
        $plan = $request[self::PLAN];

        return $way === null ? [] : [StartsAPayment::WAY => array_filter([
            'kind' => $way->kind->value,
            'programme' => $way->programme,
            'plan' => is_string($plan) ? $plan : null,
        ], filled(...))];
    }

    private function refusalOfAnotherSum(Request $request, OfferedWays $offered, string $route): ?PaymentStartRefused
    {
        return $this->hasAnotherSum(request: $request, offered: $offered)
            ? $this->refused(offered: $offered, code: 'payment-changed', message: translate('what_you_pay_has_changed_look_at_it_again_and_choose_how_to_pay'), route: $route)
            : null;
    }

    private function hasAnotherSum(Request $request, OfferedWays $offered): bool
    {
        $seen = $request[self::SEEN];

        return is_string($seen) && $seen !== '' && $seen !== $offered->seen();
    }

    private function keyOf(string $named): string
    {
        return app(PaymentConnectors::class)->describe($named)?->key ?? $named;
    }

    private function refused(OfferedWays $offered, string $code, string $message, string $route): PaymentStartRefused
    {
        return new PaymentStartRefused(code: $code, message: $message, route: $route, availableNow: array_map(static fn (WayToPay $way): array => $way->toTheApp(), $offered->ways));
    }
}
