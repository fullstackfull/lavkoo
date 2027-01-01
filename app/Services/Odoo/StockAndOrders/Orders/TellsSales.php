<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Enums\Odoo\OdooDomain;
use App\Models\OdooStockHold;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\StockAndOrders\Holds\CentralHold;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use App\Services\Odoo\StockAndOrders\Support\SetAside;
use App\Services\Odoo\StockAndOrders\Support\StepInOdoo;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use App\Services\OperationalCosts\Support\Money;

/**
 * Brings the sale of Odoo to what ours is now. An event says that a sale moved and not how, so one that comes late, twice or out of order does no harm.
 *
 * A sale is confirmed only after Odoo's own total was read back and is what the customer pays. What a person has to settle is set aside and ends the work; what settles itself, as a product
 * that is tied tomorrow, is tried again.
 */
class TellsSales implements TellsOdoo
{
    private const HEAD = ['company_id', 'partner_id', 'partner_shipping_id', 'client_order_ref', 'origin', 'date_order', 'pricelist_id', 'warehouse_id', 'team_id'];

    private const LINES = ['order_line', 'order_line.product_id', 'order_line.name', 'order_line.product_uom_qty', 'order_line.price_unit', 'order_line.discount', 'order_line.tax_ids', 'order_line.tax_id'];

    public function __construct(
        private readonly SalesOfTheShop $sales,
        private readonly SalePolicy $policy,
        private readonly WordsOfASale $words,
        private readonly LinesInOdoo $lines,
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
        private readonly SetAside $aside,
        private readonly CentralHold $holds,
        private readonly StockPlaces $places,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Sales;
    }

    public function hears(): array
    {
        return [RecordsSales::MOVED];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $sale = $this->sales->read($event->of);
        // An order that turned out to be the parcel of a marketplace's order is told under that one's name, in that one's scope.
        $isAnothers = $sale !== null && $sale->ref->type !== $event->of->type;
        if ($sale === null || $isAnothers || $sale->lines === [] || !$this->policy->tells($scope, $sale)) {
            return;
        }
        $there = $this->links->remoteOf($scope, $sale->ref, Refs::SALE);
        if ($there === null && ($sale->isCancelled || !$this->policy->began($scope, $sale) || $this->policy->isSoldForASeller($scope, $sale))) {
            $this->aside->clear($scope, $sale->subject());

            return;
        }

        try {
            yield from $this->bringThere(scope: $scope, sale: $sale, there: $there, version: $event->of->version);
        } catch (OdooStoppedHere $stopped) {
            $this->aside->put(scope: $scope, subject: $sale->subject(), reason: $stopped->reason, facts: ['number' => $sale->number]);

            throw $stopped;
        }
    }

    /** @return iterable<StepInOdoo> */
    private function bringThere(OdooScope $scope, SaleOfTheShop $sale, ?RemoteRef $there, string $version): iterable
    {
        if ($there === null) {
            yield $this->making($scope, $sale);
        }
        $remote = $this->read($scope, $sale);
        if ($sale->isCancelled) {
            yield from $this->cancelling(scope: $scope, sale: $sale, remote: $remote, version: $version);

            return;
        }
        if ($remote->isCancelled()) {
            $this->settle($scope, $sale, 'cancelled_in_odoo');

            return;
        }
        $isWritten = $remote->sign() !== null;
        $isOfAnother = $isWritten && !$sale->isSignedBy($remote->sign());
        $untied = $this->lines->tie(scope: $scope, sale: $sale, there: $remote->record->ref, isAsTold: !$isOfAnother);
        if ($isOfAnother) {
            if ($remote->isConfirmed()) {
                $held = $this->whyItCannotBeWrittenAgain($scope, $remote);
                if ($held !== null) {
                    $this->settle($scope, $sale, $held);

                    return;
                }
                yield $this->method(StepsDeclared::CANCEL_SALE, $remote, 'action_cancel', $sale, $version, ['cancel'], ['disable_cancel_warning' => true]);
                yield $this->method(StepsDeclared::REOPEN_SALE, $remote, 'action_draft', $sale, $version, ['draft']);
            }
            yield $this->changing(scope: $scope, sale: $sale, remote: $remote, version: $version);
            $remote = $this->read($scope, $sale);
            $untied = $this->lines->tie(scope: $scope, sale: $sale, there: $remote->record->ref, isAsTold: false);
        }
        // A sale that somebody else wrote has discounts and a delivery of its own; its goods are ours to name all the same.
        $unknown = array_filter($untied, static fn (SaleLine $line): bool => $isWritten || $line->kind === SaleLine::GOODS);
        if ($unknown !== []) {
            $this->settle($scope, $sale, LinesInOdoo::NOT_MATCHED, ['references' => array_values(array_map(fn (SaleLine $line): string => $this->words->referenceOfLine($scope, $sale, $line), $unknown))]);

            return;
        }

        $difference = $this->differenceOf($scope, $sale, $remote);
        if ($difference !== null) {
            $this->aside->put(scope: $scope, subject: $sale->subject(), reason: $difference, facts: [
                'number' => $sale->number, 'here' => (string) $sale->total, 'there' => $remote->total(), 'currency' => $sale->currency, 'currency_there' => $remote->currency(),
            ]);

            return;
        }
        if (!$remote->isConfirmed() && $this->policy->confirms($scope, $sale)) {
            // The units kept while the customer paid are free for a moment, and the sale takes them in the next.
            foreach ($this->heldFor($scope, $sale) as $hold) {
                yield $this->holds->lettingGo($hold);
                $hold->update(['state' => OdooStockHold::GONE]);
            }
            yield $this->method(StepsDeclared::CONFIRM_SALE, $remote, 'action_confirm', $sale, $version, ['sale', 'done']);
            $remote = $this->read($scope, $sale);
        }
        // Odoo gives the same last piece to two sales confirmed at one moment, so where it counts the goods, what it reserved is asked and not believed.
        $short = $remote->isConfirmed() && !$sale->hasLeft && $this->isCountedThere($sale) ? $this->unreserved($scope, $remote) : [];
        $short === []
            ? $this->aside->clear($scope, $sale->subject())
            : $this->aside->put(scope: $scope, subject: $sale->subject(), reason: 'not_all_reserved', facts: ['number' => $sale->number, 'products' => $short]);
    }

    /** @return iterable<StepInOdoo> */
    private function cancelling(OdooScope $scope, SaleOfTheShop $sale, SaleInOdoo $remote, string $version): iterable
    {
        if (!$remote->isCancelled()) {
            $held = match (true) {
                $this->hasLeftThere($scope, $remote) => 'cancelled_after_it_left',
                $remote->isConfirmed() && !$this->policy->is($scope, SalePolicy::CANCEL_CONFIRMED, SalePolicy::CANCEL) => 'cancelled_here_confirmed_there',
                default => null,
            };
            if ($held !== null) {
                $this->settle($scope, $sale, $held);

                return;
            }
            yield $this->method(StepsDeclared::CANCEL_SALE, $remote, 'action_cancel', $sale, $version, ['cancel'], ['disable_cancel_warning' => true]);
        }
        $this->aside->clear($scope, $sale->subject());
    }

    /** @return list<OdooStockHold> */
    private function heldFor(OdooScope $scope, SaleOfTheShop $sale): array
    {
        return OdooStockHold::query()->where(['scope_id' => $scope->id, 'state' => OdooStockHold::HELD])->whereNotNull('placed_orders')->whereNotNull('remote_id')->get()
            ->filter(static fn (OdooStockHold $hold): bool => in_array($sale->orderId, $hold->placed_orders, true))->values()->all();
    }

    private function whyItCannotBeWrittenAgain(OdooScope $scope, SaleInOdoo $remote): ?string
    {
        return match (true) {
            $this->hasLeftThere($scope, $remote) => 'changed_after_it_left',
            $this->isInvoicedThere($scope, $remote) => 'changed_after_it_was_invoiced',
            !$this->policy->is($scope, SalePolicy::CHANGE_CONFIRMED, SalePolicy::AGAIN) => 'changed_here_confirmed_there',
            default => null,
        };
    }

    private function making(OdooScope $scope, SaleOfTheShop $sale): StepInOdoo
    {
        $values = $this->words->head($scope, $sale) + ['order_line' => array_map(static fn (array $line): array => [0, 0, $line], array_values($this->words->lines($scope, $sale)))];

        return new StepInOdoo(
            name: StepsDeclared::MAKE_SALE, domain: OdooDomain::Sales, model: Refs::SALE, method: 'create', of: $sale->ref, mayFill: [...self::HEAD, ...self::LINES], values: $values,
            foundBy: [['client_order_ref', '=', $values['client_order_ref']]],
            // The order may have been edited after an answer was lost: it is the same sale, and the next step brings its lines in order.
            is: static fn (RemoteRecord $found): bool => RemoteValue::id($found->values['partner_id'] ?? null) === $values['partner_id']
                && str_starts_with((string) RemoteValue::text($found->values['origin'] ?? null), $sale->number . ' #'),
        );
    }

    private function changing(OdooScope $scope, SaleOfTheShop $sale, SaleInOdoo $remote, string $version): StepInOdoo
    {
        $origin = SaleInOdoo::originOf($sale);
        $head = array_diff_key($this->words->head($scope, $sale), ['company_id' => true, 'client_order_ref' => true, 'date_order' => true]);

        return new StepInOdoo(
            name: StepsDeclared::CHANGE_SALE, domain: OdooDomain::Sales, model: Refs::SALE, method: 'write', of: self::versioned($sale, $version), mayFill: [...self::HEAD, ...self::LINES],
            values: $head + ['order_line' => $this->lines->commands($scope, $sale, $remote->record->ref)],
            foundBy: [['id', '=', $remote->record->ref->id]], is: static fn (RemoteRecord $found): bool => ($found->values['origin'] ?? null) === $origin, on: $remote->record->ref,
        );
    }

    /**
     * @param list<string> $endsIn
     * @param array<string, mixed> $context
     */
    private function method(string $name, SaleInOdoo $remote, string $method, SaleOfTheShop $sale, string $version, array $endsIn, array $context = []): StepInOdoo
    {
        return StepInOdoo::press(name: $name, domain: OdooDomain::Sales, on: $remote->record->ref, method: $method, of: self::versioned($sale, $version), endsIn: $endsIn, context: $context);
    }

    private function read(OdooScope $scope, SaleOfTheShop $sale): SaleInOdoo
    {
        $ref = $this->links->remoteOf($scope, $sale->ref, Refs::SALE) ?? throw new OdooStoppedHere('sale_not_tied');

        return new SaleInOdoo($this->odoo->one($scope, $ref, SaleInOdoo::FIELDS) ?? throw new OdooStoppedHere('sale_gone_from_odoo'));
    }

    private function differenceOf(OdooScope $scope, SaleOfTheShop $sale, SaleInOdoo $remote): ?string
    {
        if ($sale->currency === null || $remote->currency() !== $sale->currency) {
            return 'currency_differs';
        }
        $mayDiffer = Money::of((string) ($this->policy->setting($scope, SalePolicy::DIFFERENCE) ?? '0'))->abs();

        return $sale->total->minus($remote->total())->abs()->compareTo($mayDiffer) > 0 ? 'total_differs' : null;
    }

    private function hasLeftThere(OdooScope $scope, SaleInOdoo $remote): bool
    {
        return $remote->isConfirmed() && $this->odoo->count($scope, Refs::SALE_LINE, [['order_id', '=', $remote->record->ref->id], ['qty_delivered', '>', 0]]) > 0;
    }

    private function isInvoicedThere(OdooScope $scope, SaleInOdoo $remote): bool
    {
        return $this->odoo->count($scope, Refs::SALE_LINE, [['order_id', '=', $remote->record->ref->id], ['qty_invoiced', '>', 0]]) > 0;
    }

    private function isCountedThere(SaleOfTheShop $sale): bool
    {
        return collect($sale->productIds())->contains(fn (int $productId): bool => $this->places->feeding($productId) !== null);
    }

    /** @return array<int, string> units without a reservation by the product in Odoo */
    private function unreserved(OdooScope $scope, SaleInOdoo $remote): array
    {
        $short = [];
        $waiting = $this->odoo->all($scope, Refs::MOVE, [
            ['picking_id.sale_id', '=', $remote->record->ref->id], ['picking_id.picking_type_code', '=', 'outgoing'], ['state', 'in', ['confirmed', 'waiting', 'partially_available']],
        ], ['product_id', 'product_qty', 'quantity']);
        foreach ($waiting as $move) {
            $missing = Money::of($move->values['product_qty'])->minus($move->values['quantity']);
            if ($missing->isPositive()) {
                $productId = (int) RemoteValue::id($move->values['product_id']);
                $short[$productId] = (string) $missing->plus($short[$productId] ?? 0);
            }
        }

        return $short;
    }

    /** @param array<string, mixed> $facts */
    private function settle(OdooScope $scope, SaleOfTheShop $sale, string $reason, array $facts = []): void
    {
        $this->aside->put(scope: $scope, subject: $sale->subject(), reason: $reason, facts: ['number' => $sale->number] + $facts);
    }

    private static function versioned(SaleOfTheShop $sale, string $version): LocalRef
    {
        return new LocalRef(type: $sale->ref->type, id: $sale->ref->id, line: $sale->ref->line, version: $version);
    }
}
