<?php

namespace Tests\Feature\Odoo\Trade;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradePriceRule;
use App\Models\Odoo\TradeQuestion;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\Prices\PriceRules;
use App\Services\Odoo\Trade\Prices\TellsPrices;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsTradeWithOdoo;
use Tests\TestCase;

class PricesGoBothWaysTest extends TestCase
{
    use BuildsTradeWithOdoo;

    private const LIST = 40;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheTrade();
        $this->tieUnitAndCategory();
        $this->odoo->put(model: 'product.pricelist', values: ['name' => 'Shop', 'currency_id' => [1, 'SAR']], id: self::LIST);
        $this->odoo->settings = ['prices_are_in' => 'price_list', 'price_list' => self::LIST, 'tax_in_prices' => 'as_in_the_shop'];
    }

    public function test_each_variant_has_its_line_in_the_list_and_ten_tellings_write_it_once(): void
    {
        $product = $this->lampOfManyKinds();
        $variation = json_decode($product->variation, true);
        $variation[3]['price'] = 72.5;
        DB::table('products')->update(['variation' => json_encode($variation)]);
        $this->tellTheProduct(2);
        for ($time = 0; $time < 10; $time++) {
            $this->tellThePrices(2);
        }

        $this->assertSame(['60', '60', '60', '72.5'], array_values(array_column($this->odoo->records['product.pricelist.item'], 'fixed_price')));
        $this->assertSame([self::LIST], array_values(array_unique(array_column($this->odoo->records['product.pricelist.item'], 'pricelist_id'))));
        foreach (array_keys($this->odoo->records['product.pricelist.item']) as $id) {
            $this->assertNotSame(InboundResult::Updated, $this->hearRule($id));
        }
    }

    public function test_what_a_customer_pays_is_told_and_a_clearance_with_its_days(): void
    {
        Date::setTestNow('2027-07-10 12:00:00');
        $this->lamp(extra: ['unit_price' => 50, 'discount' => 10, 'discount_type' => 'percent']);
        DB::table('stock_clearance_setups')->insert(['id' => 1, 'setup_by' => 'admin', 'is_active' => 1, 'duration_start_date' => '2027-07-01', 'duration_end_date' => '2027-07-20', 'offer_active_time' => 'always']);
        DB::table('stock_clearance_products')->insert(['product_id' => 1, 'setup_id' => 1, 'is_active' => 1, 'added_by' => 'admin', 'discount_type' => 'flat', 'discount_amount' => 12.5]);
        $this->tellTheProduct(1);
        $this->tellThePrices(1);

        [$always, $offer] = array_values($this->odoo->records['product.pricelist.item']);
        $this->assertSame('45', $always['fixed_price']);
        $this->assertSame('37.5', $offer['fixed_price']);
        $from = Date::parse($offer['date_start'], 'UTC')->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        $until = Date::parse($offer['date_end'], 'UTC')->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        $this->assertSame(['2027-07-01 00:00:00', '2027-07-20 23:59:59'], [$from, $until]);

        DB::table('stock_clearance_products')->update(['is_active' => 0]);
        $this->tellThePrices(1);
        $this->assertSame(Date::now()->utc()->format('Y-m-d H:i:s'), array_values($this->odoo->records['product.pricelist.item'])[1]['date_end']);
        $this->assertCount(2, $this->odoo->records['product.pricelist.item']);
    }

    public function test_a_price_of_odoo_is_taken_and_two_changes_of_one_price_are_a_conflict(): void
    {
        $this->lamp();
        $this->tellTheProduct(1);
        $this->tellThePrices(1);
        $rule = array_key_first($this->odoo->records['product.pricelist.item']);
        $this->odoo->edit(ref: $this->rule($rule), values: ['fixed_price' => '55.25']);

        $this->assertSame(InboundResult::Updated, $this->hearRule($rule));
        $this->assertSame('55.25', $this->unitPrice());

        $this->odoo->edit(ref: $this->rule($rule), values: ['fixed_price' => '57']);
        DB::table('products')->update(['unit_price' => 60]);
        $this->assertSame(InboundResult::Conflict, $this->hearRule($rule));
        $this->tellThePrices(1);
        $this->assertSame('60', $this->unitPrice());
        $this->assertSame('57', $this->odoo->records['product.pricelist.item'][$rule]['fixed_price']);
        $this->assertSame(['agreed' => '55.25', 'odoo' => '57', 'shop' => '60'], collect(TradeQuestion::sole()->details['fields']['price'])->sortKeys()->all());

        $this->odoo->deciders['product.price'] = 'odoo';
        $this->assertSame(InboundResult::Updated, $this->hearRule($rule));
        $this->assertSame('57', $this->unitPrice());
    }

    public function test_an_offer_with_days_begins_and_ends_by_itself(): void
    {
        Date::setTestNow('2027-07-10 12:00:00');
        $this->tiedLampWithoutAgreedPrice();
        $always = $this->odoo->put(model: 'product.pricelist.item', values: $this->line(['fixed_price' => '50']));
        $offer = $this->odoo->put(model: 'product.pricelist.item', values: $this->line(['fixed_price' => '39.9', 'date_start' => '2027-07-12 00:00:00', 'date_end' => '2027-07-14 00:00:00']));
        $this->hearRule($always->id);
        $this->hearRule($offer->id);
        $this->assertSame('50', $this->unitPrice());

        Date::setTestNow('2027-07-13 12:00:00');
        $this->artisan('odoo:trade-prices')->expectsOutput('Changed: 1');
        $this->artisan('odoo:trade-prices')->expectsOutput('Changed: 0');
        $this->assertSame('39.9', $this->unitPrice());

        Date::setTestNow('2027-07-15 12:00:00');
        $this->artisan('odoo:trade-prices');
        $this->assertSame('50', $this->unitPrice());
    }

    public function test_an_offer_that_was_deleted_there_does_not_begin(): void
    {
        Date::setTestNow('2027-07-10 12:00:00');
        $this->tiedLampWithoutAgreedPrice();
        $offer = $this->odoo->put(model: 'product.pricelist.item', values: $this->line(['fixed_price' => '39.9', 'date_start' => '2027-07-12 00:00:00']));
        $this->hearRule($offer->id);
        unset($this->odoo->records['product.pricelist.item'][$offer->id]);

        Date::setTestNow('2027-07-13 12:00:00');
        $this->artisan('odoo:trade-prices');

        $this->assertSame('50', $this->unitPrice());
        $this->assertSame('it_is_no_longer_in_odoo', TradePriceRule::sole()->reason);
    }

    public function test_a_price_from_a_quantity_on_is_kept_and_is_never_the_price_of_one(): void
    {
        $this->tiedLampWithoutAgreedPrice();
        $rule = $this->odoo->put(model: 'product.pricelist.item', values: $this->line(['fixed_price' => '30', 'min_quantity' => 12.0]));

        $this->assertSame(InboundResult::Created, $this->hearRule($rule->id));

        $this->assertSame('50', $this->unitPrice());
        $kept = $this->app->make(PriceRules::class)->byQuantity(scope: $this->scope, productId: 1, line: '', at: Date::now());
        $this->assertSame([12, 30], [(int) $kept->sole()->from_quantity, (int) $kept->sole()->price]);
    }

    public function test_what_cannot_be_compared_is_refused_and_named(): void
    {
        $this->tiedLampWithoutAgreedPrice();
        $cases = [
            'a_rule_over_many_articles' => $this->line(['applied_on' => '3_global', 'product_id' => false, 'fixed_price' => '10']),
            'a_price_that_is_worked_out_in_odoo' => $this->line(['compute_price' => 'percentage', 'percent_price' => '10']),
            'a_price_of_nothing' => $this->line(['fixed_price' => '0']),
            'finer_than_the_coins_of_the_currency' => $this->line(['fixed_price' => '10.005']),
            'the_price_is_in_another_currency' => $this->line(['currency_id' => [2, 'KWD']]),
        ];
        foreach ($cases as $reason => $line) {
            $rule = $this->odoo->put(model: 'product.pricelist.item', values: $line);
            $this->assertSame(InboundResult::Refused, $this->hearRule($rule->id), $reason);
            $this->assertSame($reason, TradeQuestion::where('remote_id', $rule->id)->value('reason'));
        }
        $this->odoo->settings['tax_in_prices'] = null;
        $rule = $this->odoo->put(model: 'product.pricelist.item', values: $this->line());
        $this->assertSame(InboundResult::Refused, $this->hearRule($rule->id));
        $this->tellThePrices(1);
        $this->assertSame(2, TradeQuestion::where('reason', 'nobody_said_whether_tax_is_in_the_prices')->count());
        $this->assertSame('50', $this->unitPrice());
    }

    public function test_a_price_there_does_not_push_a_discount_here_aside(): void
    {
        $this->tiedLampWithoutAgreedPrice();
        DB::table('products')->update(['discount' => 5, 'discount_type' => 'flat']);
        $this->odoo->deciders['product.price'] = 'odoo';
        $rule = $this->odoo->put(model: 'product.pricelist.item', values: $this->line(['fixed_price' => '40']));

        $this->assertSame(InboundResult::Refused, $this->hearRule($rule->id));

        $this->assertSame('50', $this->unitPrice());
        $this->assertSame('a_discount_stands_on_it_here', TradeQuestion::sole()->reason);
    }

    public function test_dinars_keep_three_decimals_and_a_list_that_rounds_them_is_named(): void
    {
        $this->sellIn(92);
        $this->odoo->edit(ref: new RemoteRef(model: 'product.pricelist', id: self::LIST), values: ['currency_id' => [2, 'KWD']]);
        $this->lamp(extra: ['unit_price' => 1.255]);
        $this->tellTheProduct(1);
        $this->tellThePrices(1);
        $rule = array_key_first($this->odoo->records['product.pricelist.item']);
        $this->assertSame('1.255', $this->odoo->records['product.pricelist.item'][$rule]['fixed_price']);

        $this->odoo->edit(ref: $this->rule($rule), values: ['fixed_price' => '1.375', 'currency_id' => [2, 'KWD'], 'product_id' => [$this->variantId(), 'x']]);
        $this->assertSame(InboundResult::Updated, $this->hearRule($rule));
        $this->assertSame('1.375', $this->unitPrice());

        DB::table('products')->update(['unit_price' => 1.405]);
        $this->odoo->rounds = ['product.pricelist.item' => ['fixed_price' => 2]];
        $this->tellThePrices(1);
        $this->assertSame('odoo_keeps_prices_with_fewer_decimals', TradeQuestion::sole()->reason);
    }

    public function test_the_sales_price_serves_a_company_without_lists(): void
    {
        $this->odoo->settings = ['prices_are_in' => 'sales_price', 'tax_in_prices' => 'as_in_the_shop'];
        $this->lamp();
        $this->tellTheProduct(1);
        $this->tellThePrices(1);
        $template = $this->odoo->remoteOf(scope: $this->scope, local: TellsCatalogue::ref(1), model: 'product.template');
        $this->assertSame('50', $this->odoo->records['product.template'][$template->id]['list_price']);

        $variant = new RemoteRef(model: 'product.product', id: $this->variantId());
        $this->odoo->edit(ref: $variant, values: ['lst_price' => '48.5', 'currency_id' => [1, 'SAR']]);
        $this->assertSame(InboundResult::Updated, $this->hear(ref: $variant, domain: OdooDomain::Prices));
        $this->assertSame('48.5', $this->unitPrice());
    }

    public function test_a_price_of_a_dozen_is_not_the_price_of_a_piece(): void
    {
        $this->tiedLampWithoutAgreedPrice();
        $template = $this->odoo->remoteOf(scope: $this->scope, local: TellsCatalogue::ref(1), model: 'product.template');
        $this->odoo->edit(ref: $template, values: ['uom_id' => [2, 'Dozens']]);
        $rule = $this->odoo->put(model: 'product.pricelist.item', values: $this->line(['fixed_price' => '500']));

        $this->assertSame(InboundResult::Refused, $this->hearRule($rule->id));
        $this->assertSame('it_is_sold_in_another_unit_there', TradeQuestion::sole()->reason);
    }

    private function tiedLampWithoutAgreedPrice(): void
    {
        $this->lamp();
        $this->tellTheProduct(1);
        $this->odoo->deciders['product.price'] = 'odoo';
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function line(array $values = []): array
    {
        return $values + [
            'pricelist_id' => [self::LIST, 'Shop'], 'applied_on' => '0_product_variant', 'product_id' => [$this->variantId(), 'Desk lamp'], 'compute_price' => 'fixed', 'fixed_price' => '45',
            'min_quantity' => 0.0, 'date_start' => false, 'date_end' => false, 'currency_id' => [1, 'SAR'],
        ];
    }

    private function variantId(): int
    {
        return $this->odoo->remoteOf(scope: $this->scope, local: TellsCatalogue::ref(1), model: 'product.product')->id;
    }

    private function rule(int $id): RemoteRef
    {
        return new RemoteRef(model: 'product.pricelist.item', id: $id);
    }

    private function hearRule(int $id): InboundResult
    {
        $this->odoo->records['product.pricelist.item'][$id] += ['currency_id' => [1, 'SAR']];

        return $this->hear($this->rule($id));
    }

    private function unitPrice(): string
    {
        return rtrim(rtrim(number_format((float) DB::table('products')->value('unit_price'), 3, '.', ''), '0'), '.');
    }

    private function tellTheProduct(int $id): void
    {
        $this->tell(domain: OdooDomain::Catalogue, name: TellsCatalogue::PRODUCT_CHANGED, type: 'product', id: $id);
    }

    private function tellThePrices(int $id): void
    {
        $this->tell(domain: OdooDomain::Prices, name: TellsPrices::CHANGED, type: 'product', id: $id);
    }
}
