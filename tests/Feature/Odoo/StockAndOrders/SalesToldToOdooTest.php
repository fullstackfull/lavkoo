<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooEvent;
use App\Services\Odoo\Contracts\AsksAgain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\Taxes\Ties\TaxesOfADocument;
use App\Services\SalesChannels\Sync\ChannelOrderIngestor;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\TestCase;

class SalesToldToOdooTest extends TestCase
{
    use TellsOfOrders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shareOrdersWithOdoo();
    }

    public function test_a_sale_is_told_once_with_the_total_the_customer_pays_to_three_decimals_and_waits_where_a_person_confirms(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::NEVER]);
        $this->place();
        for ($time = 1; $time <= 10; $time++) {
            $this->moved(100);
            $this->tell();
        }

        $this->assertCount(1, $this->odoo->records['sale.order']);
        $sale = $this->saleOf(Refs::order(100));
        $this->assertSame([3.294, 'draft', self::PARTNER], [$sale['amount_total'], $sale['state'], $sale['partner_id']]);
        $lines = array_values(array_map(static fn (array $line): array => [$line['product_id'], (float) $line['product_uom_qty'], (float) $line['price_unit'], $line['tax_ids'][0][2]], $this->odoo->linesOf($sale['id'])));
        $this->assertSame([
            [self::REMOTE_PRODUCT, 2.0, 1.25, [self::REMOTE_TAX]],
            [self::DISCOUNT, 1.0, -0.315, [self::REMOTE_TAX]],
            [self::SHIPPING, 1.0, 1.0, []],
        ], $lines, 'the coupon takes its tax off with it, and the delivery bore none');
        $this->assertNull($this->reasonAside());
        $this->assertSame(['sale.order.create'], $this->odoo->deeds());
    }

    public function test_nothing_is_noted_and_nobody_is_called_while_odoo_or_the_domain_is_off(): void
    {
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::Off);
        $this->place(100);
        app(Installation::class)->rowOrNew()->update(['is_on' => false]);
        $this->place(101);
        $this->tell();

        $this->assertSame(0, OdooEvent::query()->count());
        $this->assertSame([], $this->odoo->deeds());
    }

    public function test_a_sale_whose_total_differs_there_waits_for_a_person_and_is_not_confirmed(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        $this->place(order: ['order_amount' => '3.295']);
        $this->tell();

        $this->assertSame('total_differs', $this->reasonAside());
        $this->assertSame('draft', $this->saleOf(Refs::order(100))['state']);

        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::DIFFERENCE => '0.001']);
        $this->change(100);
        $this->tell();
        $this->assertSame([null, 'sale'], [$this->reasonAside(), $this->saleOf(Refs::order(100))['state']]);
    }

    public function test_a_sale_in_another_currency_there_is_never_confirmed_though_its_figures_are_the_same(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        $this->place(order: ['currency_code' => 'BHD']);
        $this->tell();

        $this->assertSame(['currency_differs', 'draft'], [$this->reasonAside(), $this->saleOf(Refs::order(100))['state']]);
    }

    public function test_it_is_confirmed_once_when_it_is_paid_and_the_units_are_taken_off_once(): void
    {
        $place = $this->openPlace();
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PAID]);
        $this->place();
        $this->tell();
        $this->assertSame('draft', $this->saleOf(Refs::order(100))['state']);
        $this->hear($place);
        $this->assertSame(8, $this->inTheStore(), 'a draft reserves nothing there, so our own sale is taken off here');

        foreach (['confirmed', 'processing', 'processing'] as $status) {
            $this->change(100, ['payment_status' => 'paid', 'order_status' => $status]);
            $this->tell();
        }
        $this->assertSame(['sale.order.create', 'sale.order.action_confirm'], $this->odoo->deeds());
        $this->hear($place);
        $this->assertSame(8, $this->inTheStore());
    }

    public function test_when_two_sales_want_the_last_piece_the_one_odoo_could_not_reserve_for_is_set_aside(): void
    {
        $this->openPlace();
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: -7);
        $this->place(100);
        $this->place(101);
        $this->odoo->records['stock.quant'] = [];
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: 3);
        $this->tell();

        $this->assertNull($this->reasonAside('order:100'));
        $this->assertSame('not_all_reserved', $this->reasonAside('order:101'));
    }

    public function test_an_edit_before_it_is_confirmed_changes_the_lines_and_going_back_to_the_first_ones_does_too(): void
    {
        $this->place();
        $this->tell();
        foreach ([[1, '1.050', '1.991'], [2, '1.250', '3.294'], [1, '1.050', '1.991']] as [$units, $price, $total]) {
            $this->change(100, ['order_amount' => $total, 'discount_amount' => $units === 1 ? '0' : '0.115', 'total_tax_amount' => $units === 1 ? '0.041' : '0.109', 'shipping_cost' => $units === 1 ? '1.100' : '1.000'], ['qty' => $units, 'price' => $price]);
            $this->tell();
            $sale = $this->saleOf(Refs::order(100));
            $this->assertSame((float) $units, (float) array_values($this->odoo->linesOf($sale['id']))[0]['product_uom_qty']);
        }

        $this->assertCount(1, $this->odoo->records['sale.order']);
        $this->assertSame(3, count(array_keys($this->odoo->deeds(), 'sale.order.write', true)));
    }

    public function test_where_nothing_else_was_said_a_sale_is_confirmed_at_once_and_follows_a_change_and_a_cancellation(): void
    {
        $this->salesPolicy();
        $this->odoo->records['stock.quant'] = [];
        $this->place();
        $this->tell();
        $this->assertSame([null, 'sale'], [$this->reasonAside(), $this->saleOf(Refs::order(100))['state']], 'what is short in Odoo holds no sale of goods that the shop counts');

        $this->change(100, ['order_amount' => '4.607', 'discount_amount' => '0.115', 'total_tax_amount' => '0.172'], ['qty' => 3]);
        $this->tell();
        $this->assertSame([null, 'sale', 4.607], [$this->reasonAside(), $this->saleOf(Refs::order(100))['state'], $this->saleOf(Refs::order(100))['amount_total']]);

        $this->change(100, ['order_status' => 'canceled']);
        $this->tell();
        $this->assertSame([null, 'cancel'], [$this->reasonAside(), $this->saleOf(Refs::order(100))['state']]);
        $this->assertCount(1, $this->odoo->records['sale.order']);
    }

    public function test_a_sale_whose_tax_nobody_recorded_waits_where_nothing_else_was_said(): void
    {
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::Both, ['settings' => [SalePolicy::DISCOUNT_PRODUCT => self::DISCOUNT, SalePolicy::SHIPPING_PRODUCT => self::SHIPPING]]);
        $this->place();
        DB::table('order_taxes')->delete();
        $this->tell();

        $this->assertSame('tax_not_recorded', $this->reasonAside());
        $this->assertSame([], $this->odoo->deeds());
    }

    public function test_an_edit_after_it_was_invoiced_waits_for_a_person(): void
    {
        $this->place();
        $this->tell();
        $this->odoo->put('sale.order.line', ['qty_invoiced' => 2], array_key_first($this->odoo->linesOf($this->saleOf(Refs::order(100))['id'])));
        $this->change(100, line: ['qty' => 1]);
        $this->tell();

        $this->assertSame(['changed_after_it_was_invoiced', 'sale'], [$this->reasonAside(), $this->saleOf(Refs::order(100))['state']]);
    }

    public function test_an_edit_after_it_is_confirmed_waits_for_a_person_where_the_shop_said_so(): void
    {
        $this->salesPolicy([SalePolicy::CHANGE_CONFIRMED => SalePolicy::ASIDE]);
        $this->place();
        $this->tell();
        $this->change(100, ['order_amount' => '4.607', 'discount_amount' => '0.115', 'total_tax_amount' => '0.172'], ['qty' => 3]);
        $this->tell();
        $this->assertSame('changed_here_confirmed_there', $this->reasonAside());
        $this->assertSame(3.294, $this->saleOf(Refs::order(100))['amount_total']);

        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::CHANGE_CONFIRMED => SalePolicy::AGAIN]);
        $this->change(100);
        $this->tell();
        $sale = $this->saleOf(Refs::order(100));
        $this->assertSame([null, 'sale', 4.607], [$this->reasonAside(), $sale['state'], $sale['amount_total']]);
        $this->assertSame([3.0], array_values(array_filter(array_column($this->odoo->records['stock.quant'], 'reserved_quantity'))), 'the two of before are free again');
        $this->assertCount(1, $this->odoo->records['sale.order']);
    }

    public function test_an_edit_after_the_goods_left_is_never_written_over(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::CHANGE_CONFIRMED => SalePolicy::AGAIN, SalePolicy::CANCEL_CONFIRMED => SalePolicy::CANCEL]);
        $this->place();
        $this->tell();
        $this->odoo->validate($this->odoo->pickingOf($this->saleOf(Refs::order(100))['id']));

        $this->change(100, line: ['qty' => 1]);
        $this->tell();
        $this->assertSame('changed_after_it_left', $this->reasonAside());
        $this->change(100, ['order_status' => 'canceled']);
        $this->tell();
        $this->assertSame(['cancelled_after_it_left', 'sale'], [$this->reasonAside(), $this->saleOf(Refs::order(100))['state']]);
    }

    public function test_a_cancelled_order_cancels_a_draft_there_and_a_confirmed_sale_waits_where_the_shop_said_so(): void
    {
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::NEVER]);
        $this->place(100);
        $this->tell();
        $this->change(100, ['order_status' => 'canceled']);
        $this->tell();
        $this->assertSame('cancel', $this->saleOf(Refs::order(100))['state']);

        $this->salesPolicy([SalePolicy::CANCEL_CONFIRMED => SalePolicy::ASIDE]);
        $this->place(101);
        $this->tell();
        $this->change(101, ['order_status' => 'canceled']);
        $this->tell();
        $this->assertSame(['cancelled_here_confirmed_there', 'sale'], [$this->reasonAside('order:101'), $this->saleOf(Refs::order(101))['state']]);

        $this->salesPolicy([SalePolicy::CANCEL_CONFIRMED => SalePolicy::CANCEL]);
        $this->change(101);
        $this->tell();
        $this->assertSame([null, 'cancel'], [$this->reasonAside('order:101'), $this->saleOf(Refs::order(101))['state']]);
        $this->assertSame(0.0, (float) array_sum(array_column($this->odoo->records['stock.quant'], 'reserved_quantity')));
    }

    public function test_an_order_cancelled_before_it_was_told_is_not_told(): void
    {
        $this->place();
        $this->change(100, ['order_status' => 'canceled']);

        $this->assertSame(['told' => 2], $this->tell());
        $this->assertSame([], $this->odoo->deeds());
    }

    public function test_a_sale_cancelled_in_odoo_cancels_nothing_here_and_is_not_made_again(): void
    {
        $this->place();
        $this->tell();
        $this->odoo->put('sale.order', ['state' => 'cancel'], $this->saleOf(Refs::order(100))['id']);
        $this->change(100, ['order_status' => 'confirmed']);
        $this->tell();

        $this->assertSame('cancelled_in_odoo', $this->reasonAside());
        $this->assertSame('confirmed', DB::table('orders')->where('id', 100)->value('order_status'));
        $this->assertCount(1, $this->odoo->records['sale.order']);
    }

    public function test_a_lost_answer_makes_no_second_sale(): void
    {
        $this->odoo->nextWrites = ['lost_after'];
        $this->place();
        $this->tell();
        $this->change(100, ['order_status' => 'confirmed']);
        $this->tell();

        $this->assertCount(1, $this->odoo->records['sale.order']);
        $this->assertNotNull($this->saleOf(Refs::order(100)));
    }

    public function test_what_is_not_tied_or_not_decided_holds_the_sale_by_its_name_and_goes_on_once_it_is(): void
    {
        $this->storeProduct(51, provider: null, stock: 5);
        $this->place(line: ['product_id' => 51]);
        $this->tell();
        $this->assertSame(['product_not_tied', 'product_not_tied'], [$this->reasonAside(), $this->lastReason()]);
        $this->assertSame([], $this->odoo->deeds());

        $this->tieProduct(51, 501);
        $this->travel(11)->minutes();
        $this->tell();
        $this->assertNull($this->reasonAside());
        $this->assertNotNull($this->saleOf(Refs::order(100)));
    }

    public function test_a_tax_that_was_not_tied_by_itself_comes_from_what_the_tax_part_decided_of_the_same_sale(): void
    {
        DB::table('odoo_links')->where(['local_type' => 'tax'])->delete();
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        $this->place();
        $decided = ['held' => 'tax_never_asked', 'side' => null, 'position' => null, 'lines' => []];
        $this->mock(TaxesOfADocument::class)->shouldReceive('of')->andReturnUsing(static function (OdooScope $scope, string $type, string $id) use (&$decided): array {
            return [$type, $id] === ['order', '100'] ? $decided : ['held' => 'asked_of_another'] + $decided;
        });
        $this->tell();
        $this->assertSame('tax_not_tied', $this->reasonAside());
        $this->assertSame([], $this->odoo->deeds());

        $line = (string) DB::table('order_details')->value('id');
        $decided = ['held' => null, 'side' => 'shop', 'position' => null, 'lines' => [$line => ['tax_ids' => [self::REMOTE_TAX]], 'shipping' => ['tax_ids' => []]]];
        $this->travel(11)->minutes();
        $this->tell();
        $sale = $this->saleOf(Refs::order(100));
        $this->assertSame(['sale', 3.294], [$sale['state'], $sale['amount_total']]);
        $this->assertNull($this->reasonAside());
    }

    public function test_goods_decided_each_by_itself_go_with_their_own_tax_and_a_discount_over_both_has_no_one_answer(): void
    {
        $this->salesPolicy([SalePolicy::UNRECORDED_TAX => SalePolicy::HOLD, SalePolicy::DIFFERENCE => 9]);
        $this->storeProduct(51, provider: null, stock: 5);
        $this->tieProduct(51, 501);
        foreach ([100 => '0', 101 => '0.115'] as $orderId => $coupon) {
            $this->place($orderId, ['discount_amount' => $coupon], ['discount' => 0]);
            DB::table('order_details')->insert(['order_id' => $orderId, 'product_id' => 51, 'qty' => 1, 'price' => '1.000', 'discount' => 0, 'tax' => 0, 'variant' => '', 'is_stock_decreased' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('order_taxes')->delete();
        $this->mock(TaxesOfADocument::class)->shouldReceive('of')->andReturnUsing(static fn (OdooScope $scope, string $type, string $id): array => [
            'held' => null, 'side' => 'shop', 'position' => null,
            'lines' => ['shipping' => ['tax_ids' => []]] + DB::table('order_details')->where('order_id', $id)->pluck('product_id', 'id')->map(static fn (int $product): array => ['tax_ids' => $product === 51 ? [] : [self::REMOTE_TAX]])->all(),
        ]);
        $this->tell();

        $sale = $this->saleOf(Refs::order(100));
        $taxes = array_column(array_filter($this->odoo->records['sale.order.line'], static fn (array $line): bool => $line['order_id'] === $sale['id']), 'tax_ids');
        $this->assertSame([[self::REMOTE_TAX], [], []], array_map(static fn (array $of): array => is_array($of[0] ?? null) ? $of[0][2] : $of, $taxes));
        $this->assertSame([null, 'tax_not_recorded'], [$this->saleOf(Refs::order(101)), $this->reasonAside('order:101')]);
    }

    public function test_an_order_that_is_changed_and_changed_back_is_changed_back_in_odoo(): void
    {
        $this->place();
        $this->tell();
        $this->change(100, ['order_amount' => '4.607', 'discount_amount' => '0.115', 'total_tax_amount' => '0.172'], ['qty' => 3]);
        $this->tell();
        $this->assertSame(4.607, $this->saleOf(Refs::order(100))['amount_total']);

        $this->change(100, ['order_amount' => '3.294', 'discount_amount' => '0.115', 'total_tax_amount' => '0.109'], ['qty' => 2]);
        $this->tell();
        $this->assertSame([3.294, null], [$this->saleOf(Refs::order(100))['amount_total'], $this->reasonAside()]);
        $this->change(100, ['order_amount' => '4.607', 'discount_amount' => '0.115', 'total_tax_amount' => '0.172'], ['qty' => 3]);
        $this->tell();
        $this->assertSame([4.607, null], [$this->saleOf(Refs::order(100))['amount_total'], $this->reasonAside()]);
    }

    public function test_an_unrecorded_tax_is_not_guessed(): void
    {
        $this->salesPolicy([SalePolicy::UNRECORDED_TAX => SalePolicy::HOLD]);
        $this->place();
        DB::table('order_taxes')->delete();
        $this->tell();

        $this->assertSame('tax_not_recorded', $this->reasonAside());
        $this->assertSame([], $this->odoo->deeds());
    }

    public function test_sellers_and_tills_are_not_told_where_the_shop_said_no_and_a_guest_goes_under_the_partner_of_guests(): void
    {
        $this->salesPolicy([SalePolicy::TELLS => ['seller' => false, 'till' => false]]);
        $this->place(100, ['seller_is' => 'seller']);
        $this->place(101, ['order_type' => 'POS']);
        $this->place(102, ['is_guest' => 1, 'customer_id' => 77]);
        $this->tell();
        $this->assertNull($this->saleOf(Refs::order(100)));
        $this->assertNull($this->saleOf(Refs::order(101)));
        $this->assertSame(32, $this->saleOf(Refs::order(102))['partner_id']);

        $this->salesPolicy();
        $this->setOdooPolicy($this->scope, OdooDomain::Invoicing, SyncDirection::ToOdoo, ['settings' => [DocumentChoices::SELLER_SALES => DocumentChoices::PRINCIPAL]]);
        $this->change(100);
        $this->tell();
        $this->assertNotNull($this->saleOf(Refs::order(100)));
    }

    public function test_a_sellers_sale_waits_until_it_is_said_whose_it_is_and_one_sold_for_the_seller_is_no_sale_of_ours(): void
    {
        $this->place(100, ['seller_is' => 'seller', 'seller_id' => 3]);
        $this->place(101, ['seller_is' => 'seller', 'seller_id' => 4]);
        $this->place(102, ['seller_is' => 'seller', 'seller_id' => 3, 'order_type' => 'POS']);
        $this->place(103);
        $this->tell();
        $this->assertNotNull($this->saleOf(Refs::order(103)), 'the shop\'s own sale asks nobody');
        $this->assertCount(1, $this->odoo->records['sale.order']);
        $this->assertSame([OdooEvent::HELD => 3, OdooEvent::TOLD => 1], OdooEvent::query()->where('domain', OdooDomain::Sales)->get()->countBy('state')->sortKeys()->all());

        $this->setOdooPolicy($this->scope, OdooDomain::Invoicing, SyncDirection::ToOdoo, ['settings' => [DocumentChoices::SELLER_SALES => DocumentChoices::AGENT, DocumentChoices::SELLER_SALES_OF => [4 => DocumentChoices::PRINCIPAL]]]);
        app(AsksAgain::class)->choiceWasMade(choice: OpenChoices::nameOf(reason: DocumentWaits::SELLER_POLICY_NOT_SET), scope: $this->scope);
        $this->tell();
        $this->assertSame([null, true, null], [$this->saleOf(Refs::order(100)), $this->saleOf(Refs::order(101)) !== null, $this->saleOf(Refs::order(102))]);
        $this->assertSame([OdooEvent::TOLD => 4], OdooEvent::query()->where('domain', OdooDomain::Sales)->get()->countBy('state')->all());
    }

    public function test_an_order_from_before_the_first_day_is_not_told_when_it_moves_later(): void
    {
        $this->salesPolicy(more: ['starts_on' => '2026-11-10']);
        $this->place(order: ['created_at' => '2026-11-09 23:00:00']);
        $this->tell();

        $this->assertSame([], $this->odoo->deeds());
    }

    public function test_the_order_made_to_ship_a_marketplaces_order_is_that_order_and_not_a_second_sale(): void
    {
        $this->salesPolicy([]);
        $mapping = app(ChannelOrderIngestor::class)->ingest($this->trendyolAccount(), $this->remoteOrder())->mapping;
        $mapping->lines()->update(['product_id' => self::PRODUCT, 'variant_key' => '', 'quantity' => 2, 'unit_price' => '5.000', 'discount_total' => 0]);
        $mapping->update(['order_total' => '10.000', 'shipping_total' => 0, 'currency' => 'KWD']);
        $this->tell();
        $this->assertNull($this->reasonAside('channel_order:' . $mapping->id));
        $sale = $this->saleOf(Refs::channelOrder($mapping->id));
        $this->assertSame([33, 'sale'], [$sale['partner_id'], $sale['state']]);
        $line = app(LinkBook::class)->remoteOf($this->scope, Refs::channelOrder($mapping->id, line: (string) $mapping->lines()->value('id')), Refs::SALE_LINE);
        $this->assertSame([array_key_first($this->odoo->linesOf($sale['id']))], [$line?->id]);

        DB::table('orders')->insert(['id' => 300, 'customer_id' => 0, 'order_status' => 'pending', 'payment_method' => 'marketplace_prepaid', 'order_amount' => 10, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_details')->insert(['order_id' => 300, 'product_id' => self::PRODUCT, 'qty' => 2, 'price' => 5, 'is_stock_decreased' => 0, 'variant' => '']);
        $this->moved(300);
        $this->tell();
        $mapping->update(['order_id' => 300]);
        $this->change(300, ['order_status' => 'processing']);
        $this->tell();

        $this->assertCount(1, $this->odoo->records['sale.order']);
        $this->assertNull($this->saleOf(Refs::order(300)));
    }

    public function test_a_sale_goes_to_the_odoo_of_its_own_shop_and_one_that_fits_two_goes_to_neither(): void
    {
        $account = $this->odooEngineConnection();
        $bahrain = $this->openOdooScope(account: $account, companyId: 2, country: 'BH');
        $this->salesPolicy(scope: $bahrain);
        $this->place(100);
        $this->place(101, ['storefront_country' => 'BH']);
        $this->assertSame([$this->scope->id, $bahrain->id], OdooEvent::query()->orderBy('id')->pluck('scope_id')->all());

        $second = $this->openOdooScope(account: $account, companyId: 1, country: 'BH');
        $this->salesPolicy(scope: $second);
        $this->place(102, ['storefront_country' => 'BH']);
        $this->assertSame([null, 'more_than_one_scope'], [OdooEvent::query()->latest('id')->value('scope_id'), $this->lastReason()]);
    }

    public function test_a_change_that_is_taken_back_leaves_no_event(): void
    {
        try {
            DB::transaction(function (): void {
                $this->place();
                throw new \RuntimeException('taken back');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, OdooEvent::query()->count());
    }
}
