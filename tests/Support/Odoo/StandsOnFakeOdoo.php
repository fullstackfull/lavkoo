<?php

namespace Tests\Support\Odoo;

use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\WriteRegister;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsSalesChannelSchema;

/**
 * A shop connected to the simulator of Odoo.
 *
 *     $scope = $this->standOnFakeOdoo('19.0');
 *     $this->fakeOdoo->where()['products']['cream'];
 */
trait StandsOnFakeOdoo
{
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;
    use OpensOdooScopes;

    protected FakeOdooServer $fakeOdoo;

    /** 19.0 speaks JSON-2 and the releases before it XML-RPC, unless the test says otherwise. */
    protected function standOnFakeOdoo(string $release = '19.0', ?OdooTransport $transport = null, string $company = 'north', string $as = 'shop'): OdooScope
    {
        $this->buildSalesChannelSchema();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        cache()->flush();
        $this->fakeOdoo = FakeOdooServer::lab($release);
        $account = $this->odooEngineConnection($transport ?? ($release === '19.0' ? OdooTransport::Json2 : OdooTransport::XmlRpc));
        $this->fakeOdoo->serve($account, as: $as);
        $scope = $this->openOdooScope(account: $account->fresh(), companyId: $this->fakeOdoo->where()['companies'][$company]);
        $this->fakeOdoo->calls = [];

        return $scope;
    }

    /** What the parts have declared stays; these are added for the test. */
    protected function declareOdooWrites(OdooOperation ...$operations): void
    {
        $this->app->instance('fake.writes', new class ($operations) implements DeclaresOdooWrites {
            /** @param array<OdooOperation> $operations */
            public function __construct(private readonly array $operations)
            {
            }

            public function operations(): array
            {
                return array_values($this->operations);
            }
        });
        $this->app->tag(['fake.writes'], WriteRegister::TAG);
    }

    /** @return list<array{0: string}> */
    public static function releasesOfOdoo(): array
    {
        return ['19.0' => ['19.0'], '18.0' => ['18.0'], '17.0' => ['17.0']];
    }
}
