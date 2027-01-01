<?php

namespace App\Services\Payments\Gateways;

use App\Models\PaymentRequest;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;

/**
 * For a controller of a gateway that keeps what it calls the gateway with on itself. Before each call about a payment it is given the credentials of the
 * account of that payment, under the names the settings of the shop have always had, so what it sends does not change with whose they are.
 *
 * The controller keeps them on itself and never in the configuration of the application: what is there outlives the payment in a worker.
 */
trait TakesTheAccountOfAPayment
{
    private const THE_SHOPS = 0;

    /** The number of the account whose credentials are in use, and null while none are. */
    private ?int $accountInUse = null;

    abstract public function payment_config($key, $settings_type): object|null;

    /** @param object|null $values the credentials by name, null where there are none to call with */
    abstract private function useSettings(?object $values, string $mode): void;

    /** A row whose mode is neither live nor test holds nothing to call with, and is no reason to fail: a controller is made whenever routes are listed. */
    private function useTheSettingsOfTheShop(): void
    {
        $config = $this->payment_config(self::GATEWAY, 'payment_config');
        $mode = (string) ($config?->mode ?? '');
        $values = match ($mode) {
            GatewayAccountRegistry::ENVIRONMENT_LIVE => json_decode((string) $config->live_values),
            GatewayAccountRegistry::ENVIRONMENT_TEST => json_decode((string) $config->test_values),
            default => null,
        };

        $this->accountInUse = self::THE_SHOPS;
        $this->useSettings(values: is_object($values) ? $values : null, mode: $mode);
    }

    /** Whether there is an account to call the gateway with about this payment. Where there is none nothing may be sent. */
    private function takesTheAccountOf(PaymentRequest $payment): bool
    {
        $account = app(AccountOfThePayment::class)->of(gateway: self::GATEWAY, payment: $payment);

        if ($account === WhoseAccount::NobodysToUse) {
            $this->accountInUse = null;
            $this->useSettings(values: null, mode: '');

            return false;
        }

        if ($account === WhoseAccount::TheShops) {
            if ($this->accountInUse !== self::THE_SHOPS) {
                $this->useTheSettingsOfTheShop();
            }

            return true;
        }

        $values = [];
        foreach (GatewayAccountSecrets::fieldsOf(gateway: self::GATEWAY) as $name) {
            $values[$name] = $account->secret($name) ?? '';
        }
        $this->accountInUse = $account->id;
        $this->useSettings(values: (object) $values, mode: $account->isTest() ? GatewayAccountRegistry::ENVIRONMENT_TEST : GatewayAccountRegistry::ENVIRONMENT_LIVE);

        return true;
    }
}
