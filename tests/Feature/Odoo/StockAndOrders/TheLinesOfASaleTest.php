<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Odoo\StockAndOrders\Support\NamesTheLinesOfASale;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\Support\Odoo\FakeOdooServer;
use Tests\TestCase;

/** Each line of a sale is tied to its own line in Odoo, on the simulator of the three releases. The same scenes run against a real one in {@see OnARealOdooTest}. */
class TheLinesOfASaleTest extends TestCase
{
    use NamesTheLinesOfASale;
    use TellsOfOrders;

    private FakeOdooServer $fakeOdoo;

    /** @return array<string, array{0: string}> */
    public static function releases(): array
    {
        return ['19.0' => ['19.0'], '18.0' => ['18.0'], '17.0' => ['17.0']];
    }

    #[DataProvider('releases')]
    public function test_two_lines_alike_an_added_and_a_cancelled_one_keep_their_own_line_there(string $release): void
    {
        $this->stand($release);
        $this->twoAlikeAnAddedAndACancelledLine();
    }

    #[DataProvider('releases')]
    public function test_the_lines_of_a_sale_sent_before_they_had_names_are_tied_later_without_a_second_sale(string $release): void
    {
        $this->stand($release);
        $this->linesSentBeforeTheyHadNamesAreTiedLater();
    }

    #[DataProvider('releases')]
    public function test_two_lines_alike_sent_before_they_had_names_wait_for_a_person_who_names_them(string $release): void
    {
        $this->stand($release);
        $this->twoAlikeSentBeforeTheyHadNamesWaitForAPerson();
    }

    #[DataProvider('releases')]
    public function test_an_invoice_on_the_lines_stands_on_the_sale_and_leaves_nothing_to_invoice(string $release): void
    {
        $this->stand($release);
        $this->theInvoiceStandsOnTheSale();
    }

    #[DataProvider('releases')]
    public function test_a_lost_answer_ties_the_same_lines_and_makes_no_second_sale(string $release): void
    {
        $this->stand($release);
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED] + $this->settingsOfTheSale());
        $this->fakeOdoo->loseTheAnswer('sale.order.create');
        $lines = $this->placeLines([[1, '1.250'], [1, '1.250']]);
        for ($time = 1; $time <= 5; $time++) {
            $this->tell();
            $this->travel(2)->hours();
        }

        $this->assertSame([], $this->fakeOdoo->ordersLeft());
        $this->assertCount(1, $this->fakeOdoo->rows('sale.order', ['client_order_ref' => $this->referenceOfTheSale()]));
        $this->assertSame(array_map($this->referenceOf(...), $lines), array_map($this->lastWordOf(...), array_values($this->tiedLines())));
    }

    public function test_a_line_that_somebody_copied_there_is_not_told_apart_and_one_that_was_tied_stays_so(): void
    {
        $this->stand('19.0');
        $this->salesPolicy($this->settingsOfTheSale());
        $lines = $this->placeLines([[1, '1.250'], [2, '1.000']]);
        $this->tell();
        $before = $this->tiedLines();
        $copied = $this->fakeOdoo->rows('sale.order.line', ['order_id' => $this->saleId()])[0];
        $this->person('sale.order.line', 'create', values: ['order_id' => $this->saleId(), 'product_id' => $copied['product_id'], 'name' => $copied['name'], 'product_uom_qty' => 1, 'price_unit' => 1.25]);
        $this->change(100);
        $this->tell();
        $this->assertSame([$before, 'total_differs'], [$this->tiedLines(), $this->reasonAside()]);

        DB::table('odoo_links')->where(['model' => Refs::SALE_LINE, 'local_line' => (string) $lines[0]])->delete();
        $this->change(100);
        $this->tell();
        $this->assertSame([array_slice($before, 1, preserve_keys: true), 'lines_not_matched'], [$this->tiedLines(), $this->reasonAside()]);
    }

    protected function person(string $model, string $method, array $ids = [], array $values = []): mixed
    {
        $hand = $this->fakeOdoo->as('catalogue', $this->whereItIs()['companies']['gulf']);

        return match ($method) {
            'create' => $hand->create($model, $values),
            'write' => $hand->write($model, $ids, $values),
            default => $hand->call($model, $method, $ids),
        };
    }

    protected function seenByAPerson(string $model, array $domain, array $fields): array
    {
        return $this->fakeOdoo->as('catalogue', $this->whereItIs()['companies']['gulf'])->find($model, $domain, $fields);
    }

    protected function whereItIs(): array
    {
        return $this->fakeOdoo->where();
    }

    private function stand(string $release): void
    {
        $this->prepareTheShop();
        $this->giveOrdersTheirAmounts();
        $this->fakeOdoo = FakeOdooServer::lab($release);
        $where = $this->fakeOdoo->where();
        $account = $this->odooEngineConnection($release === '19.0' ? OdooTransport::Json2 : OdooTransport::XmlRpc);
        $this->fakeOdoo->serve($account);
        $this->scope = $this->openOdooScope(account: $account->fresh(), companyId: $where['companies']['gulf']);
        $this->setOdooPolicy($this->scope, OdooDomain::Stock, SyncDirection::Both);
        $this->salesPolicy($this->settingsOfTheSale());

        $isOld = $release === '17.0';
        $product = $this->person('product.product', 'create', values: ['name' => 'Goods of the test', 'taxes_id' => [[6, 0, []]]] + ($isOld ? ['detailed_type' => 'product'] : ['type' => 'consu', 'is_storable' => true]));
        $quant = $this->fakeOdoo->as('catalogue', $where['companies']['gulf'])->create('stock.quant', ['product_id' => $product, 'location_id' => $where['stock_locations']['gulf'], 'inventory_quantity' => 10], ['inventory_mode' => true]);
        $this->person('stock.quant', 'action_apply_inventory', [$quant]);
        $this->storeProduct(self::PRODUCT, provider: null, stock: 10);
        $this->tieProduct(self::PRODUCT, $product);
        $links = app(LinkBook::class);
        $links->tie($this->scope, Refs::customer(id: self::CUSTOMER), new RemoteRef(model: Refs::PARTNER, id: $where['partners']['customer']));
        $links->tie($this->scope, Refs::tax(id: self::TAX), new RemoteRef(model: Refs::TAX, id: $where['taxes']['gulf.sale.excluded']));
    }
}
