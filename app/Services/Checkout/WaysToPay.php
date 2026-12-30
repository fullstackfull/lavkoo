<?php

namespace App\Services\Checkout;

use App\Exceptions\CheckoutRefusedException;
use App\Models\Cart;
use App\Services\Fulfillment\CheckoutCodGuard;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Storefront\StorefrontPaymentMethods;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * May this way to pay be used now, for this basket and this customer? The one place that answers it.
 *
 * Every door that places an order, starts a payment or pays the balance of an order asks here, so that what the panel switches off is off at the door and
 * not only on the page. The till is no such door: its own ways to pay are the shop's. A payment a gateway already took is not asked either.
 *
 * A shop that holds no setting for a way to pay has switched nothing off.
 */
class WaysToPay
{
    public const WALLET = 'wallet';

    private const ON = 1;

    public function __construct(private readonly CheckoutCodGuard $cash, private readonly BnplMode $payLater)
    {
    }

    /**
     * Refuses a way to pay that is switched off, whatever is paid with it. Anything that is none of the four names is the name of a gateway.
     */
    public function assertIsOpen(string $method): void
    {
        $this->refuseWith(message: $this->whyItIsClosed($method), reason: 'payment-method');
    }

    /**
     * Refuses a new order that may not be paid this way: the way is closed, the shop sells to no guests, or the basket cannot be paid so.
     *
     * @param list<int|string> $cartGroupIds
     */
    public function assertMayPayANewOrder(string $method, bool $isAGuest, array $cartGroupIds): void
    {
        $this->assertIsOpen(method: $method);

        if ($isAGuest && $this->isSwitchedOff(getWebConfig(name: 'guest_checkout'))) {
            $this->refuseWith(message: translate('please_login_your_account'), reason: 'guest-checkout');
        }

        if ($method === StorefrontPaymentMethods::CASH_ON_DELIVERY) {
            $this->refuseWith(message: $this->whyCashCannotBeCollected($cartGroupIds), reason: 'payment-method');
        }
    }

    private function whyItIsClosed(string $method): ?string
    {
        if ($method === self::WALLET) {
            return $this->isSwitchedOff(getWebConfig(name: 'wallet_status')) ? translate('wallet_is_deactivated') : null;
        }

        $setting = in_array($method, StorefrontPaymentMethods::METHODS, true) ? $method : StorefrontPaymentMethods::DIGITAL_PAYMENT;
        $isClosed = $this->isSwitchedOff(getWebConfig(name: $setting)) || ($setting !== $method && $this->isAGatewaySwitchedOff($method));

        return $isClosed ? translate('this_payment_method_is_not_available_now') : null;
    }

    private function isSwitchedOff(mixed $setting): bool
    {
        $status = is_array($setting) ? $setting['status'] ?? null : $setting;

        return $status !== null && (int) $status !== self::ON;
    }

    /** A gateway that is paid later is offered by its own rule and stands in no list of the platform ({@see \App\Services\Payments\Bnpl\BnplOffer}). */
    private function isAGatewaySwitchedOff(string $gateway): bool
    {
        if ($this->payLater->concerns($gateway)) {
            return false;
        }

        try {
            $isActive = DB::table('addon_settings')->where(['settings_type' => 'payment_config', 'key_name' => $gateway])->value('is_active');
        } catch (QueryException) {
            // A shop that is still being installed holds no gateways yet, and so none that is switched off.
            return false;
        }

        return $isActive !== null && (int) $isActive !== self::ON;
    }

    /** @param list<int|string> $cartGroupIds */
    private function whyCashCannotBeCollected(array $cartGroupIds): ?string
    {
        if ($cartGroupIds === []) {
            return null;
        }

        $kinds = Cart::whereIn('cart_group_id', $cartGroupIds)->where('is_checked', 1)->distinct()->pluck('product_type');

        return $kinds->isNotEmpty() && !$kinds->contains('physical')
            ? translate('cash_on_delivery_needs_something_to_deliver')
            : $this->cash->blockedReason(cartGroupIds: $cartGroupIds);
    }

    private function refuseWith(?string $message, string $reason): void
    {
        if ($message !== null) {
            throw new CheckoutRefusedException(message: $message, reason: $reason);
        }
    }
}
