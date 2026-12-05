<?php

namespace Tests\Feature\Payments;

use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\PaymentGatewayCatalog;
use Tests\TestCase;

/**
 * Tabby and Tamara are LISTED in the capability register and CONFIRMED NOWHERE (D2-09).
 *
 * Buy-now-pay-later is asked for in the six markets and this platform has no adapter for either provider: the owner's Q-09 (which
 * provider, in which markets, on whose merchant account) and Q-33 (the written confirmation per market) are open. Until they are answered
 * the only honest state is the one this file pins -- the gateways are named, so a readiness report can say what is still to be obtained,
 * and not one cell grants anything:
 *
 *  1. both are listed in all six markets, and every cell refuses for the same reason: nobody has confirmed it;
 *  2. under `enforce` neither is confirmed for any market, currency or method, and `confirmedOf()` drops them from any list;
 *  3. while the register is `off` -- which is how it ships -- the register is not consulted, so listing them changes nothing;
 *  4. neither gateway is in the payment catalogue, so no checkout, no app and no admin screen can offer one in either mode.
 *
 * The day a cell is filled in, it is filled in with the provider's written confirmation, and the adapter is built after Q-09. This test
 * turns red if a cell is confirmed in code, which is the point: a BNPL method must not become offerable by a configuration edit.
 */
class BnplIsListedUnconfirmedTest extends TestCase
{
    private const PROVIDERS = ['tabby', 'tamara'];

    private function registry(): GatewayCapabilityRegistry
    {
        return app(GatewayCapabilityRegistry::class);
    }

    public function test_the_register_ships_off_so_listing_them_refuses_and_grants_nothing(): void
    {
        $this->assertSame(GatewayCapabilityRegistry::OFF, $this->registry()->mode(), 'the register ships off');

        foreach (self::PROVIDERS as $gateway) {
            foreach (GatewayCapabilityRegistry::MARKETS as $market) {
                $this->assertTrue(
                    $this->registry()->confirms(gateway: $gateway, country: $market),
                    'while the register is off it answers true for everything, as it does for every other gateway: listing a cell must not start refusing on its own',
                );
            }
        }
    }

    public function test_every_shipped_cell_of_both_providers_is_unconfirmed(): void
    {
        $cells = (array) config('gcc.payments.capabilities.gateways');

        foreach (self::PROVIDERS as $gateway) {
            $this->assertArrayHasKey($gateway, $cells, $gateway . ' is not listed, so a readiness report cannot name what is still to be obtained for it');
            $this->assertSame(
                GatewayCapabilityRegistry::MARKETS,
                array_keys((array) $cells[$gateway]),
                $gateway . ' is not listed in the six markets, in the order the platform names them',
            );

            foreach ((array) $cells[$gateway] as $market => $cell) {
                $this->assertFalse($cell['confirmed'] ?? null, "{$gateway} in {$market} carries confirmed true in code; a provider confirmation is written down with evidence, never shipped");
                $this->assertNull($cell['provider'] ?? null, "{$gateway} in {$market} names who confirmed it");
                $this->assertNull($cell['confirmed_on'] ?? null, "{$gateway} in {$market} carries a confirmation date");
                $this->assertSame([], $cell['currencies'] ?? null, "{$gateway} in {$market} confirms a currency");
            }
        }
    }

    public function test_under_enforce_neither_is_confirmed_anywhere_and_both_are_dropped_from_a_list(): void
    {
        config(['gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::ENFORCE]);

        $this->assertTrue($this->registry()->isEnforced());

        foreach (self::PROVIDERS as $gateway) {
            foreach (GatewayCapabilityRegistry::MARKETS as $market) {
                $this->assertSame(
                    GatewayCapabilityRegistry::NOT_CONFIRMED,
                    $this->registry()->refusalFor(gateway: $gateway, country: $market),
                    "{$gateway} is refused in {$market} because nobody confirmed it, and for no other reason",
                );
                $this->assertFalse($this->registry()->confirms(gateway: $gateway, country: $market, currency: 'SAR', method: 'bnpl'));
                $this->assertSame(
                    [],
                    $this->registry()->confirmedOf(gateways: [$gateway], country: $market, currency: 'SAR', method: 'bnpl'),
                    "{$gateway} survived a confirmed-only list for {$market}",
                );
            }
        }
    }

    public function test_the_whole_register_is_readable_as_what_is_still_to_be_obtained(): void
    {
        $rows = array_values(array_filter(
            $this->registry()->entries(),
            static fn (array $row): bool => in_array($row['gateway'], self::PROVIDERS, true),
        ));

        $this->assertCount(count(self::PROVIDERS) * count(GatewayCapabilityRegistry::MARKETS), $rows, 'the register does not report a row per provider per market');

        foreach ($rows as $row) {
            $this->assertSame(GatewayCapabilityRegistry::NOT_CONFIRMED, $row['refusal'], 'a row of the report does not say what is missing');
            $this->assertSame(['BNPL'], $row['methods'], 'a row does not say which method the cell is about, so a report cannot group them');
        }
    }

    public function test_neither_provider_is_in_the_payment_catalogue_so_nothing_can_offer_one(): void
    {
        $catalogue = array_map('strtolower', array_merge(
            PaymentGatewayCatalog::defaultKeys(),
            array_keys(PaymentGatewayCatalog::startRoutes()),
        ));

        foreach (self::PROVIDERS as $gateway) {
            $this->assertNotContains(
                $gateway,
                $catalogue,
                $gateway . ' is in the payment catalogue while no adapter for it exists: a checkout would offer a method that cannot take a payment',
            );
        }
    }
}
