<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\DirectOrder;
use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooPolicy;
use App\Models\OperationalCostInvoice;
use App\Models\PurchaseOrder;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Approvals;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\TellingRun;
use Tests\Feature\DirectSupply\DirectSupplyTestCase;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\Odoo\OdooThatBuys;
use Tests\Support\Odoo\OpensOdooScopes;

/** The shop with its suppliers, the engine as it is, and an Odoo in memory behind its HTTP calls. */
abstract class PurchasesInOdooTestCase extends DirectSupplyTestCase
{
    use BuildsOdooWorld;
    use OpensOdooScopes;

    protected const DROPSHIP = 31;

    protected OdooThatBuys $odoo;

    protected OdooScope $scope;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        cache()->flush();
        $this->odoo = new OdooThatBuys(self::ODOO_HOST);
        $this->odoo->listen();
        $this->odoo->put('stock.picking.type', ['code' => 'dropship', 'company_id' => 1], self::DROPSHIP);
        $this->odoo->put('res.currency', ['name' => 'SAR', 'active' => true], 3);
        $this->scope = $this->openOdooScope(account: $this->odooEngineConnection());
        $this->policy(OdooDomain::Dropship, settings: ['operation_type' => self::DROPSHIP, 'purchase_order_made_by' => 'odoo_rule']);
        $this->policy(OdooDomain::Purchasing, settings: ['purchase_journal' => 12, 'receipt_operation_type' => 30]);
    }

    protected function buildOdooEngineOff(): void
    {
        app(Installation::class)->rowOrNew()->update(['is_on' => false]);
    }

    /** @param array<string, mixed> $settings added to those that stand; null takes one away @param list<string> $operations opened by their own names */
    protected function policy(OdooDomain $domain, array $settings = [], array $operations = [], SyncDirection $direction = SyncDirection::Both): void
    {
        $kept = OdooPolicy::query()->where('scope_id', $this->scope->id)->where('domain', $domain->value)->first();
        $this->setOdooPolicy($this->scope, $domain, $direction, [
            'settings' => array_filter($settings + ($kept?->settings ?? []), static fn (mixed $value): bool => $value !== null), 'operations' => $operations ?: ($kept?->operations ?? []),
        ]);
    }

    /** @param array<string, mixed> $values */
    protected function tied(string $type, int $id, string $model, array $values = [], string $line = ''): int
    {
        $remote = $this->odoo->put($model, $values + ['name' => $type . ' ' . $id]);
        app(LinkBook::class)->tie($this->scope, new LocalRef($type, (string) $id, $line), new RemoteRef($model, $remote));

        return $remote;
    }

    protected function remoteOf(string $type, int $id, string $model, string $line = ''): ?int
    {
        return app(LinkBook::class)->remoteOf($this->scope, new LocalRef($type, (string) $id, $line), $model)?->id;
    }

    /** What a hearer is given of a record that stands there. @param list<string> $fields */
    protected function read(string $model, int $id, array $fields): RemoteRecord
    {
        return app(ReadsOdoo::class)->one($this->scope, new RemoteRef($model, $id), $fields);
    }

    /** The outbox is worked, also what was held a moment ago. @return array{0: ?string, 1: ?string} how the last event of this record stands, and why */
    protected function work(DirectOrder|OperationalCostInvoice|PurchaseOrder $of): array
    {
        OdooEvent::query()->whereIn('state', [OdooEvent::HELD, OdooEvent::WAITING])->update(['due_at' => now()->subMinute()]);
        app(TellingRun::class)->run();
        $event = OdooEvent::query()->where('local_type', $this->typeOf($of))->where('local_id', (string) $of->id)->latest('id')->first();

        return [$event?->state, $event?->reason];
    }

    /** Tells once more what was told: a second person pressing, or the same event come twice. @return array{0: ?string, 1: ?string} */
    protected function tellAgain(DirectOrder|OperationalCostInvoice|PurchaseOrder $of, string $name): array
    {
        app(ShopOutbox::class)->record(new ShopEvent(domain: OdooDomain::Purchasing, name: $name, of: new LocalRef($this->typeOf($of), (string) $of->id, version: uniqid()), orderedBy: $this->typeOf($of) . ':' . $of->id));

        return $this->work($of);
    }

    protected function approve(string $name): void
    {
        foreach (OdooApproval::query()->where('name', $name)->where('state', Approvals::ASKED)->pluck('id') as $id) {
            app(Approvals::class)->decide((int) $id, isGiven: true, adminId: 1);
        }
    }

    /** @return list<array<string, mixed>> */
    protected function there(string $model): array
    {
        return array_values($this->odoo->records[$model] ?? []);
    }

    private function typeOf(DirectOrder|OperationalCostInvoice|PurchaseOrder $of): string
    {
        return match (true) {
            $of instanceof DirectOrder => 'direct_order',
            $of instanceof PurchaseOrder => 'purchase_order',
            default => 'supplier_bill',
        };
    }
}
