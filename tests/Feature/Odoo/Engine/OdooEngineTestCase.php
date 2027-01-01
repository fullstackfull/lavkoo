<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\ComparesMore;
use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Engine\Outbox;
use App\Services\Odoo\Engine\WriteRegister;
use Closure;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\Odoo\OdooInMemory;
use Tests\Support\Odoo\OpensOdooScopes;
use Tests\TestCase;

abstract class OdooEngineTestCase extends TestCase
{
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;
    use OpensOdooScopes;

    protected OdooInMemory $odoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        cache()->flush();
        $this->odoo = $this->newOdoo()->listen();
        $this->app->tag(['test.writes'], WriteRegister::TAG);
        $this->declareWrites(
            new OdooOperation(name: 'partners.create', domain: OdooDomain::Partners, model: 'res.partner', method: 'create'),
            new OdooOperation(name: 'partners.change', domain: OdooDomain::Partners, model: 'res.partner', method: 'write'),
            new OdooOperation(name: 'partners.confirm', domain: OdooDomain::Partners, model: 'res.partner', method: 'action_confirm', hasOwnSwitch: true),
        );
    }

    protected function newOdoo(): OdooInMemory
    {
        return new OdooInMemory(self::ODOO_HOST);
    }

    protected function scope(OdooTransport $transport = OdooTransport::Json2): OdooScope
    {
        return $this->openOdooScope($this->odooEngineConnection($transport));
    }

    protected function declareWrites(OdooOperation ...$operations): void
    {
        $this->app->instance('test.writes', new class ($operations) implements DeclaresOdooWrites {
            public function __construct(private readonly array $operations)
            {
            }

            public function operations(): array
            {
                return array_values($this->operations);
            }
        });
    }

    /** @param array<string, mixed> $values @param array<string, mixed> $proof what else `is()` looks at */
    protected function partnerWrite(string $id = '7', array $values = [], string $version = '', string $method = 'create', ?int $on = null, ?string $approval = null, ?string $name = null, array $proof = [], array $alsoCompares = []): OdooWrite
    {
        $values += $method === 'create' ? ['name' => 'Customer ' . $id, 'ref' => 'REF-' . $id, 'company_id' => 1] : [];

        return new class ($id, $values, $version, $method, $on, $approval, $name, $proof, $alsoCompares) implements ComparesMore, OdooWrite {
            public function __construct(
                private readonly string $id, private readonly array $values, private readonly string $version, private readonly string $method,
                private readonly ?int $on, private readonly ?string $approval, private readonly ?string $name, private readonly array $proof, private readonly array $alsoCompares,
            ) {
            }

            public function name(): string
            {
                return $this->name ?? ['create' => 'partners.create', 'write' => 'partners.change'][$this->method] ?? 'partners.confirm';
            }

            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function model(): string
            {
                return 'res.partner';
            }

            public function method(): string
            {
                return $this->method;
            }

            public function on(): ?RemoteRef
            {
                return $this->on === null ? null : new RemoteRef('res.partner', $this->on);
            }

            public function of(): LocalRef
            {
                return new LocalRef(type: 'customer', id: $this->id, version: $this->version);
            }

            public function mayFill(): array
            {
                return ['name', 'ref', 'email', 'company_id', 'credit_limit', 'child_ids', 'child_ids.acc_number', 'force'];
            }

            public function alsoCompares(): array
            {
                return $this->alsoCompares;
            }

            public function values(): array
            {
                return $this->values;
            }

            public function wouldBeFoundBy(): array
            {
                return $this->on === null ? [['ref', '=', $this->values['ref']]] : [['id', '=', $this->on]];
            }

            public function is(RemoteRecord $found): bool
            {
                foreach ($this->proof + ($this->method === 'create' ? ['name' => $this->values['name']] : ($this->method === 'write' ? $this->values : ['email' => 'confirmed'])) as $field => $value) {
                    if (($found->values[$field] ?? null) !== $value) {
                        return false;
                    }
                }

                return true;
            }

            public function needsApproval(): ?string
            {
                return $this->approval;
            }
        };
    }

    protected function assertStoppedBecause(string $reason, Closure $call): void
    {
        try {
            $call();
        } catch (OdooStoppedHere $stopped) {
            $this->assertSame($reason, $stopped->reason);

            return;
        }
        $this->fail('Nothing stopped it.');
    }

    /** @param Closure(OdooScope, ShopEvent): iterable<OdooWrite> $steps */
    protected function tellBy(Closure $steps, string $event = 'customer.changed'): void
    {
        $this->app->instance('test.teller', new class ($steps, $event) implements TellsOdoo {
            public function __construct(private readonly Closure $steps, private readonly string $event)
            {
            }

            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function hears(): array
            {
                return [$this->event];
            }

            public function steps(OdooScope $scope, ShopEvent $event): iterable
            {
                return ($this->steps)($scope, $event);
            }
        });
        $this->app->tag(['test.teller'], Outbox::TELLERS);
    }
}
