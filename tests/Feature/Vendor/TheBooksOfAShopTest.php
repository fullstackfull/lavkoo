<?php

namespace Tests\Feature\Vendor;

use App\Services\Analytics\AnalyticsEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;
use Tests\Support\BuildsTheAnalyticsTables;

/** What the drawn books of a shop say: where its money went, what it sold most, how full its shelves are, and who looked at its products. */
class TheBooksOfAShopTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;
    use BuildsTheAnalyticsTables;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        $this->buildTheAnalyticsTables();
        $this->setSetting('currency_model', 'single_currency');
        config(['analytics.enabled' => true]);
        $this->openThePanel(of: 'vendor');
    }

    protected function tearDown(): void
    {
        $this->tearDownTheAnalyticsTables();

        parent::tearDown();
    }

    public function test_what_was_taken_and_what_stays_come_to_what_the_customers_paid_in_each_currency(): void
    {
        $this->printABlockPerCurrency();
        $this->sell(orderId: 1, amount: 100, money: self::RIYALS, settlement: ['admin_commission' => 10]);
        $this->sell(orderId: 2, amount: 60, money: self::RIYALS, settlement: ['admin_commission' => 6], order: ['deliveryman_charge' => 4, 'delivery_type' => 'self_delivery']);
        $this->sell(orderId: 3, amount: 12.5, money: self::DINARS, settlement: ['admin_commission' => 1.25]);
        $this->sell(orderId: 4, amount: 900, money: self::RIYALS, order: ['seller_id' => self::SECOND_VENDOR]);

        $kept = collect($this->get('/vendor/transaction/order-list?date_type=this_year')->assertOk()->viewData('kept')['blocks'])->keyBy('currency_code');

        $this->assertEqualsCanonicalizing(['SAR', 'KWD'], $kept->keys()->all());
        $this->assertSame([160.0, 16.0, 4.0], [$kept['SAR']['sums']['paid'], $kept['SAR']['sums']['commission'], $kept['SAR']['sums']['riders']]);
        $this->assertSame([12.5, 1.25], [$kept['KWD']['sums']['paid'], $kept['KWD']['sums']['commission']]);
        foreach ($kept as $code => ['sums' => $sums]) {
            $this->assertEqualsWithDelta($sums['stays'], $sums['paid'] + $sums['made_up'] - $sums['commission'] - $sums['delivery'] - $sums['riders'], 0.001, $code);
        }
    }

    public function test_the_product_report_begins_with_what_sold_most_and_can_be_turned_round(): void
    {
        [$few, $many] = $this->twoProductsOfTheShop();
        $this->sell(orderId: 1, amount: 10, money: self::RIYALS, line: ['product_id' => $few, 'qty' => 2]);
        $this->sell(orderId: 2, amount: 10, money: self::RIYALS, line: ['product_id' => $many, 'qty' => 7]);
        $rows = fn (string $address): array => $this->get('/vendor/report/all-product?date_type=this_year' . $address)->assertOk()->viewData('products')->pluck('id')->all();

        $this->assertSame([$many, $few], array_slice($rows(''), 0, 2));
        $this->assertSame([$few, $many], array_slice($rows('&sorted=sold'), -2));
    }

    public function test_the_shelves_count_every_product_and_not_only_those_of_the_page(): void
    {
        [$few, $many] = $this->twoProductsOfTheShop();
        DB::table('products')->where('id', $few)->update(['current_stock' => 0]);
        DB::table('products')->where('id', $many)->update(['current_stock' => 5000]);
        $this->setSetting('pagination_limit', '1');
        // As the platform's own database has it; the page offers the categories of the first level.
        if (!Schema::hasColumn('categories', 'position')) {
            Schema::table('categories', static fn (Blueprint $table) => $table->integer('position')->default(0));
        }

        $page = $this->get('/vendor/report/stock-product-report')->assertOk();

        $this->assertSame(1, $page->viewData('products')->count());
        ['inStock' => $inStock, 'soonOut' => $soonOut, 'out' => $out] = $page->viewData('shelves');
        $this->assertSame($page->viewData('products')->total(), $inStock + $soonOut + $out);
        $this->assertGreaterThanOrEqual(1, min($inStock, $out));
    }

    public function test_the_analytics_are_of_the_days_a_shop_chose_and_name_only_its_own_products(): void
    {
        [$own] = $this->twoProductsOfTheShop();
        $foreign = DB::table('products')->where('id', '!=', $own)->value('id');
        DB::table('products')->where('id', $foreign)->update(['added_by' => 'seller', 'user_id' => self::SECOND_VENDOR, 'name' => 'Of another shop']);
        $this->aLookAt(product: $own, day: now()->subDays(40)->toDateString());
        $this->aLookAt(product: $own, day: now()->subDays(2)->toDateString());
        $this->aLookAt(product: $foreign, day: now()->subDays(2)->toDateString());

        $chosen = $this->get('/vendor/analytics?' . http_build_query(['from' => now()->subDays(41)->toDateString(), 'to' => now()->subDays(39)->toDateString()]))->assertOk();
        $this->assertSame(1, $chosen->viewData('data')['summary']['product_views']);

        $week = $this->get('/vendor/analytics?range=7d')->assertOk()->assertDontSee('Of another shop')->assertSeeInOrder([translate('a_product_you_no_longer_have'), $foreign]);
        $this->assertSame(2, $week->viewData('data')['summary']['product_views']);
        $this->assertSame([$own], $week->viewData('goods')->keys()->all());
    }

    public function test_days_that_cannot_be_read_are_the_window_a_page_opens_with(): void
    {
        $usual = $this->get('/vendor/analytics')->assertOk()->viewData('window');
        $strange = $this->get('/vendor/analytics?from[]=1&to=x&range[]=7d')->assertOk()->viewData('window');

        $this->assertSame([$usual->from->toDateString(), $usual->to->toDateString()], [$strange->from->toDateString(), $strange->to->toDateString()]);
    }

    /** @return array{0: int, 1: int} */
    private function twoProductsOfTheShop(): array
    {
        $ids = DB::table('products')->orderBy('id')->limit(2)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $kind = Schema::hasColumn('products', 'product_type') ? ['product_type' => 'physical'] : [];
        DB::table('products')->whereIn('id', $ids)->update($kind + ['added_by' => 'seller', 'user_id' => self::FIRST_VENDOR, 'request_status' => 1]);

        return $ids;
    }

    private function aLookAt(int $product, string $day): void
    {
        $visit = DB::table('analytics_events')->count() + 1;
        DB::table('analytics_events')->insert([
            'name' => AnalyticsEvent::PRODUCT_VIEWED, 'visitor_id' => "visitor-{$visit}", 'session_id' => "session-{$visit}", 'vendor_id' => self::FIRST_VENDOR,
            'entity_type' => 'product', 'entity_id' => (string) $product, 'occurred_at' => $day . ' 10:00:00',
        ]);
    }
}
