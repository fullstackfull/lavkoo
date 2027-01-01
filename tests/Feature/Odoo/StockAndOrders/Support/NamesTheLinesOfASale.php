<?php

namespace Tests\Feature\Odoo\StockAndOrders\Support;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\StockAndOrders\Orders\LinesInOdoo;
use App\Services\Odoo\StockAndOrders\Orders\SaleLine;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Orders\SalesOfTheShop;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Support\Facades\DB;

/**
 * What the lines of a sale have to do in every Odoo, simulated or real. Whoever uses it answers {@see self::person()}, which is somebody at the screen of that Odoo, and has a product tied and
 * ten units of it on the shelf of the company with three decimals.
 */
trait NamesTheLinesOfASale
{
    /** @param list<int> $ids @param array<string, mixed> $values what `create` and `write` are given, or the context of a method */
    abstract protected function person(string $model, string $method, array $ids = [], array $values = []): mixed;

    /** @param list<mixed> $domain @param list<string> $fields @return list<array<string, mixed>> */
    abstract protected function seenByAPerson(string $model, array $domain, array $fields): array;

    /** @return array<string, mixed> what Odoo is, as `lab.sh where` says it */
    abstract protected function whereItIs(): array;

    private function twoAlikeAnAddedAndACancelledLine(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PAID, SalePolicy::CHANGE_CONFIRMED => SalePolicy::AGAIN] + $this->settingsOfTheSale());
        $this->placeLines([[1, '1.250'], [1, '1.250']]);
        $this->tell();
        $this->assertNull($this->reasonAside());
        $first = $this->tiedLines();
        $this->assertCount(2, array_unique($first));
        $this->assertSame(array_map($this->referenceOf(...), array_keys($first)), array_map($this->lastWordOf(...), array_values($first)), 'each is the line that its own reference names');

        // One more of the same, and the first is taken off: the second stays the line it was.
        [$gone, $stays] = array_keys($first);
        $added = $this->line(1, '1.250');
        DB::table('order_details')->where('id', $gone)->delete();
        $this->change(100, ['order_amount' => '2.500']);
        $this->tell();
        $now = $this->tiedLines();
        $this->assertSame([$stays, $added], array_keys($now));
        $this->assertSame($first[$stays], $now[$stays]);
        $this->assertNotContains($now[$added], $first);
        $units = array_column($this->seenByAPerson('sale.order.line', [['order_id', '=', $this->saleId()]], ['product_uom_qty']), 'product_uom_qty', 'id');
        $this->assertEquals([$first[$gone] => 0, $first[$stays] => 1, $now[$added] => 1], $units);

        // The same once it is confirmed: cancelled there, opened again and written in place.
        $this->change(100, ['payment_status' => 'paid']);
        $this->tell();
        DB::table('order_details')->where('id', $stays)->update(['qty' => 2]);
        $this->change(100, ['order_amount' => '3.750']);
        $this->tell();
        $this->assertSame([null, null, $now], [$this->lastReason(), $this->reasonAside(), $this->tiedLines()]);
        $sale = $this->saleSeen(['state', 'amount_total']);
        $this->assertEquals(['sale', 3.75], [$sale['state'], $sale['amount_total']]);
        $waiting = $this->seenByAPerson('stock.move', [['picking_id.sale_id', '=', $this->saleId()], ['state', '!=', 'cancel']], ['sale_line_id', 'product_uom_qty']);
        $this->assertEquals([$now[$stays] => 2, $now[$added] => 1], array_column(array_map(static fn (array $move): array => ['line' => $move['sale_line_id'][0], 'units' => $move['product_uom_qty']], $waiting), 'units', 'line'));
    }

    private function linesSentBeforeTheyHadNamesAreTiedLater(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED] + $this->settingsOfTheSale());
        [$dear, $cheap] = $this->placeLines([[1, '1.250'], [2, '1.000']]);
        $sale = $this->sentAsItWasBefore();
        $sent = array_column($this->seenByAPerson('sale.order.line', [['order_id', '=', $sale]], ['id']), 'id');
        $this->artisan('odoo:note-sales');
        $this->tell();

        $this->assertEqualsCanonicalizing($sent, array_values($this->tiedLines()), 'the lines that stood there, and no others');
        $this->assertSame([null, null], [$this->lastReason(), $this->reasonAside()]);
        $units = array_column($this->seenByAPerson('sale.order.line', [['order_id', '=', $sale]], ['product_uom_qty']), 'product_uom_qty', 'id');
        $this->assertEquals([1, 2], [$units[$this->tiedLines()[$dear]], $units[$this->tiedLines()[$cheap]]]);
        $this->assertCount(1, $this->seenByAPerson('sale.order', [['client_order_ref', '=', $this->referenceOfTheSale()]], ['id']), 'no second sale');
    }

    private function twoAlikeSentBeforeTheyHadNamesWaitForAPerson(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED] + $this->settingsOfTheSale());
        $lines = $this->placeLines([[1, '1.250'], [1, '1.250']]);
        $sale = $this->sentAsItWasBefore();
        $this->artisan('odoo:note-sales');
        $this->tell();
        $this->assertSame([LinesInOdoo::NOT_MATCHED, []], [$this->reasonAside(), $this->tiedLines()]);
        $this->assertSame('draft', $this->saleSeen(['state'])['state'], 'it is not confirmed until they are told apart');

        $there = array_column($this->seenByAPerson('sale.order.line', [['order_id', '=', $sale]], ['name']), 'name', 'id');
        foreach (array_combine(array_reverse($lines), array_keys($there)) as $line => $id) {
            $this->person('sale.order.line', 'write', [$id], ['name' => $there[$id] . "\n" . $this->referenceOf($line)]);
        }
        $this->travel(61)->minutes();
        $this->artisan('odoo:note-sales');
        $this->tell();
        $this->assertSame([null, null], [$this->lastReason(), $this->reasonAside()]);
        $this->assertSame(array_reverse(array_keys($there)), array_values($this->tiedLines()), 'as the person named them, and not in their order');
        $this->assertSame('sale', $this->saleSeen(['state'])['state']);
    }

    /** 2.500, less 0.200 and 0.110, is 2.190; ten in a hundred is 0.219; the delivery 1.000. @return array{order: array<string, mixed>, line: array<string, mixed>} */
    private function saleOfTheLab(): array
    {
        return ['order' => ['order_amount' => '3.409', 'discount_amount' => '0.110', 'total_tax_amount' => '0.219'], 'line' => ['tax' => '0.219']];
    }

    /** What the part Documents puts on a line of ours: the invoice stands on the sale, and nothing of the sale is left to invoice. */
    private function theInvoiceStandsOnTheSale(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED] + $this->settingsOfTheSale());
        $this->place(...$this->saleOfTheLab());
        $this->tell();
        $this->assertSame([null, null], [$this->lastReason(), $this->reasonAside()]);
        $this->sendWhatWaits();
        $sale = $this->saleSeen(['invoice_ids', 'invoice_status']);
        $this->assertSame([[], 'to invoice'], [$sale['invoice_ids'], $sale['invoice_status']]);

        $goods = (string) DB::table('order_details')->where('order_id', 100)->value('id');
        $tied = $this->tiedLines([$goods, 'discount-1', 'shipping']);
        $this->assertCount(3, $tied);
        // The goods net of their discount, as the invoice of the shop tells them, and the line of the discount as said.
        $invoice = $this->person('account.move', 'create', values: ['move_type' => 'out_invoice', 'company_id' => $this->whereItIs()['companies']['gulf'], 'partner_id' => $this->whereItIs()['partners']['customer'], 'invoice_line_ids' => [
            ...array_map(fn (float $price): array => [0, 0, ['name' => 'Goods', 'quantity' => 1, 'price_unit' => $price, 'tax_ids' => [[6, 0, [$this->whereItIs()['taxes']['gulf.sale.excluded']]]], 'sale_line_ids' => [[6, 0, [$tied[$goods]]]]]], [1.09, 1.10]),
            [0, 0, ['name' => 'Discount, in the price above', 'quantity' => 1, 'price_unit' => 0, 'tax_ids' => [[6, 0, []]], 'sale_line_ids' => [[6, 0, [$tied['discount-1']]]]]],
            [0, 0, ['name' => 'Delivery', 'quantity' => 1, 'price_unit' => 1, 'tax_ids' => [[6, 0, []]], 'sale_line_ids' => [[6, 0, [$tied['shipping']]]]]],
        ]]);
        $invoice = is_array($invoice) ? $invoice[0] : $invoice;
        $this->person('account.move', 'action_post', [$invoice]);
        $sale = $this->saleSeen(['invoice_ids', 'invoice_status', 'amount_total']);
        $this->assertSame([[$invoice], 'invoiced'], [$sale['invoice_ids'], $sale['invoice_status']]);
        $this->assertEquals($sale['amount_total'], $this->seenByAPerson('account.move', [['id', '=', $invoice]], ['amount_total'])[0]['amount_total']);
    }

    /** @return array<string, int> */
    private function settingsOfTheSale(): array
    {
        return [SalePolicy::WAREHOUSE => $this->whereItIs()['warehouses']['gulf'], SalePolicy::DISCOUNT_PRODUCT => $this->whereItIs()['products']['shipping'], SalePolicy::SHIPPING_PRODUCT => $this->whereItIs()['products']['shipping']];
    }

    /** @param list<array{0: int, 1: string}> $lines units and the price of one, with no tax, discount or delivery @return list<int> */
    private function placeLines(array $lines): array
    {
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::Off);
        $total = array_sum(array_map(static fn (array $line): float => $line[0] * (float) $line[1], $lines));
        $this->place(order: ['order_amount' => number_format($total, 3, '.', ''), 'discount_amount' => 0, 'shipping_cost' => 0, 'total_tax_amount' => 0], line: ['qty' => $lines[0][0], 'price' => $lines[0][1], 'discount' => 0, 'tax' => 0]);
        DB::table('order_taxes')->delete();
        $ids = [(int) DB::table('order_details')->value('id'), ...array_map(fn (array $line): int => $this->line(...$line), array_slice($lines, 1))];
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::Both);
        $this->moved(100);

        return $ids;
    }

    private function line(int $units, string $price): int
    {
        return DB::table('order_details')->insertGetId(['order_id' => 100, 'product_id' => self::PRODUCT, 'variant' => '', 'qty' => $units, 'price' => $price, 'discount' => 0, 'tax' => 0, 'is_stock_decreased' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The sale as this part wrote it until its lines had names: a draft that is tied, signed without them. */
    private function sentAsItWasBefore(): int
    {
        DB::table('odoo_events')->delete();
        $product = app(LinkBook::class)->remoteOf($this->scope, Refs::product(id: self::PRODUCT), Refs::PRODUCT)->id;
        $lines = app(SalesOfTheShop::class)->read(Refs::order(id: 100))->lines;
        $signed = substr(hash('sha256', json_encode([self::CUSTOMER, array_map(static fn (SaleLine $line): array => $line->sign(), $lines)], JSON_THROW_ON_ERROR)), 0, 10);
        $sale = $this->person('sale.order', 'create', values: [
            'company_id' => $this->scope->companyId, 'partner_id' => $this->whereItIs()['partners']['customer'], 'warehouse_id' => $this->whereItIs()['warehouses']['gulf'], 'client_order_ref' => $this->referenceOfTheSale(),
            'origin' => '100 #' . $signed, 'order_line' => array_map(static fn (SaleLine $line): array => [0, 0, ['product_id' => $product, 'product_uom_qty' => $line->quantity, 'price_unit' => $line->unitPrice->toFloat()]], $lines),
        ]);
        $sale = is_array($sale) ? $sale[0] : $sale;
        app(LinkBook::class)->tie($this->scope, Refs::order(id: 100), new RemoteRef(model: Refs::SALE, id: $sale));

        return $sale;
    }

    /** @param list<string>|null $keys @return array<int|string, int> the line there by the line here */
    private function tiedLines(?array $keys = null): array
    {
        $keys ??= DB::table('order_details')->where('order_id', 100)->orderBy('id')->pluck('id')->map(strval(...))->all();
        $tied = [];
        foreach ($keys as $key) {
            $remote = app(LinkBook::class)->remoteOf($this->scope, Refs::order(id: 100, line: $key), Refs::SALE_LINE);
            $tied += $remote === null ? [] : [$key => $remote->id];
        }

        return $tied;
    }

    private function referenceOf(int|string $line): string
    {
        return app(NamesReferences::class)->referenceOf($this->scope, Refs::order(id: 100, line: (string) $line));
    }

    private function referenceOfTheSale(): string
    {
        return app(NamesReferences::class)->referenceOf($this->scope, Refs::order(id: 100));
    }

    private function lastWordOf(int $lineThere): string
    {
        $words = explode("\n", $this->seenByAPerson('sale.order.line', [['id', '=', $lineThere]], ['name'])[0]['name']);

        return end($words);
    }

    private function saleId(): int
    {
        return app(LinkBook::class)->remoteOf($this->scope, Refs::order(id: 100), Refs::SALE)->id;
    }

    /** @param list<string> $fields @return array<string, mixed> */
    private function saleSeen(array $fields): array
    {
        return $this->seenByAPerson('sale.order', [['id', '=', $this->saleId()]], $fields)[0];
    }

    private function sendWhatWaits(): void
    {
        foreach ($this->seenByAPerson('stock.picking', [['sale_id', '=', $this->saleId()], ['state', '=', 'assigned']], ['id']) as $picking) {
            $this->person('stock.picking', 'button_validate', [$picking['id']]);
        }
    }
}
