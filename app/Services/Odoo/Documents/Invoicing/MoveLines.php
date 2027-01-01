<?php

namespace App\Services\Odoo\Documents\Invoicing;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\OperationalCosts\Support\Money;

/**
 * Turns what was paid for a line into lines of an invoice or a credit note of Odoo.
 *
 * Quantity times price has to come to the amount to the last unit. Three pieces for 10.00 do not, so they are told as two at 3.33 and one at 3.34:
 * Odoo keeps a price to its own number of decimals, and would otherwise make it 9.99.
 */
class MoveLines
{
    /** How far from the even price another split is looked for. */
    private const OTHER_PRICES_TRIED = 20;

    public function __construct(
        private readonly LinkBook $links,
        private readonly PolicyBook $policies,
        private readonly SaysTheTaxOfALine $taxes,
        private readonly ReadsOdoo $odoo,
    ) {
    }

    /** @return array<string, LineTax> by the line of the order. Money that is only passed on is no sale of the company and carries no tax of it. */
    public function taxesOf(OdooScope $scope, PaidOrder $order): array
    {
        $found = [];
        foreach ($order->lines as $line) {
            $found[$line->line] = $order->isPassedOn(line: $line)
                ? new LineTax(net: (string) $line->paid, tax: '0', odooTaxIds: [], isInThePriceThere: false)
                : $this->taxOf(scope: $scope, order: $order, line: $line);
        }

        return $found;
    }

    /**
     * @param list<array{line: PaidLine, quantity: int, net: Money, tax: Money, of: LineTax}> $amounts
     * @return list<array{0: int, 1: int, 2: array<string, mixed>}>
     */
    public function of(OdooScope $scope, PaidOrder $order, array $amounts, bool $areTiedToTheSale): array
    {
        $commands = [];
        $hasASaleThere = $areTiedToTheSale && !$order->isSoldForTheSeller && $this->saleOf(scope: $scope, order: $order) !== null;
        foreach ($amounts as $amount) {
            $line = $amount['line'];
            $told = $amount['of']->isInThePriceThere ? $amount['net']->plus($amount['tax']) : $amount['net'];
            $shared = [
                'product_id' => $order->isPassedOn(line: $line) ? $this->productOfWhatIsPassedOn(scope: $scope) : $this->productOf(scope: $scope, line: $line),
                'tax_ids' => [[6, 0, $amount['of']->odooTaxIds]],
            ] + ($line->name === '' ? [] : ['name' => $line->name]);
            if ($hasASaleThere) {
                $sold = $this->links->remoteOf($scope, new LocalRef(type: 'order', id: (string) $order->id, line: $line->line), 'sale.order.line')
                    ?? throw new DocumentWaits(reason: DocumentWaits::SALE_LINE_NOT_TIED, about: $line->line);
                $shared['sale_line_ids'] = [[6, 0, [$sold->id]]];
            }
            $tax = $amount['of']->isInThePriceThere ? null : $amount['tax'];
            foreach (self::exactPrices(amount: $told, quantity: $amount['quantity'], decimals: $order->decimals, tax: $tax) as $part) {
                $commands[] = [0, 0, $shared + $part];
            }
        }

        return $commands;
    }

    /**
     * The discounts the sales order keeps as lines of their own. They are in the prices of the goods here already, so each is named at nothing: Odoo would otherwise keep the sale open
     * for them, and offer a credit note of a discount that was given.
     *
     * @return list<array{0: int, 1: int, 2: array<string, mixed>}>
     */
    public function discountsOfTheSale(OdooScope $scope, PaidOrder $order): array
    {
        $sale = $order->isSoldForTheSeller ? null : $this->saleOf(scope: $scope, order: $order);
        $commands = [];
        foreach ($sale === null ? [] : $this->odoo->all($scope, 'sale.order.line', [['order_id', '=', $sale->id], ['price_unit', '<', 0], ['product_uom_qty', '>', 0]], ['name']) as $discount) {
            $commands[] = [0, 0, ['name' => strtok((string) $discount->values['name'], "\n"), 'quantity' => 1, 'price_unit' => '0', 'tax_ids' => [[6, 0, []]], 'sale_line_ids' => [[6, 0, [$discount->ref->id]]]]];
        }

        return $commands;
    }

    /**
     * @param Money|null $tax what Odoo has to come to on top of the amount, rounding it line by line; null where the tax is in the price
     * @return list<array{quantity: int, price_unit: string}>
     */
    public static function exactPrices(Money $amount, int $quantity, int $decimals, ?Money $tax = null): array
    {
        $unit = 10 ** $decimals;
        $pieces = max(1, $quantity);
        $units = (int) $amount->times($unit)->round(0)->toScale(0);
        $low = intdiv($units, $pieces);
        $dearer = $units % $pieces;
        $ways = $dearer === 0 ? [[[$pieces, $low]]] : [[[$pieces - $dearer, $low], [$dearer, $low + 1]]];
        if ($dearer !== 0 && $tax !== null) {
            foreach (range($low + 1, max(0, $low - self::OTHER_PRICES_TRIED)) as $price) {
                $ways[] = [[$pieces - 1, $price], [1, $units - ($pieces - 1) * $price]];
            }
        }

        $comesToTheTax = static fn (array $way): bool => $tax === null || Money::sum(array_map(
            static fn (array $part): Money => $amount->isZero() ? Money::zero() : Money::of($part[0] * $part[1])->dividedBy($unit)->times($tax)->dividedBy($amount, scale: 12)->round($decimals),
            $way,
        ))->equals($tax);
        $right = array_values(array_filter($ways, static fn (array $way): bool => min(array_column($way, 1)) >= 0 && $comesToTheTax($way)));

        return array_map(static fn (array $part): array => [
            'quantity' => $part[0],
            'price_unit' => Money::of($part[1])->dividedBy($unit)->toScale($decimals),
        ], $right[0] ?? $ways[0]);
    }

    /**
     * @param array<LineTax> $taxes
     * @return array{fiscal_position_id?: int} a document carries one position; where its lines name several, none is sent and the taxes of the lines say it all
     */
    public static function positionOf(array $taxes): array
    {
        $named = array_unique(array_map(static fn (LineTax $tax): ?int => $tax->position, array_values($taxes)));

        return count($named) === 1 && $named[0] !== null ? ['fiscal_position_id' => $named[0]] : [];
    }

    private function saleOf(OdooScope $scope, PaidOrder $order): ?RemoteRef
    {
        return $this->links->remoteOf($scope, new LocalRef(type: 'order', id: (string) $order->id), 'sale.order');
    }

    private function taxOf(OdooScope $scope, PaidOrder $order, PaidLine $line): LineTax
    {
        $tax = $this->taxes->of(scope: $scope, order: $order, line: $line, ref: new LocalRef(type: 'order', id: (string) $order->id, line: $line->line));
        if ($tax === null) {
            throw new DocumentWaits(reason: DocumentWaits::TAX_NOT_DECIDED, about: $line->line);
        }
        $isWhatWasPaid = $line->paid->equals(Money::of($tax->net)->plus($tax->tax));
        if (!$isWhatWasPaid || ($line->chargedTax !== null && !$line->chargedTax->equals($tax->tax))) {
            throw new DocumentWaits(reason: DocumentWaits::TAX_IS_NOT_WHAT_WAS_CHARGED, about: $line->line);
        }

        return $tax;
    }

    private function productOfWhatIsPassedOn(OdooScope $scope): int
    {
        $product = (int) $this->policies->setting($scope, OdooDomain::Invoicing, 'agent_product');

        return $product > 0 ? $product : throw new DocumentWaits(reason: DocumentWaits::SERVICE_PRODUCT_NOT_SET, about: 'agent_product');
    }

    private function productOf(OdooScope $scope, PaidLine $line): int
    {
        if ($line->kind === PaidLine::SHIPPING) {
            $product = (int) $this->policies->setting($scope, OdooDomain::Invoicing, 'shipping_product');

            return $product > 0 ? $product : throw new DocumentWaits(reason: DocumentWaits::SHIPPING_PRODUCT_NOT_SET);
        }
        $remote = $line->productId === null ? null : $this->links->remoteOf($scope, new LocalRef(type: 'product', id: (string) $line->productId, line: $line->variant), 'product.product');

        return $remote instanceof RemoteRef ? $remote->id : throw new DocumentWaits(reason: DocumentWaits::PRODUCT_NOT_TIED, about: (string) $line->productId);
    }
}
