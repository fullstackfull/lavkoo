<?php

namespace App\Services\Payments;

use App\Exceptions\GatewayNotConfirmedForMarketException;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Container\Attributes\Singleton;

/**
 * Whether the market a payment is being started in is one the provider has CONFIRMED for that gateway (D2-05).
 *
 * `GatewayCapabilityRegistry` held this fact and nothing asked it at the moment it matters. The readiness report
 * asked it -- about a market an operator is about to open -- and the register could therefore say a market was not
 * ready while that same market's checkout went on handing payments to the very gateway the register refuses. A
 * default-deny record that only a report consults denies nothing.
 *
 * This is the third guard of `Payment::generate_link`, beside the two already there, and it is deliberately the
 * same SHAPE as the second: one question asked before the `payment_requests` row is written, so a refusal costs the
 * customer a message and not a half-started payment at a provider. The three ask three different things:
 *
 *  - {@see \App\Services\Storefront\StorefrontPaymentMethods} -- is this method switched off for the storefront;
 *  - {@see \App\Services\Storefront\GatewayCurrencyPolicy} -- can the GATEWAY take this storefront's currency, from
 *    the gateway's own declared list;
 *  - this -- has the PROVIDER confirmed this gateway for this market, in this currency. A country named in
 *    documentation counts for nothing, which is the foundation rule the register exists to hold.
 *
 * **IT REFUSES NOTHING ON TWO SEPARATE COUNTS, AND BOTH SHIP CLOSED.** The register's own mode ships `off`
 * (`gcc.payments.capabilities.mode`), where it is not consulted at all; and no market is being served while
 * storefronts are off, in a panel, on a seller route or in a queue, so {@see StorefrontCatalog::country()} answers
 * null and there is no market to ask about. Today's Saudi platform satisfies both, so this adds one config read to
 * a payment start and changes no answer.
 *
 * **The market is the one being SERVED, not the one the order is delivered to.** A gateway confirmation is a fact
 * about the merchant account the money lands in -- whose account it is, in which country, under whose licence -- and
 * that is the shop's, not the shopper's. A Saudi shop selling to a customer in Kuwait settles into its Saudi
 * account, so the Saudi cell is the one that has to be confirmed. The DESTINATION is judged by the routing rules
 * and by `PaymentMethodsOnTheRoute`, which is a different question and already asked.
 *
 * The METHOD dimension of a cell is not asked here, and that is a limit rather than an omission: a
 * `payment_requests` row names a gateway (`payment_method` is the gateway key), and which instrument the shopper
 * will pick inside the provider's own page is not known until they are on it. A cell that names methods therefore
 * still grants the gateway at the start, and its methods are judged where a method is known.
 */
#[Singleton]
final class ConfirmedGatewayPolicy
{
    public function __construct(private readonly GatewayCapabilityRegistry $capabilities)
    {
    }

    public function assertConfirmed(string $gateway, string $currencyCode): void
    {
        $refusal = $this->refusalFor(gateway: $gateway, currencyCode: $currencyCode);

        if ($refusal === null) {
            return;
        }

        throw new GatewayNotConfirmedForMarketException(
            gateway: PaymentGatewayCatalog::canonicalKey($gateway),
            country: (string) StorefrontCatalog::country(),
            currencyCode: strtoupper($currencyCode),
            refusal: $refusal,
        );
    }

    /**
     * The same question as an answer rather than an exception, for a caller that LISTS what a market may offer.
     *
     * One rule asked two ways, which is the property the sibling policy's own docblock names: a gateway this lets
     * through is one `assertConfirmed` would not refuse, and one it hides is one that would have been refused at the
     * customer's checkout.
     */
    public function confirms(string $gateway, string $currencyCode): bool
    {
        return $this->refusalFor(gateway: $gateway, currencyCode: $currencyCode) === null;
    }

    /**
     * Why this gateway may not take this payment, or null when it may.
     *
     * Null while the register is off and null when no market is being served -- the two states today's platform is
     * always in. The words are the register's own refusal constants, so what a log says is what an operator would
     * have to go and obtain.
     */
    public function refusalFor(string $gateway, string $currencyCode): ?string
    {
        if (!$this->capabilities->isEnforced()) {
            return null;
        }

        $country = StorefrontCatalog::country();

        if ($country === null) {
            return null;
        }

        // The spellings of one gateway are declared in one place, so the cell an operator wrote and the key a
        // payment carries can never be two different gateways (PaymentGatewayCatalog::ALIASES).
        return $this->capabilities->refusalFor(
            gateway: PaymentGatewayCatalog::canonicalKey($gateway),
            country: $country,
            currency: $currencyCode,
        );
    }
}
