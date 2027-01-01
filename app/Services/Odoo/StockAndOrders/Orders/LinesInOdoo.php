<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;
use App\Services\OperationalCosts\Support\Money;

/**
 * Which line of a sale there is which line of ours, for the invoice and the request to a supplier that stand on it. A line is known by the reference written in its words and never by its
 * place; one that was sent without a reference only by what it says, and only where no other line says the same.
 */
class LinesInOdoo
{
    public const NOT_MATCHED = 'lines_not_matched';

    /** Two places, as Odoo keeps a price unless it was told to keep more. */
    private const PRICE_THERE = 2;

    public function __construct(private readonly LinkBook $links, private readonly ReadsOdoo $odoo, private readonly WordsOfASale $words)
    {
    }

    /**
     * @param bool $isAsTold the lines there say what ours say, so one without a reference may be known by it
     * @return list<SaleLine> those that are tied to nothing still
     */
    public function tie(OdooScope $scope, SaleOfTheShop $sale, RemoteRef $there, bool $isAsTold): array
    {
        $open = $this->untied($scope, $sale);
        if ($open === []) {
            return [];
        }
        $free = array_filter($this->read($scope, $there), fn (RemoteRecord $row): bool => $this->links->localOf($scope, $row->ref, $sale->ref->type) === null);
        foreach ($open as $line) {
            $named = array_filter($free, fn (RemoteRecord $row): bool => $this->words->carries($row->values['name'], $this->words->referenceOfLine($scope, $sale, $line)));
            if (count($named) === 1) {
                $this->links->tie($scope, $sale->refOfLine($line), reset($named)->ref);
            }
            $free = array_diff_key($free, $named);
        }
        $open = $this->untied($scope, $sale);
        if ($isAsTold && $open !== []) {
            $this->tieByWhatTheySay(scope: $scope, sale: $sale, open: $open, free: $free);
            $open = $this->untied($scope, $sale);
        }

        return $open;
    }

    /**
     * What brings the lines there to ours. A tied line is written where it stands, so that what stands on it stays; one that is gone here is left with no units, as Odoo itself asks for.
     *
     * @return list<array{0: int, 1: int, 2: array<string, mixed>|int}>
     */
    public function commands(OdooScope $scope, SaleOfTheShop $sale, RemoteRef $there): array
    {
        $rows = [];
        foreach ($this->read($scope, $there) as $row) {
            $rows[$row->ref->id] = $row->ref;
        }
        $commands = [];
        $words = $this->words->lines($scope, $sale);
        foreach ($sale->lines as $line) {
            $tied = $this->links->remoteOf($scope, $sale->refOfLine($line), Refs::SALE_LINE);
            if ($tied !== null && !isset($rows[$tied->id])) {
                throw new OdooStoppedHere(self::NOT_MATCHED, $line->key);
            }
            $commands[] = $tied === null ? [0, 0, $words[$line->key]] : [1, $tied->id, $words[$line->key]];
            unset($rows[$tied?->id]);
        }
        foreach ($rows as $id => $ref) {
            $commands[] = $this->links->localOf($scope, $ref, $sale->ref->type) === null ? [2, $id, 0] : [1, $id, ['product_uom_qty' => 0]];
        }

        return $commands;
    }

    /** @return list<SaleLine> */
    private function untied(OdooScope $scope, SaleOfTheShop $sale): array
    {
        return array_values(array_filter($sale->lines, fn (SaleLine $line): bool => $this->links->remoteOf($scope, $sale->refOfLine($line), Refs::SALE_LINE) === null));
    }

    /** @return list<RemoteRecord> */
    private function read(OdooScope $scope, RemoteRef $there): array
    {
        $rows = [];
        foreach ($this->odoo->all($scope, Refs::SALE_LINE, [['order_id', '=', $there->id], ['display_type', '=', false]], ['product_id', 'product_uom_qty', 'price_unit', 'name']) as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param list<SaleLine> $open
     * @param array<RemoteRecord> $free
     */
    private function tieByWhatTheySay(OdooScope $scope, SaleOfTheShop $sale, array $open, array $free): void
    {
        $says = static fn (int $product, mixed $units, mixed $price): string => implode('|', [$product, Money::of($units)->toStorage(), Money::of($price)->round(self::PRICE_THERE)->toStorage()]);
        $ours = $theirs = [];
        foreach ($open as $line) {
            $ours[$says($this->words->productOf($scope, $line), $line->quantity, $line->unitPrice)][] = $line;
        }
        foreach ($free as $row) {
            $theirs[$says((int) RemoteValue::id($row->values['product_id']), $row->values['product_uom_qty'], $row->values['price_unit'])][] = $row->ref;
        }
        foreach ($ours as $words => $lines) {
            if (count($lines) === 1 && count($theirs[$words] ?? []) === 1) {
                $this->links->tie($scope, $sale->refOfLine($lines[0]), $theirs[$words][0]);
            }
        }
    }
}
