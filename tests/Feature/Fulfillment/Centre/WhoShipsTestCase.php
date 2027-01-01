<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Models\Admin;
use App\Models\CarrierAccount;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\Decision\Data\DocumentedRoad;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fulfillment\AdminPagesTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\Fulfillment\SimulatedConnector;

/** The pages of "who ships for whom" over two made-up companies. Nothing leaves: a request to anybody is a failure. */
abstract class WhoShipsTestCase extends AdminPagesTestCase
{
    use BuildsAdminEmployees;
    use OpensCarrierAccounts;

    protected const KEY = 'bosta-key-SECRET-77';

    protected SimulatedConnector $bosta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carrierAccountTables();
        foreach (['2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns', '2027_02_22_100100_keep_each_accounts_lists_apart', '2026_11_27_100000_create_legal_entities_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        Http::preventStrayRequests();
        config(['fulfillment.providers.bosta.secret_keys' => ['api_key']]);
        $this->bosta = SimulatedConnector::as('bosta', services: [new CarrierService('shipping', 'bosta_shipping'), new CarrierService('fulfilment', 'bosta_fulfilment')]);
        $this->bosta->roads = [new DocumentedRoad(branch: 'EG', from: 'EG', to: 'EG', evidence: SimulatedConnector::readHere(), cash: true)];
        SimulatedConnector::as('mylerz');
    }

    protected function at(AccountOfACompany $account, string $page, array $with = []): string
    {
        return route('admin.fulfillment-providers.who-ships.' . $page, [$account->provider, $account->id] + $with);
    }

    protected function standing(AccountOfACompany $account): StandingOfAnAccount
    {
        return app(StandingOfAccounts::class)->of($account);
    }

    protected function row(AccountOfACompany $account): CarrierAccount
    {
        return CarrierAccount::findOrFail($account->id);
    }

    protected function asAnEmployeeWith(string ...$modules): Admin
    {
        $employee = $this->employeeHolding(array_values($modules));
        $this->actingAs($employee, 'admin');

        return $employee;
    }
}
