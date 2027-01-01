<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Enums\Payments\PaymentChannel;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Services\Markets\CustomerEmailRule;
use App\Services\Payments\Doors\ContextOfADoor;
use App\Services\Payments\Doors\EmailAtTheDoor;
use App\Services\Payments\Doors\OfferedWays;
use App\Services\Payments\Doors\OpenPayment;
use App\Services\Payments\Doors\OpenPayments;
use App\Services\Payments\Doors\StartAtTheDoor;
use App\Services\Payments\Doors\WayToPay;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * What the basket, the rest of an edited order or the wallet may be paid with now, asked by the app each time the basket, the address, the sum or the market
 * changes. It says which gateways, in what order and which one is chosen at first, and nothing of whose account the money goes to.
 */
class PaymentOptionsController extends Controller
{
    private const BASKET = 'basket';

    private const ORDER = 'order';

    private const WALLET = 'wallet';

    public function __construct(
        private readonly StartAtTheDoor $door,
        private readonly ContextOfADoor $context,
        private readonly OpenPayments $openPayments,
        private readonly EmailAtTheDoor $email,
    ) {
    }

    public function options(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'for' => 'nullable|in:' . implode(',', [self::BASKET, self::ORDER, self::WALLET]),
            'order_id' => 'required_if:for,' . self::ORDER . '|integer',
            'address_id' => 'nullable|integer',
            'coupon_code' => 'nullable|string|max:191',
            'current_currency_code' => 'nullable|string|max:10',
        ]);
        if ($validator->fails()) {
            return $this->said(['errors' => Helpers::validationErrorProcessor($validator)], status: 403);
        }

        return match ($request['for'] ?? self::BASKET) {
            self::ORDER => $this->forTheOrder($request),
            self::WALLET => $this->answer(offered: $this->door->offeredFor($request, fn (PaymentChannel $channel): PaymentContext => $this->context->here(
                channel: $channel, amount: null, shoppingIn: $this->door->currencyNamedIn($request), goods: [],
            ))?->withoutPayingLater(), open: null, isShut: false),
            default => $this->forTheBasket($request),
        };
    }

    /** The plans a way of the list has for this basket. An empty list is an answer: the customer finds them on the page of the provider. */
    public function plans(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'payment_method' => 'required|string|max:191',
            'address_id' => 'nullable|integer',
            'coupon_code' => 'nullable|string|max:191',
            'current_currency_code' => 'nullable|string|max:10',
        ]);

        return $validator->fails()
            ? $this->said(['errors' => Helpers::validationErrorProcessor($validator)], status: 403)
            : $this->said(['plans' => $this->door->plansOfTheBasket(
                request: $request, couponCode: $request['coupon_code'], addressId: $this->addressOfTheCaller($request), withTheSign: false,
            )]);
    }

    /** What became of a payment, for an app that was closed while it was under way. */
    public function payment(Request $request, string $paymentId): JsonResponse
    {
        [$payerId, $isGuest] = $this->door->payerOf($request);
        $state = $this->openPayments->stateOf(paymentId: $paymentId, payerId: $payerId, isGuest: $isGuest);

        return $state === null
            ? $this->said(['message' => translate('answer_no_such_payment')], status: 404)
            : $this->said(['payment_id' => $paymentId, 'state' => $state]);
    }

    private function forTheBasket(Request $request): JsonResponse
    {
        $amount = $this->door->amountOfTheBasket(request: $request, couponCode: $request['coupon_code']);
        $isBeingPaid = $this->door->openPaymentOf($request);

        return $this->answer(
            offered: $this->door->waysOfTheBasket(request: $request, amount: $amount, addressId: $this->addressOfTheCaller($request)),
            open: $isBeingPaid ?? $this->door->newestOpenPaymentOf($request),
            isShut: $isBeingPaid !== null,
        );
    }

    private function forTheOrder(Request $request): JsonResponse
    {
        $order = $this->orderOfTheCaller($request);
        if ($order === null) {
            return $this->said(['message' => translate('Order_not_found')], status: 404);
        }

        $open = $this->openPayments->forTheOrder((int) $order->id);

        return $this->answer(
            offered: $this->door->waysOfTheOrder(request: $request, order: $order),
            open: $open,
            isShut: $open?->holdsBack() === true,
        );
    }

    /** `methods` is null where nothing is chosen the new way, and then the lists of the config stand; empty is an answer. */
    private function answer(?OfferedWays $offered, ?OpenPayment $open, bool $isShut): JsonResponse
    {
        return $this->said([
            'market' => $offered?->context->market ?? $this->context->market(),
            'currency' => $offered?->context->currency,
            'amount' => $offered?->context->amount,
            'version' => $offered?->version,
            'seen' => $offered?->seen(),
            'methods' => $offered === null ? null : array_map(static fn (WayToPay $way): array => $way->toTheApp(), $isShut ? [] : $offered->ways),
            // Every way by its key as it stands on the page, with the shop's own ones the answer does not speak of: an app shows none that is not here.
            'in_order' => $offered === null ? null : ($isShut ? [] : $offered->inOrder()),
            'open_payment' => $open?->toTheApp(),
            'is_being_paid' => $isShut,
            'customer_email' => $this->email->asks(request: request(), gateways: $this->gatewaysOnThePage(offered: $offered))?->toTheApp(),
        ]);
    }

    /** @return list<string> where the market is not asked, those of the lists of the config may be any */
    private function gatewaysOnThePage(?OfferedWays $offered): array
    {
        return $offered === null
            ? CustomerEmailRule::GATEWAYS_THAT_NEED_IT
            : array_map(static fn (WayToPay $way): string => $way->key, $offered->ways);
    }

    /** @param array<string, mixed> $body */
    private function said(array $body, int $status = 200): JsonResponse
    {
        return response()->json(data: $body, status: $status, headers: ['Cache-Control' => 'no-store, private']);
    }

    /** An address is read for the country it is in, so somebody else's says nothing here either. */
    private function addressOfTheCaller(Request $request): ?int
    {
        [$payerId, $isGuest] = $this->door->payerOf($request);

        return $this->context->addressOf(addressId: $request['address_id'], customerId: $payerId, isGuest: $isGuest);
    }

    private function orderOfTheCaller(Request $request): ?Order
    {
        [$payerId, $isGuest] = $this->door->payerOf($request);
        $order = Order::query()->whereKey($request['order_id']);

        return match (true) {
            $payerId === null => null,
            $isGuest => app(WhatAGuestReadsBack::class)->ordersOf(query: $order, guestId: $payerId)->first(),
            default => $order->ownedByCustomer(customerId: $payerId)->first(),
        };
    }
}
