<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Enums\Odoo\OdooDomain;
use App\Models\DirectOrder;
use App\Models\OperationalCostInvoice;
use App\Models\PurchaseOrder;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\WriteAnswer;
use App\Services\Odoo\Purchases\NotYet;
use Closure;
use Tests\Feature\DirectSupply\DirectSupplyTestCase;
use Tests\Support\AnOdooInHand;

/** The shop with its suppliers, and an Odoo in the hand of the test that keeps the promises of the contracts. */
abstract class PurchasesInOdooTestCase extends DirectSupplyTestCase
{
    protected const DROPSHIP = 31;

    protected AnOdooInHand $odoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->odoo = new AnOdooInHand();
        foreach ([LinkBook::class, PolicyBook::class, ReadsOdoo::class, WritesToOdoo::class] as $contract) {
            $this->app->instance($contract, $this->odoo);
        }
        $this->odoo->put('stock.picking.type', ['code' => 'dropship', 'company_id' => 7], self::DROPSHIP);
        $this->odoo->put('res.currency', ['name' => 'SAR', 'active' => true], 3);
        $this->odoo->settings = ['operation_type' => self::DROPSHIP, 'purchase_order_made_by' => 'odoo_rule', 'purchase_journal' => 12, 'receipt_operation_type' => 30];
    }

    protected function scope(int $companyId = 7, ?int $legalEntityId = null): OdooScope
    {
        return new OdooScope(id: 1, installation: 'home', accountId: 1, database: 'books', companyId: $companyId, legalEntityId: $legalEntityId);
    }

    /** @param array<string, mixed> $values */
    protected function tied(string $type, int $id, string $model, array $values = [], string $line = ''): int
    {
        $remote = $this->odoo->put($model, $values);
        $this->odoo->tie($this->scope(), new LocalRef($type, (string) $id, $line), new RemoteRef($model, $remote));

        return $remote;
    }

    protected function remoteOf(string $type, int $id, string $model, string $line = ''): ?int
    {
        return $this->odoo->remoteOf($this->scope(), new LocalRef($type, (string) $id, $line), $model)?->id;
    }

    /** Does the steps of an event in their order, and stops at the first that is not done. @return list<WriteAnswer> */
    protected function tell(DirectOrder|OperationalCostInvoice|PurchaseOrder $of, string $name, ?OdooScope $scope = null): array
    {
        $type = match (true) {
            $of instanceof DirectOrder => 'direct_order',
            $of instanceof PurchaseOrder => 'purchase_order',
            default => 'supplier_bill',
        };
        $event = new ShopEvent(domain: OdooDomain::Purchasing, name: $name, of: new LocalRef($type, (string) $of->id), orderedBy: $type . ':' . $of->id);
        $scope ??= $this->scope();
        $answers = [];
        foreach ($this->app->tagged('odoo.tells') as $teller) {
            /** @var TellsOdoo $teller */
            if (!in_array($name, $teller->hears(), true)) {
                continue;
            }
            foreach ($teller->steps($scope, $event) as $write) {
                $answers[] = $answer = $this->odoo->perform($scope, $write);
                if (!$answer->isDone()) {
                    return $answers;
                }
            }
        }

        return $answers;
    }

    protected function assertHeldBack(string $why, Closure $work, ?string $unset = null): void
    {
        $kept = $this->odoo->settings;
        if ($unset !== null) {
            unset($this->odoo->settings[$unset]);
        }
        try {
            $work();
            $this->fail("It was not held back; '{$why}' was expected.");
        } catch (NotYet $reason) {
            $this->assertSame($why, $reason->why);
        } finally {
            $this->odoo->settings = $kept;
        }
    }
}
