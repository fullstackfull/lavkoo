<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * Whether buy-now-pay-later is switched on, and which gateways and markets it concerns (D2-09).
 *
 * `gcc.payments.bnpl.mode` ships **`off`**, and off is the platform of today exactly: no gateway is in the payment
 * catalogue, {@see BnplEligibility::offers()} is false for everything, no route accepts a provider notification and
 * {@see BnplSettlement} refuses every operation. The two tables exist and stay empty.
 *
 * `prepared` is the only other reading, and it is deliberately NOT called `on`. It makes the payment start, the state
 * machine, the attempt ledger, the notification path and the sweep LIVE -- which is what lets them be driven by an
 * integration test, an operator on a staging copy, and a provider's own sandbox once there is one -- while still granting
 * nothing by itself: {@see BnplEligibility} continues to require a bound adapter, a positively confirmed capability cell,
 * a recorded amount range and the storefront's own active account, and **shipped configuration has none of them**. So
 * turning this to `prepared` on a production server would change nothing that a customer sees, because there is nothing
 * for it to offer yet. The adapter is the owner's Q-09.
 *
 * There is no `enforce`/`off` pair as the capability registry has, because there is nothing to enforce against: this
 * switch does not change a rule, it decides whether a path exists.
 */
#[Singleton]
final class BnplMode
{
    /** Nothing exists: no offer, no notification accepted, no operation permitted. How it ships. */
    public const OFF = 'off';

    /** The path is live and grants nothing on its own; see the class comment. */
    public const PREPARED = 'prepared';

    /** The method name the capability register's cells are confirmed for. */
    public const METHOD = 'bnpl';

    /**
     * What a payment has to be for (`payment_requests.attribute`): an order. A wallet topped up on credit would be a loan with nothing bought,
     * and nothing but an order has an exactly-once rule for an interrupted hook to lean on ({@see BnplOrderRelease}).
     */
    public const PAYS_FOR = 'order';

    /** Off wherever there are no settings to read, which is every reader of the payment catalogue that runs without an application. */
    public function mode(): string
    {
        return app()->bound('config') && (string) config('gcc.payments.bnpl.mode') === self::PREPARED ? self::PREPARED : self::OFF;
    }

    public function isOn(): bool
    {
        return $this->mode() === self::PREPARED;
    }

    /**
     * The configured buy-now-pay-later gateways, lower-cased.
     *
     * Read from the capability register's own gateway list filtered to those whose cells name this method, so that a
     * gateway cannot be buy-now-pay-later here and something else there. A gateway added to the register tomorrow
     * with `methods: ['bnpl']` is one of these without a second list being edited.
     *
     * @return list<string>
     */
    public function gateways(): array
    {
        $gateways = [];

        foreach ((array) config('gcc.payments.capabilities.gateways', []) as $gateway => $markets) {
            foreach ((array) $markets as $entry) {
                $methods = array_map('strtolower', array_map('strval', (array) ($entry['methods'] ?? [])));
                if (in_array(self::METHOD, $methods, true)) {
                    $gateways[] = strtolower((string) $gateway);
                    continue 2;
                }
            }
        }

        sort($gateways);

        return array_values(array_unique($gateways));
    }

    /**
     * Is this one of them, and is the path there at all? What every shared payment reader asks before it answers anything about a gateway of
     * this kind, so that with the switch off each of them goes on answering exactly what it answers about a gateway nobody ever heard of.
     */
    public function concerns(string $gateway): bool
    {
        return $this->isOn() && in_array(strtolower($gateway), $this->gateways(), true);
    }

    /**
     * Which of a company's two merchant accounts a payment is started against, `test` or `live`. Every other gateway reads this from its row in
     * the platform's gateway settings, and these gateways have none: the credentials are a company's own.
     */
    public function environment(): string
    {
        return GatewayAccountRegistry::environment(config('gcc.payments.bnpl.environment'));
    }

    /**
     * The currencies the provider has confirmed it takes this method in, in the market being served, or in any where none is: what the shared
     * readers of a gateway's currencies are told, in the shape the platform's own list has. A gateway this switch does not concern declares
     * nothing here.
     *
     * @return array<string, string> currency code => the same code
     */
    public function currenciesOf(string $gateway): array
    {
        if (!$this->concerns($gateway)) {
            return [];
        }

        $register = app(GatewayCapabilityRegistry::class);
        $market = StorefrontCatalog::country();
        $currencies = [];

        foreach ($register->entries() as $cell) {
            if (strcasecmp($cell['gateway'], $gateway) === 0
                && in_array($market, [null, $cell['country']], true)
                && $register->refusalFor(gateway: $cell['gateway'], country: $cell['country'], method: self::METHOD) === null) {
                $currencies = [...$currencies, ...$cell['currencies']];
            }
        }

        return array_combine($currencies, $currencies);
    }

    /**
     * The countries this platform sells in, from the one place that says so: a provider confirms a country and records its limits for it, so a second
     * shop in one of them is not a cell of its own.
     *
     * @return list<string>
     */
    public function markets(): array
    {
        return StorefrontResolver::fromConfig()->countriesServed();
    }
}
