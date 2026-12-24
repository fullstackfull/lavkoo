<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * What the page of the companies' accounts says of one with a pay-later provider: which credentials it asks for, where the provider sends its
 * notifications, and whether the customers of its country are offered the method or what is still missing (D2-09).
 *
 * The answer to "is it offered" is {@see BnplEligibility}'s own, asked about no order in particular, so the page can never call a method offered that
 * the checkout would leave out. It is asked of the accounts of the mode the server is in alone: the others take no payment, whatever they hold.
 */
#[Singleton]
final class BnplAccountCard
{
    /** The account belongs to the mode the server is not in. */
    public const OF_THE_OTHER_MODE = 'this_server_starts_pay_later_payments_in_the_other_mode';

    public function __construct(private readonly BnplMode $mode, private readonly BnplEligibility $eligibility)
    {
    }

    /** @return array{credentials: list<string>, notified_at: string, secret_travels_in: ?string, refusal: ?string}|null null for an account of any other gateway */
    public function of(string $gateway, string $country, string $environment): ?array
    {
        if (!in_array($gateway, $this->mode->gateways(), true)) {
            return null;
        }

        return [
            'credentials' => GatewayAccountSecrets::neededToTakePayments(gateway: $gateway),
            'notified_at' => route('payments.bnpl.notification', ['provider' => $gateway]),
            'secret_travels_in' => $gateway === TabbyProvider::GATEWAY ? TabbyProvider::NOTIFICATION_HEADER : null,
            'refusal' => $this->refusalOf(gateway: $gateway, country: $country, environment: $environment),
        ];
    }

    private function refusalOf(string $gateway, string $country, string $environment): ?string
    {
        return $this->mode->isOn() && $environment !== $this->mode->environment()
            ? self::OF_THE_OTHER_MODE
            : $this->eligibility->refusalFor($gateway, $country, StorefrontResolver::fromConfig()->currencyOf($country), amount: null);
    }
}
