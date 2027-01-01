<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Models\OtoAccount;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Fulfillment\Support\ProviderAccount;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\OtoSimulator;

/** A shop with the tables of OTO, and OTO itself played by the simulator. No account, until a test opens one. */
abstract class OtoTestCase extends FulfillmentTestCase
{
    protected OtoSimulator $oto;

    protected function setUp(): void
    {
        parent::setUp();

        OtoSchema::flush();
        foreach (glob(database_path('migrations/2027_09_04_*.php')) as $file) {
            (require $file)->up();
        }
        $this->oto = OtoSimulator::start();
    }

    /** @param list<OtoSwitch> $open @param array<string, mixed> $facts what the simulated account holds */
    protected function otoAccount(
        string $refreshToken = 'sim-refresh-one',
        array $open = [],
        string $plan = 'EnterprisePackage',
        string $country = 'SA',
        OtoEnvironment $environment = OtoEnvironment::Test,
        array $facts = [],
    ): OtoAccount {
        $this->oto->account(refreshToken: $refreshToken, plan: $plan, base: $environment->baseUrl(), facts: $facts);
        $account = $this->accounts()->open(name: 'Simulated account', environment: $environment, country: $country);

        return $this->accounts()->save(
            id: $account->id,
            enabled: true,
            settings: ['switches' => array_fill_keys(array_map(static fn (OtoSwitch $switch): string => $switch->value, $open), true)],
            secrets: [OtoAccounts::REFRESH_TOKEN => $refreshToken],
        );
    }

    protected function accounts(): OtoAccounts
    {
        return app(OtoAccounts::class);
    }

    protected function handle(OtoAccount $account): ProviderAccount
    {
        return $this->accounts()->configOf($account->refresh())->account();
    }
}
