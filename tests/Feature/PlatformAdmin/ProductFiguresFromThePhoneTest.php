<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\Management\PlatformProductFigures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\BuildsPlatformStaffWorld;
use Tests\Support\DoesDailyManagement;

/**
 * The price and the stock of one of the platform's own products from the phone (F-048): in the money of its market, by the panel's rules, never over
 * what somebody else changed meanwhile, never below what is promised to orders, and never into an order that was placed.
 */
class ProductFiguresFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use BuildsPlatformStaffWorld;
    use DoesDailyManagement;

    private const PRICE = 'own-products/' . self::OWN_PRODUCT . '/price';

    private const STOCK_PATH = 'own-products/' . self::OWN_PRODUCT . '/stock';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        $this->token = $this->operator()['token'];
    }

    public function test_the_figures_are_text_in_the_money_of_the_market_with_what_is_held(): void
    {
        $figures = $this->figures();

        $this->assertSame(['KWD', 3, '5.000', '0.000', 'flat'], [$figures['currency'], $figures['decimals'], $figures['price'], $figures['discount'], $figures['discount_type']]);
        $this->assertSame([self::STOCK, self::HELD, null, null], [$figures['stock'], $figures['held'], $figures['price_is_not_set_here'], $figures['stock_is_not_set_here']]);
    }

    public function test_a_new_price_is_stored_written_down_and_leaves_a_placed_order_as_it_was(): void
    {
        $this->setPrice()->assertOk()->assertJsonPath('data.price', '4.250')->assertJsonPath('data.discount', '10.00');

        $product = DB::table('products')->where('id', self::OWN_PRODUCT)->first();
        $this->assertSame([4.25, 10.0, 'percent'], [(float) $product->unit_price, (float) $product->discount, $product->discount_type]);
        $written = DB::table('product_price_changes')->get();
        $this->assertCount(1, $written);
        $this->assertSame([5.0, 4.25, 'api', 'admin'], [(float) $written[0]->previous_price, (float) $written[0]->new_price, $written[0]->source, $written[0]->actor_type]);
        $this->assertSame(5.0, (float) DB::table('order_details')->where('order_id', self::ORDER)->value('price'), 'an order that was placed keeps its price');
    }

    public function test_the_same_price_sent_twice_is_one_change(): void
    {
        $this->setPrice()->assertOk();
        $this->setPrice()->assertOk()->assertJsonPath('data.price', '4.250');

        $this->assertSame(1, DB::table('product_price_changes')->count());
    }

    public function test_a_price_somebody_changed_meanwhile_is_not_written_over(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['unit_price' => 6]);

        $this->setPrice()->assertStatus(409)->assertJsonPath('errors.0.code', 'product_price_changed')->assertJsonPath('errors.0.current.price', '6.000');

        $this->assertSame(6.0, (float) DB::table('products')->where('id', self::OWN_PRODUCT)->value('unit_price'));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function pricesThePanelRefuses(): array
    {
        return [
            'nothing' => [['price' => '0', 'discount' => '0', 'discount_type' => 'flat'], PlatformProductFigures::PRICE_IS_ZERO],
            'a discount of all of it' => [['price' => '4', 'discount' => '4', 'discount_type' => 'flat'], PlatformProductFigures::DISCOUNT_TAKES_THE_PRICE],
            'a hundred per cent' => [['price' => '4', 'discount' => '100', 'discount_type' => 'percent'], PlatformProductFigures::DISCOUNT_TAKES_THE_PRICE],
        ];
    }

    /** @param array<string, mixed> $price */
    #[DataProvider('pricesThePanelRefuses')]
    public function test_a_price_the_panel_refuses_is_refused(array $price, string $reason): void
    {
        $this->setPrice(price: $price)->assertStatus(409)->assertJsonPath('errors.0.reason', $reason);

        $this->assertSame(5.0, (float) DB::table('products')->where('id', self::OWN_PRODUCT)->value('unit_price'));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function amountsNobodyConfirmed(): array
    {
        return [
            'more decimals than the money has' => [['price' => '4.2505'], 'price'],
            'less than nothing' => [['price' => '-4'], 'price'],
            'a word' => [['price' => 'four'], 'price'],
            'nothing sent' => [['price' => null], 'price'],
            'no figure that was seen' => [['seen' => null], 'seen.discount_type'],
            'a kind of discount there is not' => [['discount_type' => 'gift'], 'discount_type'],
        ];
    }

    /** @param array<string, mixed> $sent */
    #[DataProvider('amountsNobodyConfirmed')]
    public function test_an_amount_that_is_not_one_is_refused_and_never_rounded(array $sent, string $field): void
    {
        $this->setPrice(price: $sent)->assertStatus(422)->assertJsonPath('errors.0.field', $field);
    }

    public function test_each_variant_has_a_price_and_a_stock_of_its_own(): void
    {
        $this->giveVariants();
        $seen = ['variants' => [['key' => 'Small', 'price' => '5'], ['key' => 'Large', 'price' => '8']]] + $this->priceThatStands();

        $this->send(token: $this->token, path: self::PRICE, body: ['price' => '5', 'discount' => '0', 'discount_type' => 'flat', 'variants' => [['key' => 'Large', 'price' => '7.5']], 'seen' => $seen], market: null)->assertOk();
        $this->setStock(['variant' => 'Large', 'stock' => 9, 'seen' => 12])->assertOk()->assertJsonPath('data.stock', 17);

        $variation = json_decode((string) DB::table('products')->where('id', self::OWN_PRODUCT)->value('variation'), true);
        $this->assertEquals([['Small', 5, 8], ['Large', 7.5, 9]], array_map(static fn (array $entry): array => [$entry['type'], $entry['price'], $entry['qty']], $variation));
        $this->setStock(['stock' => 30, 'seen' => 17])->assertStatus(422)->assertJsonPath('errors.0.field', 'variant');
        $this->setStock(['variant' => 'Huge', 'stock' => 30, 'seen' => 17])->assertStatus(422)->assertJsonPath('errors.0.field', 'variant');
    }

    public function test_a_new_stock_is_a_movement_of_the_ledger(): void
    {
        $this->setStock()->assertOk()->assertJsonPath('data.stock', 15);

        $this->assertSame(15, (int) DB::table('products')->where('id', self::OWN_PRODUCT)->value('current_stock'));
        $movement = DB::table('stock_movements')->get();
        $this->assertCount(1, $movement);
        $this->assertSame(['adjustment', -5, 15, 'count_correction', 'admin'], [$movement[0]->type, (int) $movement[0]->qty_change, (int) $movement[0]->balance_after, $movement[0]->reason, $movement[0]->created_by_type]);

        $this->setStock()->assertOk();
        $this->assertSame(1, DB::table('stock_movements')->count(), 'the same stock sent twice moves it once');
    }

    public function test_a_stock_below_what_is_held_for_orders_is_refused_and_one_that_equals_it_is_not(): void
    {
        $this->setStock(['stock' => self::HELD - 1])->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformProductFigures::BELOW_WHAT_IS_HELD)->assertJsonPath('errors.0.held', self::HELD);
        $this->assertSame(self::STOCK, (int) DB::table('products')->where('id', self::OWN_PRODUCT)->value('current_stock'));

        $this->setStock(['stock' => self::HELD])->assertOk();
    }

    /** Units an order took of a variant that was renamed or taken away are still units somebody bought. */
    public function test_units_held_under_a_key_no_variant_has_any_more_hold_the_stock_up_as_well(): void
    {
        $this->giveVariants();
        $this->hold(product: self::OWN_PRODUCT, quantity: 5, variant: 'Medium');

        $refused = ['errors.0.reason' => PlatformProductFigures::BELOW_WHAT_IS_HELD, 'errors.0.held' => 1];
        $answer = $this->setStock(['variant' => 'Large', 'stock' => 0, 'seen' => 12])->assertStatus(409);
        foreach ($refused as $path => $value) {
            $answer->assertJsonPath($path, $value);
        }
        $this->setStock(['variant' => 'Large', 'stock' => 1, 'seen' => 12])->assertOk()->assertJsonPath('data.stock', 9)->assertJsonPath('data.held', 9);
        $this->setStock(['variant' => 'Small', 'stock' => 7, 'seen' => 8])->assertStatus(409)->assertJsonPath('errors.0.held', 8);
    }

    public function test_units_held_under_an_old_variant_hold_up_the_stock_of_a_product_that_has_none_any_more(): void
    {
        $this->hold(product: self::OWN_PRODUCT, quantity: 5, variant: 'Medium');

        $this->setStock(['stock' => self::HELD + 4])->assertStatus(409)->assertJsonPath('errors.0.held', self::HELD + 5);
        $this->setStock(['stock' => self::HELD + 5])->assertOk();
    }

    public function test_a_stock_whose_movement_cannot_be_written_down_does_not_change(): void
    {
        Schema::drop('stock_movements');

        $this->setStock()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformProductFigures::NOT_WRITTEN_DOWN);

        $this->assertSame(self::STOCK, (int) DB::table('products')->where('id', self::OWN_PRODUCT)->value('current_stock'));
    }

    public function test_the_trail_names_the_price_of_every_variant_that_changed_however_many_there_are(): void
    {
        $variants = array_map(static fn (int $number): array => ['type' => "Shade-number-{$number}-of-the-collection", 'price' => 5, 'sku' => "S{$number}", 'qty' => 1], range(1, 40));
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['variation' => json_encode($variants)]);
        $prices = static fn (string $price): array => array_map(static fn (array $variant): array => ['key' => $variant['type'], 'price' => $price], $variants);

        $this->setPrice(['variants' => $prices('6'), 'seen' => ['variants' => $prices('5')] + $this->priceThatStands()])->assertOk();

        $line = json_decode((string) DB::table('platform_admin_audit_logs')->where('action', 'own_products.price')->value('context'), true);
        $keys = array_column($variants, 'type');
        $this->assertEquals([array_fill_keys($keys, '5.000'), array_fill_keys($keys, '6.000')], [$line['before']['variants'], $line['after']['variants']]);
    }

    public function test_an_order_that_took_units_meanwhile_is_not_written_over(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['current_stock' => 18]);

        $this->setStock()->assertStatus(409)->assertJsonPath('errors.0.code', 'product_stock_changed')->assertJsonPath('errors.0.current.stock', 18);

        $this->assertSame([18, 0], [(int) DB::table('products')->where('id', self::OWN_PRODUCT)->value('current_stock'), DB::table('stock_movements')->count()]);
    }

    public function test_a_product_that_is_not_counted_has_no_stock_to_set(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['product_type' => 'digital']);

        $this->setStock()->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformProductFigures::NOT_COUNTED);
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function figures_of_others(): array
    {
        return ['the figures' => ['figures', []], 'the price' => ['price', ['price' => '1', 'discount' => '0', 'discount_type' => 'flat']], 'the stock' => ['stock', ['stock' => 1, 'seen' => 1, 'reason' => 'found']], 'the details' => ['details', ['minimum_order_qty' => 3]]];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('figures_of_others')]
    public function test_a_sellers_product_is_not_found(string $what, array $body): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['added_by' => 'seller', 'user_id' => 3]);
        $before = DB::table('products')->get()->toJson();

        $this->askFor(token: $this->token, what: $what, body: $body)->assertNotFound()->assertJsonPath('errors.0.code', 'product_not_found');
        $this->assertSame($before, DB::table('products')->get()->toJson());
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('figures_of_others')]
    public function test_a_product_of_a_market_the_grant_or_the_staff_scope_forbids_is_answered_like_one_that_is_not_there(string $what, array $body): void
    {
        $this->buildStaffCountryTable();
        $this->switchStaffScopes(on: true);
        $every = ['capabilities' => json_encode(PlatformAdminGrant::CAPABILITIES), 'level' => PlatformAdminGrant::LEVEL_DAILY_OPERATIONS];
        $before = DB::table('products')->get()->toJson();

        foreach (['the grant' => [['SA'], null], 'the staff scope' => [null, ['SA']]] as $narrowing => [$grant, $staff]) {
            $token = $this->mintToken($this->employeeWithGrant(grantCountries: $grant, staffCountries: $staff, grantOverrides: $every));
            foreach ([null, 'SA'] as $named) {
                $answer = $this->askFor(token: $token, what: $what, body: $body, market: $named);
                $this->assertSame([404, 'product_not_found'], [$answer->status(), $answer->json('errors.0.code')], $narrowing);
            }
        }

        $this->assertSame($before, DB::table('products')->get()->toJson());
        $unrestricted = $this->mintToken($this->employeeWithGrant(grantCountries: null, staffCountries: null, grantOverrides: $every));
        $this->assertNotSame(404, $this->askFor(token: $unrestricted, what: $what, body: $body)->status(), 'the market is what hid the product');
    }

    public function test_the_filing_of_a_product_changes_only_what_was_sent(): void
    {
        $this->details(['code' => 'ROSE701', 'unit' => 'kg'])->assertOk()->assertJsonPath('data.details', ['code' => 'ROSE701', 'category_id' => 5, 'unit' => 'kg', 'minimum_order_qty' => 1]);

        $this->details([])->assertStatus(422);
        $this->details(['unit' => 'a handful'])->assertStatus(422)->assertJsonPath('errors.0.code', 'invalid_body');
        $this->details(['category_id' => 404])->assertStatus(422);
        DB::table('products')->insert(['id' => 701, 'name' => 'Other', 'code' => 'TAKEN1', 'added_by' => 'admin', 'user_id' => 1, 'storefront_country' => self::MANAGED_MARKET]);
        $this->details(['code' => 'TAKEN1'])->assertStatus(422);
    }

    /** @param array<string, mixed> $body */
    private function askFor(string $token, string $what, array $body, ?string $market = null): TestResponse
    {
        $path = 'own-products/' . self::OWN_PRODUCT . "/{$what}";

        return $what === 'figures'
            ? $this->read(token: $token, path: $path, query: $market === null ? [] : ['market' => $market])
            : $this->send(token: $token, path: $path, body: $body + ['seen' => $this->priceThatStands()], market: $market);
    }

    /** @param array<string, mixed> $price */
    private function setPrice(array $price = []): TestResponse
    {
        return $this->send(token: $this->token, path: self::PRICE, body: $price + ['price' => '4.250', 'discount' => '10', 'discount_type' => 'percent', 'seen' => $this->priceThatStands()], market: null);
    }

    /** @param array<string, mixed> $stock */
    private function setStock(array $stock = []): TestResponse
    {
        return $this->send(token: $this->token, path: self::STOCK_PATH, body: $stock + ['stock' => 15, 'seen' => self::STOCK, 'reason' => 'count_correction'], market: null);
    }

    /** @param array<string, mixed> $details */
    private function details(array $details): TestResponse
    {
        return $this->send(token: $this->token, path: 'own-products/' . self::OWN_PRODUCT . '/details', body: $details, market: null);
    }

    /** @return array<string, mixed> */
    private function figures(): array
    {
        return $this->read(token: $this->token, path: 'own-products/' . self::OWN_PRODUCT . '/figures', query: [])->assertOk()->json('data');
    }

    private function giveVariants(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['variation' => json_encode([
            ['type' => 'Small', 'price' => 5, 'sku' => 'S', 'qty' => 8],
            ['type' => 'Large', 'price' => 8, 'sku' => 'L', 'qty' => 12],
        ])]);
    }
}
