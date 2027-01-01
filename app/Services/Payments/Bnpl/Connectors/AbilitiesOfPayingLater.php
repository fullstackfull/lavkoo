<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Bnpl\Providers\TabbyRegion;
use App\Services\Payments\Bnpl\Providers\TamaraCountry;
use App\Services\Payments\Engine\Contracts\KnowsAbilities;
use App\Services\Payments\Engine\Data\GatewayAbility;

/**
 * Where each provider of paying later says it works today, with the page that says so and the day it was read.
 *
 * A merchant is proved for orders of its own country alone: no document says that one may sell into another. A country that is not here is added in the
 * panel with its proof and a second person, as long as it speaks the same protocol on the same servers.
 */
final class AbilitiesOfPayingLater implements KnowsAbilities
{
    private const READ_ON = '2027-01-01';

    public function abilities(): iterable
    {
        foreach (TabbyRegion::cases() as $region) {
            yield $this->ofOneCountry(
                gateway: TabbyConnector::KEY,
                country: $region->country(),
                currency: $region->currency(),
                protocol: TabbyConnector::PROTOCOL,
                source: 'https://docs.tabby.ai/api-reference/overview',
                region: $region->value,
            );
        }
        foreach (TamaraCountry::cases() as $country) {
            yield $this->ofOneCountry(
                gateway: TamaraConnector::KEY,
                country: $country->value,
                currency: $country->currency(),
                protocol: TamaraConnector::PROTOCOL,
                source: 'https://docs.tamara.co/reference/createcheckoutsession',
            );
        }
        yield $this->ofOneCountry(gateway: DeemaConnector::KEY, country: 'KW', currency: 'KWD', protocol: DeemaConnector::PROTOCOL, source: 'https://docs.deema.me/docs/getting-started');
        yield $this->ofOneCountry(gateway: TalyConnector::KEY, country: 'KW', currency: 'KWD', protocol: TalyConnector::PROTOCOL, source: 'https://docs.taly.io/docs/create-an-order');
        // No page of Madfu writes the currency an amount is in, so its country is announced and waits for a proof.
        yield $this->ofOneCountry(
            gateway: MadfuConnector::KEY,
            country: 'SA',
            currency: MadfuConnector::CURRENCY,
            protocol: MadfuConnector::PROTOCOL,
            source: 'https://madfuapis.readme.io/reference/createorder',
            provedOn: null,
        );
    }

    private function ofOneCountry(
        string $gateway,
        string $country,
        string $currency,
        string $protocol,
        string $source,
        ?string $region = null,
        ?string $provedOn = self::READ_ON,
    ): GatewayAbility {
        return new GatewayAbility(
            gateway: $gateway,
            country: $country,
            region: $region,
            orderCountries: [$country],
            currencies: [$currency => []],
            channels: array_column(PaymentChannel::cases(), 'value'),
            protocol: $protocol,
            source: $source,
            provedOn: $provedOn,
        );
    }
}
