<?php

namespace Tests\Feature\PlatformAdmin;

use App\Enums\PlatformAdmin\AlertCondition;
use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAlertService;
use App\Services\PlatformAdmin\PlatformMarketFigures;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SeedsPlatformHealthData;
use Tests\Support\SeedsPlatformMarketData;

/**
 * The lists an alert opens (l:231): `orders`, `products`, `inventory`, `sellers` and `returns` take the condition the alert was raised for, built from
 * the query that counted it, and one row's `id`.
 *
 * {@see AnAlertLeadsToWhatItCountedTest} follows each alert to its list. This one is about the lists themselves: what they refuse, what they say of how
 * they were narrowed, and that a list nobody narrowed is the list it was.
 */
class AListTakesTheConditionOfAnAlertTest extends PlatformAdminTestCase
{
    use SeedsPlatformHealthData;
    use SeedsPlatformMarketData;

    private ?string $owner = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    /** @return array<string, array{0: string, 1: list<string>}> each list with the conditions it is counted by */
    public static function lists(): array
    {
        return [
            'orders' => ['orders', ['pending_too_long', 'payment_stuck', 'webhook_failed']],
            'products' => ['products', ['zero_stock', 'oversold']],
            'inventory' => ['inventory', ['zero_stock', 'oversold']],
            'sellers' => ['sellers', ['open_issue', 'awaiting_approval', 'webhook_failed']],
            'returns' => ['returns', ['awaiting_approval']],
        ];
    }

    /** @param list<string> $conditions */
    #[DataProvider('lists')]
    public function test_a_list_takes_the_conditions_it_is_counted_by_and_refuses_every_other_word(string $list, array $conditions): void
    {
        foreach ($conditions as $condition) {
            $answer = $this->ask("{$list}?market=KW&condition={$condition}")->assertOk();
            $this->assertSame(['condition' => $condition, 'id' => null], array_slice($answer->json('meta'), -2, 2, true));
        }

        foreach (['zero', 'stock_zero', 'ZERO_STOCK', $list === 'returns' ? 'oversold' : 'awaiting_return'] as $unknown) {
            $this->ask("{$list}?market=KW&condition={$unknown}")
                ->assertUnprocessable()
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'condition')
                ->assertJsonPath('errors.0.allowed', $conditions);
        }
        $this->ask("{$list}?market=KW&condition[]=" . $conditions[0])->assertUnprocessable()->assertJsonPath('errors.0.field', 'condition');
    }

    #[DataProvider('lists')]
    public function test_a_list_takes_the_id_of_a_row_and_refuses_what_is_not_one(string $list): void
    {
        foreach (['0', '-1', 'abc', '1.5'] as $notAnId) {
            $this->ask("{$list}?market=KW&id={$notAnId}")->assertUnprocessable()->assertJsonPath('errors.0.code', 'invalid_field')->assertJsonPath('errors.0.field', 'id');
        }

        $this->assertSame(['condition' => null, 'id' => 424242], array_slice($this->ask("{$list}?market=KW&id=424242")->assertOk()->json('meta'), -2, 2, true));
    }

    /**
     * An id narrows a page of a market the caller may read, and the market is asked first: the id of another market's row is an empty page, as the id of
     * a row nobody has is, so neither answer says whether it exists.
     */
    public function test_the_id_of_another_markets_row_is_an_empty_page_as_an_id_nobody_has_is(): void
    {
        $this->assertSame([7], $this->idsIn('products?market=KW&id=7'));
        $this->assertSame([4], $this->idsIn('orders?market=KW&id=4'));
        $this->assertSame([], $this->idsIn('products?market=SA&id=7'));
        $this->assertSame([], $this->idsIn('orders?market=SA&id=4'));
        $this->assertSame($this->rowsOf('orders?market=SA&id=4'), $this->rowsOf('orders?market=SA&id=424242'));

        $this->assertSame([10], $this->idsIn('sellers?market=SA&id=10'));
        $this->assertSame([], $this->idsIn('sellers?market=KW&id=10'), 'the shop sells nothing in Kuwait');

        $saudiReturn = (int) DB::table('refund_requests')->where('product_id', 2)->value('id');
        $this->assertSame([$saudiReturn], $this->idsIn("returns?market=SA&id={$saudiReturn}"));
        $this->assertSame([], $this->idsIn("returns?market=KW&id={$saudiReturn}"));
    }

    public function test_an_id_that_is_not_under_the_condition_is_an_empty_page(): void
    {
        $this->assertSame([7], $this->idsIn('products?market=KW&condition=zero_stock&id=7'));
        $this->assertSame([], $this->idsIn('products?market=KW&condition=zero_stock&id=9'), 'four are left of it');
        $this->assertSame([4], $this->idsIn('orders?market=KW&condition=pending_too_long&id=4'));
        $this->assertSame([], $this->idsIn('orders?market=KW&condition=pending_too_long&id=5'), 'that one was delivered');
    }

    /** A page nobody narrowed is the page it was: the same rows, with the two members that say it was not narrowed. */
    public function test_a_list_that_is_not_narrowed_holds_what_it_held(): void
    {
        $this->assertSame([9, 8, 7], collect($this->rowsOf('products?market=KW'))->pluck('id')->sortDesc()->values()->all());
        $this->assertSame([4, 5, 6], $this->idsIn('orders?market=KW'), 'newest first, whatever their status');
        $this->assertSame([4, 5, 6], $this->idsIn('orders?market=KW&condition=&id='), 'a field with nothing in it is a field that was not sent, as everywhere in this API');
        $this->assertSame(['condition' => null, 'id' => null], array_slice($this->ask('orders?market=KW')->json('meta'), -2, 2, true));
    }

    /**
     * An operator looks at stock in two places, and an alert of it is the same products in both. Inventory lists what is promised or divided, and an
     * installation that promises nothing still has the products that ran out.
     */
    public function test_the_inventory_under_a_stock_condition_holds_the_products_the_alert_counted(): void
    {
        DB::table('products')->where('id', 8)->update(['current_stock' => -3]);

        $this->assertSame([7, 8], collect($this->rowsOf('products?market=KW&condition=zero_stock'))->pluck('id')->sort()->values()->all());
        $this->assertSame([7, 8], array_column($this->rowsOf('inventory?market=KW&condition=zero_stock'), 'product_id'));
        $this->assertSame([[8, -3]], array_map(static fn (array $row): array => [$row['product_id'], $row['stock']], $this->rowsOf('inventory?market=KW&condition=oversold')));
        $this->assertSame([], $this->rowsOf('inventory?market=KW'), 'nothing is promised or divided here');
    }

    /** The returns awaiting a decision are the ones the overview counts beside the market, over the days that were asked for. */
    public function test_the_returns_awaiting_a_decision_are_the_ones_the_overview_counts(): void
    {
        foreach (['SA' => 1, 'KW' => 1, 'AE' => 0] as $market => $pending) {
            $overview = collect($this->ask("overview?market={$market}")->assertOk()->json('data.markets'))->firstWhere('market', $market);
            $awaiting = $this->rowsOf("returns?market={$market}&condition=awaiting_approval");

            $this->assertSame($pending, $overview['returns']['pending']);
            $this->assertCount($pending, $awaiting);
            $this->assertSame($pending === 0 ? [] : ['pending'], array_values(array_unique(array_column($awaiting, 'status'))));
        }
    }

    /**
     * The orders under a condition are read over the days their alert was counted over, which the answer gives back. A window or a company beside it is
     * refused rather than ignored: a page answered over other days than the request names would be read as the orders of those days.
     */
    public function test_a_condition_of_the_orders_brings_its_own_days_and_refuses_others_beside_it(): void
    {
        $waiting = $this->ask('orders?market=KW&condition=pending_too_long')->assertOk();
        $this->assertSame(['2026-08-18', '2026-11-17', 92], $this->daysOf($waiting), 'the backlog is read over every day the API may read');
        $this->assertSame(PlatformMarketFigures::ORDER_ATTRIBUTION, $waiting->json('data.attribution'));

        $stuck = $this->ask('orders?market=KW&condition=payment_stuck')->assertOk();
        $this->assertSame(['2026-10-19', '2026-11-17', 30], $this->daysOf($stuck), 'the health alerts are counted over the last thirty');
        $this->assertSame(PlatformMarketFigures::RECORDED_ORDER_ATTRIBUTION, $stuck->json('data.attribution'));

        foreach (['from' => '2026-11-01', 'to' => '2026-11-17', 'legal_entity' => '1'] as $field => $value) {
            $this->ask("orders?market=KW&condition=pending_too_long&{$field}={$value}")
                ->assertUnprocessable()
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', $field);
        }
    }

    /** An order is found by the market it records and by nothing else, so an installation whose orders record none names no order here. */
    public function test_without_a_market_on_the_orders_no_order_is_named_by_a_payment_or_a_webhook(): void
    {
        $this->createPaymentRequestsTable();
        $this->startedPaymentOfAnEditedOrder(id: 'due-1', orderId: 4);

        $this->assertSame([], $this->rowsOf('orders?market=KW&condition=payment_stuck'));

        $this->makeOrdersWithMarkets();
        DB::table('orders')->where('id', 4)->update(['storefront_country' => 'KW']);
        $this->app->forgetScopedInstances();
        $this->assertSame([4], $this->idsIn('orders?market=KW&condition=payment_stuck'));
    }

    /**
     * A shop with an issue left open is a shop of the market it is granted, whether or not it sells anything there now: that is the market its alert was
     * raised in, and the answer says that this is how it was put there.
     */
    public function test_the_shops_under_a_condition_are_the_shops_of_the_market_even_when_they_sell_nothing_in_it(): void
    {
        DB::table('sellers')->insert(['id' => self::SAUDI_SHOP, 'f_name' => 'Riyadh', 'status' => 'approved', 'stock_limit' => 0]);
        DB::table('shops')->insert(['id' => 90, 'seller_id' => self::SAUDI_SHOP, 'author_type' => 'seller', 'name' => 'Riyadh Beauty']);
        $this->product(id: 60, country: 'SA', stock: 4, sellerId: self::SAUDI_SHOP);
        $this->giveSellerIssues();

        $answer = $this->ask('sellers?market=SA&condition=open_issue')->assertOk();
        $this->assertSame(
            [['seller_id' => self::SAUDI_SHOP, 'shop_id' => 90, 'shop_name' => 'Riyadh Beauty', 'status' => 'approved', 'live_products' => 1]],
            $answer->json('data.sellers'),
        );
        $this->assertSame(PlatformMarketFigures::SHOP_ATTRIBUTION, $answer->json('data.attribution'));

        $this->assertSame(
            [['seller_id' => self::KUWAITI_SHOP, 'shop_id' => null, 'shop_name' => null, 'status' => null, 'live_products' => 0]],
            $this->rowsOf('sellers?market=KW&condition=open_issue'),
            'an account that is gone is still behind the figure, with nothing left to say of it',
        );
    }

    public function test_a_page_under_a_condition_holds_each_row_once(): void
    {
        for ($id = 201; $id <= 205; $id++) {
            $this->order(id: $id, status: 'pending', at: '2026-11-10 10:00:00', products: [7]);
        }

        $first = $this->ask('orders?market=KW&condition=pending_too_long&per_page=4')->assertOk();
        $second = $this->ask('orders?market=KW&condition=pending_too_long&per_page=4&page=2')->assertOk();

        $this->assertSame([true, false], [$first->json('meta.has_more'), $second->json('meta.has_more')]);
        $this->assertSame([4, 205, 204, 203, 202, 201], array_column([...$first->json('data.orders'), ...$second->json('data.orders')], 'id'));
    }

    public function test_the_condition_is_on_the_line_of_the_trail(): void
    {
        $this->ask('products?market=KW&condition=oversold&id=8')->assertOk();

        $line = DB::table('platform_admin_audit_logs')->orderByDesc('id')->first();
        $this->assertSame(['products.view', 'KW'], [$line->action, $line->market]);
        $this->assertSame($this->sortedByKey(['status' => 200, 'params' => ['id' => '8', 'market' => 'KW', 'condition' => 'oversold']]), $this->contextOf($line));
    }

    public function test_a_condition_opens_nothing_the_list_refuses(): void
    {
        $saudi = $this->mintToken($this->platformAdminWithEveryCapability(['SA']));
        $alertsOnly = $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode(['alerts', PlatformAdminGrant::CAPABILITY_HEALTH])]));

        foreach (self::lists() as [$list, $conditions]) {
            $this->ask("{$list}?market=KW&condition={$conditions[0]}", $saudi)->assertForbidden()->assertJsonPath('errors.0.code', 'market_not_allowed');
            $this->ask("{$list}?market=KW&condition={$conditions[0]}", $alertsOnly)->assertForbidden()->assertJsonPath('errors.0.code', 'capability_not_allowed');
            $this->ask("{$list}?market=all&condition={$conditions[0]}")->assertUnprocessable()->assertJsonPath('errors.0.code', 'one_market_only');
        }
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: list<string>}> each list with its conditions of an alert raised from the health of a market, and with its others */
    public static function conditionsByWhatTheyAreCountedFrom(): array
    {
        return [
            'orders' => ['orders', ['payment_stuck', 'webhook_failed'], ['pending_too_long']],
            'products' => ['products', [], ['zero_stock', 'oversold']],
            'inventory' => ['inventory', [], ['zero_stock', 'oversold']],
            'sellers' => ['sellers', ['open_issue', 'awaiting_approval', 'webhook_failed'], []],
            'returns' => ['returns', [], ['awaiting_approval']],
        ];
    }

    /**
     * The list of alerts, one alert's entities and the phones all withhold the health alerts from a grant without `health`. The rows behind one would say
     * that it stands and how much it counts, so the lists withhold them as well, for one row as for the whole page, and read nothing to say so.
     *
     * @param list<string> $ofHealth
     * @param list<string> $ofNoHealth
     */
    #[DataProvider('conditionsByWhatTheyAreCountedFrom')]
    public function test_a_condition_of_a_health_alert_is_closed_to_a_grant_without_health(string $list, array $ofHealth, array $ofNoHealth): void
    {
        $this->buildHealthWorld();
        $everythingButHealth = array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [PlatformAdminGrant::CAPABILITY_HEALTH]));
        $without = $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode($everythingButHealth)]));
        $with = $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode([$list, PlatformAdminGrant::CAPABILITY_HEALTH])]));

        $this->assertSame(array_column(self::lists(), 1, 0)[$list], $this->inTheOrderOfTheList($list, [...$ofHealth, ...$ofNoHealth]), 'every condition the list takes is on one side or the other');

        foreach ($ofHealth as $condition) {
            foreach (['', '&id=1', '&id=424242'] as $row) {
                $this->ask("{$list}?market=SA&condition={$condition}{$row}", $without)
                    ->assertForbidden()
                    ->assertJsonPath('errors.0.code', 'capability_not_allowed')
                    ->assertJsonPath('errors.0.capability', PlatformAdminGrant::CAPABILITY_HEALTH)
                    ->assertJsonMissingPath('data');
            }
            $this->ask("{$list}?market=SA&condition={$condition}", $with)->assertOk();
        }

        foreach ($ofNoHealth as $condition) {
            $this->ask("{$list}?market=SA&condition={$condition}", $without)->assertOk();
        }
        $this->ask("{$list}?market=SA", $without)->assertOk();
    }

    /** Which conditions are a health alert's is read from the signals that raise them, so a signal that is given a list of rows closes that list with it. */
    public function test_every_list_a_health_alert_leads_to_is_one_of_the_closed_ones(): void
    {
        $closed = [];
        foreach (self::lists() as [$list, $conditions]) {
            foreach ($conditions as $condition) {
                if (PlatformAlertService::isCountedFromTheHealth(list: $list, condition: AlertCondition::from($condition))) {
                    $closed[$list][] = $condition;
                }
            }
        }

        $this->assertSame(array_filter(array_column(self::conditionsByWhatTheyAreCountedFrom(), 1, 0)), $closed);
    }

    /**
     * @param list<string> $conditions
     *
     * @return list<string>
     */
    private function inTheOrderOfTheList(string $list, array $conditions): array
    {
        return array_values(array_intersect(array_column(AlertCondition::ofList(list: $list), 'value'), $conditions));
    }

    /** @return array{0: string, 1: string, 2: int} */
    private function daysOf(TestResponse $answer): array
    {
        return [$answer->json('data.window.from'), $answer->json('data.window.to'), $answer->json('data.window.days')];
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(string $path): array
    {
        $list = strtok($path, '?');

        return $this->ask($path)->assertOk()->json('data.' . ($list === 'inventory' ? 'products' : $list));
    }

    /** @return list<int> */
    private function idsIn(string $path): array
    {
        return array_column($this->rowsOf($path), str_starts_with($path, 'sellers') ? 'seller_id' : 'id');
    }

    private function ask(string $path, ?string $token = null): TestResponse
    {
        return $this->getJson(self::PREFIX . '/' . $path, $this->bearer($token ?? $this->owner ??= $this->mintToken($this->platformAdminWithEveryCapability())));
    }
}
