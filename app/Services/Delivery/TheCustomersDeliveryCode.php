<?php

namespace App\Services\Delivery;

use App\Models\Order;
use App\Services\Notification\PushToOneDevice;
use App\Services\Storefront\OrderNotificationContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The code a customer gives the rider at the door, for a shop that asks for one (the option "order verification").
 *
 * While the option is on, a rider neither finishes an order nor marks it paid before the customer's code was entered. What the staff and the shops do
 * in their panels does not ask here. While it is off nobody is asked for anything.
 */
final class TheCustomersDeliveryCode
{
    /** What a rider's claim on an order has to find in its row, in the statement that makes the move: a code replaced a moment before takes the proof away. */
    public const ENTERED = ['verification_status' => 1];

    private const WRONG_CODES_ALLOWED = 5;

    private const WAIT_AFTER_THEM_IN_SECONDS = 900;

    public function __construct(private readonly PushToOneDevice $push)
    {
    }

    public function isAskedFor(): bool
    {
        return (int) getWebConfig(name: 'order_verification') === 1;
    }

    /** Whether a rider has to enter the customer's code before this order goes on. */
    public function isMissingOn(Order $order): bool
    {
        return $this->isAskedFor() && !$order->verification_status;
    }

    /**
     * Compares what a rider typed with the code of the order, the row held, so that the answer is about the code the order has now.
     *
     * An order without a code is proven by nothing. The wrong codes are counted for the order and not for the code or the rider: neither a new code
     * nor another telephone starts the count again.
     */
    public function enter(Order $order, mixed $typed): DeliveryCodeAnswer
    {
        return DB::transaction(function () use ($order, $typed): DeliveryCodeAnswer {
            $code = $this->codeOf(Order::query()->lockForUpdate()->findOrFail($order->id));
            $wrongCodes = 'delivery-code:' . $order->id;

            if (RateLimiter::tooManyAttempts($wrongCodes, self::WRONG_CODES_ALLOWED)) {
                return DeliveryCodeAnswer::TooManyWrongCodes;
            }

            if ($code === null || !is_scalar($typed) || !hash_equals($code, (string) $typed)) {
                RateLimiter::hit($wrongCodes, self::WAIT_AFTER_THEM_IN_SECONDS);

                return DeliveryCodeAnswer::Wrong;
            }

            RateLimiter::clear($wrongCodes);
            $this->write($order, ['verification_status' => 1]);

            return DeliveryCodeAnswer::Right;
        });
    }

    /** Gives the order a new code, which nobody has entered yet. */
    public function replace(Order $order): string
    {
        return $this->put(order: $order, code: $this->aNewCode());
    }

    /**
     * Sends the customer a new code, and says whether it left.
     *
     * A code the customer already has is not taken from them for one that did not reach them. An order that has none is given one all the same: the
     * customer reads it on the page of the order.
     */
    public function sendANewOne(Order $order): bool
    {
        $code = $this->aNewCode();
        $isSent = $this->send(order: $order, code: $code);

        if ($isSent || $this->codeOf($order) === null) {
            $this->put(order: $order, code: $code);
        }

        return $isSent;
    }

    /** The code of the order, or nothing: an order the till sold over the counter holds a zero. */
    public function codeOf(Order $order): ?string
    {
        $code = (string) $order->verification_code;

        return trim($code, '0 ') === '' ? null : $code;
    }

    private function aNewCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    private function put(Order $order, string $code): string
    {
        $this->write($order, ['verification_code' => $code, 'verification_status' => 0]);

        return $code;
    }

    /** In the language of the customer and through the account of the market the order was sold in. */
    private function send(Order $order, string $code): bool
    {
        $fcmToken = $order->is_guest ? null : $order->customer?->cm_firebase_token;

        return filled($fcmToken) && OrderNotificationContext::within(order: $order, userType: 'customer', callback: fn (): bool => $this->push->send(
            fcmToken: $fcmToken,
            data: [
                'title' => translate('order_verification_code'),
                'description' => translate('order_verification_code') . ' ' . $code,
                'order_id' => $order->id,
                'image' => '',
                'type' => 'order',
            ] + OrderNotificationContext::marketOf(order: $order),
        ));
    }

    /** Written whatever the model in hand last read, because the row may have moved since. @param array<string, mixed> $columns */
    private function write(Order $order, array $columns): void
    {
        Order::query()->whereKey($order->id)->update($columns);
        $order->forceFill($columns)->syncOriginalAttributes(array_keys($columns));
    }
}
