<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * Whether buy-now-pay-later is switched on, and which gateways and markets it concerns (D2-09).
 *
 * `gcc.payments.bnpl.mode` ships **`off`**, and off is the platform of today exactly: no gateway is in the payment
 * catalogue, {@see BnplEligibility::offers()} is false for everything, no route accepts a provider notification and
 * {@see BnplSettlement} refuses every operation. The two tables exist and stay empty.
 *
 * `prepared` is the only other reading, and it is deliberately NOT called `on`. It makes the state machine, the
 * attempt ledger and the notification path LIVE -- which is what lets them be driven by an integration test, an
 * operator on a staging copy, and a provider's own sandbox once there is one -- while still granting nothing by
 * itself: eligibility continues to require a positively confirmed capability cell and a recorded amount range, and
 * **both are empty in shipped configuration**. So turning this to `prepared` on a production server would change
 * nothing that a customer sees, because there is nothing for it to offer yet. Taking real money needs this, a
 * confirmed cell, a recorded range AND an adapter, and the adapter is the owner's Q-09.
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

    public function mode(): string
    {
        return (string) config('gcc.payments.bnpl.mode') === self::PREPARED ? self::PREPARED : self::OFF;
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
     * The markets this platform sells in, from the one place that says so.
     *
     * @return list<string>
     */
    public function markets(): array
    {
        return StorefrontResolver::fromConfig()->configuredCountries();
    }
}
