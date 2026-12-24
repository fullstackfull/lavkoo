<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\Catalog\ProductCodeScope;
use App\Services\PlatformAdmin\PlatformAlertService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\SeedsPlatformHealthData;
use Tests\Support\SeedsPlatformMarketData;
use Tests\Support\SeedsWebhookFailures;

/**
 * l:231: "Alerts for payment, webhook, integration, oversell and approval events, and a deep link to the entity (order, product, seller)."
 *
 * One test per kind of alert. Each raises the condition with real rows, beside rows that are near it and are not it, reads the alert, asks `alerts/{id}`
 * what is behind it and follows every link: the alert's own, which opens a list under the alert's condition, and each entity's, which opens that list
 * narrowed to the one row. What all of them hold must be exactly what was counted. An alert of a thing that is in no list of this API keeps the
 * market's link, and says so by its kind.
 *
 * The second half is who may be told: an id is given to a grant of that market that holds the entity's own capability, and to nobody else.
 */
class AnAlertLeadsToWhatItCountedTest extends PlatformAdminTestCase
{
    use BuildsStorefrontLegalDocuments;
    use SeedsPlatformHealthData;
    use SeedsPlatformMarketData;
    use SeedsWebhookFailures;

    /** Orders of {@see SeedsPlatformHealthData::makeOrdersWithMarkets}: 901 to 903 record Saudi Arabia, 904 records Kuwait. */
    private const SAUDI_ORDER = 901;

    private const KUWAITI_ORDER = 904;

    /** The column that names an entity in the list of its kind. */
    private const ID_IN_THE_LIST = ['orders' => 'id', 'products' => 'id', 'sellers' => 'seller_id'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-17 12:00:00');
        config(['gcc.platform_admin.alerts.zero_stock_warning_count' => 1, 'gcc.platform_admin.alerts.pending_age_hours' => 24]);
        $this->createPaymentRequestsTable();
        $this->createSalesChannelTables();
        $this->makeOrdersWithMarkets();
        // Those five orders are there to record a market; the ones an alert waits for are placed by the test that asks about them.
        DB::table('orders')->update(['order_status' => 'delivered']);
    }

    public function test_the_legal_documents_of_a_market_are_about_the_market_itself(): void
    {
        $this->buildStorefrontLegalDocumentsTable();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);

        $this->assertAlertLeadsTo(code: 'legal_not_ready', market: 'KW', count: 1, behind: ['market' => [null]]);
    }

    public function test_the_products_that_are_out_of_stock(): void
    {
        $this->product(id: 1, country: 'KW', stock: 0);
        $this->product(id: 2, country: 'KW', stock: -1);
        $this->product(id: 3, country: 'KW', stock: 1);
        $this->product(id: 4, country: 'KW', stock: 0, status: 0);
        $this->product(id: 5, country: 'KW', stock: 0, type: 'digital');
        $this->product(id: 6, country: 'SA', stock: 0);

        $this->assertAlertLeadsTo(code: 'stock_zero', market: 'KW', count: 2, behind: ['product' => [1, 2]]);
    }

    public function test_the_products_that_were_sold_below_zero(): void
    {
        $this->product(id: 1, country: 'KW', stock: 0);
        $this->product(id: 2, country: 'KW', stock: -1);
        $this->product(id: 3, country: 'KW', stock: -4);
        $this->product(id: 4, country: 'SA', stock: -2);

        $this->assertAlertLeadsTo(code: 'stock_oversold', market: 'KW', count: 2, behind: ['product' => [2, 3]]);
    }

    public function test_the_orders_that_have_been_pending_too_long(): void
    {
        $this->product(id: 1, country: 'KW', stock: 9);
        $this->product(id: 2, country: 'SA', stock: 9);

        $this->order(id: 11, status: 'pending', at: '2026-11-14 10:00:00', products: [1]);
        $this->order(id: 12, status: 'pending', at: '2026-11-16 11:59:59', products: [1]);
        $this->order(id: 13, status: 'pending', at: '2026-11-16 12:00:01', products: [1]);
        $this->order(id: 14, status: 'confirmed', at: '2026-11-14 10:00:00', products: [1]);
        $this->order(id: 15, status: 'pending', at: '2026-11-14 10:00:00', products: [2]);
        $this->order(id: 16, status: 'pending', at: '2026-11-14 10:00:00', products: [1, 2]);
        $this->order(id: 17, status: 'pending', at: '2026-07-01 10:00:00', products: [1]);

        $this->assertAlertLeadsTo(code: 'orders_pending_too_long', market: 'KW', count: 2, behind: ['order' => [11, 12]]);
    }

    /**
     * The payment of what an edited order still owes is for an order that stands, so it leads to that order. A checkout's order is made when its money
     * arrives, so a checkout nobody finished is of the market and of nothing else.
     */
    public function test_the_payments_that_were_started_and_never_confirmed(): void
    {
        $this->startedPaymentOfAnEditedOrder(id: 'due-1', orderId: self::KUWAITI_ORDER);
        $this->startedPaymentOfAnEditedOrder(id: 'due-2', orderId: self::KUWAITI_ORDER, at: now()->subDay());
        $this->startedPaymentOfAnEditedOrder(id: 'due-just-now', orderId: self::KUWAITI_ORDER, at: now()->subMinute());
        $this->startedPaymentOfAnEditedOrder(id: 'due-paid', orderId: self::SAUDI_ORDER, paid: true);
        $this->startedPayment(id: 'checkout-kw', attribute: 'order', about: ['storefront' => 'KW'], at: now()->subHours(2));
        $this->startedPayment(id: 'checkout-sa', attribute: 'order', about: ['storefront' => 'SA'], at: now()->subHours(2));

        $this->assertAlertLeadsTo(code: 'payments_stuck', market: 'KW', count: 3, behind: ['order' => [self::KUWAITI_ORDER], 'market' => [null]]);
        $this->assertAlertLeadsTo(code: 'payments_stuck', market: 'SA', count: 1, behind: ['market' => [null]]);
    }

    public function test_the_costs_nobody_settled_keep_the_market(): void
    {
        $this->makeChannelAccounts();
        $this->giveReconciliations();

        $this->assertAlertLeadsTo(code: 'payments_unreconciled', market: 'SA', count: 2, behind: ['market' => [null]]);
    }

    public function test_the_failing_resources_of_a_sales_channel_keep_the_market(): void
    {
        $this->makeChannelAccounts();

        $this->assertAlertLeadsTo(code: 'channels_failing', market: 'SA', count: 1, behind: ['market' => [null]]);
    }

    public function test_the_failing_capabilities_of_a_carrier_keep_the_market(): void
    {
        config([ProductCodeScope::FLAG => true]);
        DB::table('provider_sync_states')->insert(['provider' => 'torod_point', 'capability' => 'orders', 'last_success_at' => null, 'last_failure_at' => now()]);

        $this->assertAlertLeadsTo(code: 'carriers_failing', market: 'SA', count: 1, behind: ['market' => [null]]);
    }

    public function test_the_entries_the_books_stopped_on_keep_the_market(): void
    {
        $this->makeChannelAccounts();
        $this->givePostings();

        $this->assertAlertLeadsTo(code: 'books_need_a_person', market: 'KW', count: 1, behind: ['market' => [null]]);
    }

    /** Two issues of one shop are one shop: the alert counts what is wrong and leads to who it is wrong with. */
    public function test_the_shops_with_an_issue_left_open(): void
    {
        $this->giveSellerIssues();

        $this->assertAlertLeadsTo(code: 'shop_issues_open', market: 'SA', count: 2, behind: ['seller' => [self::SAUDI_SHOP]]);
    }

    public function test_the_shops_waiting_for_an_approval(): void
    {
        $this->giveApprovalRequests();

        $this->assertAlertLeadsTo(code: 'approvals_pending', market: 'SA', count: 1, behind: ['seller' => [self::SAUDI_SHOP]]);
    }

    /** A courier's event leads to its order, a shop's to the shop, and the payment of a checkout that has no order yet to the market. */
    public function test_the_webhook_events_that_came_to_nothing(): void
    {
        $this->giveKuwaitThreeFailedWebhooks();

        $this->assertAlertLeadsTo(
            code: 'webhooks_failing',
            market: 'KW',
            count: 3,
            behind: ['order' => [self::KUWAITI_ORDER], 'seller' => [self::KUWAITI_SHOP], 'market' => [null]],
        );
        $this->assertNull($this->alertOf(code: 'webhooks_failing', market: 'SA'), 'nothing came to nothing in Saudi Arabia');
    }

    /** Every kind of alert the service can raise is followed above: one that is added has to say where it leads. */
    public function test_every_kind_of_alert_has_a_test_of_where_it_leads(): void
    {
        $followed = Str::matchAll("/assertAlertLeadsTo\(\s*code: '([a-z_]+)'/", (string) file_get_contents(__FILE__))->unique()->values()->all();

        $this->assertEqualsCanonicalizing(
            ['legal_not_ready', 'stock_zero', 'stock_oversold', 'orders_pending_too_long', ...app(PlatformAlertService::class)->healthSignalCodes()],
            $followed,
        );
    }

    /** The list says which KIND of thing is behind an alert, and the id of none: that is for the answer that asks for the capability. */
    public function test_the_list_of_alerts_names_a_kind_and_no_id(): void
    {
        $this->giveKuwaitThreeFailedWebhooks();
        $this->giveSellerIssues();

        foreach ($this->read('alerts')->json('data') as $alert) {
            foreach ($alert['leads_to'] as $way) {
                $this->assertSame(['kind', 'link'], array_keys($way));
                $this->assertStringNotContainsString('id=', $way['link']);
            }
            $this->assertSame('markets/' . $alert['market'], $alert['deep_link'], 'a shell that reads only this one opens the market, as it always has');
        }
    }

    public function test_what_is_behind_an_alert_is_a_kind_an_id_a_market_and_a_link_and_nothing_of_a_person(): void
    {
        DB::table('sellers')->insert(['id' => self::KUWAITI_SHOP, 'f_name' => 'Noura', 'email' => 'noura@example.test', 'status' => 'approved']);
        DB::table('shops')->insert(['seller_id' => self::KUWAITI_SHOP, 'author_type' => 'seller', 'name' => 'Noura Beauty']);
        $this->giveKuwaitThreeFailedWebhooks();

        $answer = $this->behind($this->alertOf(code: 'webhooks_failing', market: 'KW')['id'])->assertOk();

        $this->assertSame(['alert_id', 'alert_code', 'market', 'severity', 'count', 'entities', 'generated_at'], array_keys($answer->json('data')));
        foreach ($answer->json('data.entities') as $entity) {
            $this->assertSame(['kind', 'id', 'market', 'link'], array_keys($entity));
        }
        foreach (['Noura', 'noura@example.test', 'Stock system', '203.0.113.10', 'TRD-' . self::KUWAITI_ORDER, 'checkout-kw'] as $ofSomebody) {
            $this->assertStringNotContainsString($ofSomebody, $answer->getContent());
        }
    }

    public function test_a_grant_of_another_market_is_told_no_id(): void
    {
        $this->product(id: 5551, country: 'KW', stock: -1);
        $alert = $this->alertOf(code: 'stock_oversold', market: 'KW');
        $saudi = $this->mintToken($this->platformAdminWithEveryCapability(['SA']));

        $this->assertNotTheirs($this->behind($alert['id'], $saudi), 'an operator of Saudi Arabia');
        $this->assertStringNotContainsString('5551', $this->read('alerts', $saudi)->getContent());
        $this->read($alert['leads_to'][0]['link'], $saudi)->assertForbidden()->assertJsonPath('errors.0.code', 'market_not_allowed');
    }

    public function test_an_id_nobody_has_and_an_alert_that_is_over_are_answered_as_another_markets_is(): void
    {
        $this->product(id: 5551, country: 'KW', stock: -1);
        $alert = $this->alertOf(code: 'stock_oversold', market: 'KW');
        $this->behind($alert['id'])->assertOk();

        DB::table('products')->where('id', 5551)->update(['current_stock' => 12]);

        $this->assertNotTheirs($this->behind($alert['id']), 'an alert whose cause is gone');
        $this->assertNotTheirs($this->behind('0000000000000000'), 'an id nobody has');
        $this->assertNotTheirs($this->behind('stock_oversold'), 'a word that is not an id');
    }

    public function test_a_health_alert_is_not_there_for_a_grant_without_health(): void
    {
        $this->giveSellerIssues();
        $alert = $this->alertOf(code: 'shop_issues_open', market: 'SA');

        $this->assertNotTheirs($this->behind($alert['id'], $this->tokenHolding(['alerts', PlatformAdminGrant::CAPABILITY_SELLERS])), 'a grant that is not shown the alert');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the alert, the market it is raised in and the capability its entities ask for */
    public static function capabilities(): array
    {
        return [
            'orders' => ['orders_pending_too_long', 'KW', PlatformAdminGrant::CAPABILITY_ORDERS],
            'products' => ['stock_oversold', 'KW', PlatformAdminGrant::CAPABILITY_PRODUCTS],
            'sellers' => ['shop_issues_open', 'SA', PlatformAdminGrant::CAPABILITY_SELLERS],
        ];
    }

    #[DataProvider('capabilities')]
    public function test_a_grant_without_the_entitys_own_capability_is_told_no_id(string $code, string $market, string $capability): void
    {
        $this->product(id: 5551, country: 'KW', stock: -1);
        $this->order(id: 7771, status: 'pending', at: '2026-11-14 10:00:00', products: [5551]);
        $this->giveSellerIssues();
        $alert = $this->alertOf(code: $code, market: $market);
        $everythingElse = $this->tokenHolding(array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [$capability])));

        $refused = $this->behind($alert['id'], $everythingElse);

        $refused->assertForbidden()->assertJsonPath('errors.0.code', 'capability_not_allowed');
        $this->assertSame($this->read($alert['leads_to'][0]['link'], $everythingElse)->assertForbidden()->json(), $refused->json(), 'the refusal is the one its list gives');
        foreach (['5551', '7771', (string) self::SAUDI_SHOP] as $id) {
            $this->assertStringNotContainsString($id, $refused->getContent());
        }
        $this->assertNotNull($this->alertOf(code: $code, market: $market, token: $everythingElse), 'the alert itself is still theirs to read');
    }

    public function test_an_alert_of_two_kinds_names_the_kind_the_grant_may_open_and_says_the_other_is_held_back(): void
    {
        $this->giveKuwaitThreeFailedWebhooks();
        $alert = $this->alertOf(code: 'webhooks_failing', market: 'KW');

        $answer = $this->behind($alert['id'], $this->tokenHolding(['alerts', PlatformAdminGrant::CAPABILITY_HEALTH, PlatformAdminGrant::CAPABILITY_SELLERS]))->assertOk();

        $this->assertSame([['seller', self::KUWAITI_SHOP], ['market', null]], $this->kindsAndIds($answer));
        $this->assertSame(['page' => 1, 'per_page' => 25, 'total' => 2, 'has_more' => false, 'withheld' => ['order']], $answer->json('meta'));
        $this->assertStringNotContainsString((string) self::KUWAITI_ORDER, $answer->getContent());

        $this->behind($alert['id'], $this->tokenHolding(['alerts', PlatformAdminGrant::CAPABILITY_HEALTH]))
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'capability_not_allowed');
    }

    public function test_the_pages_of_an_answer_hold_every_entity_once_whatever_kind_it_is(): void
    {
        $this->giveKuwaitThreeFailedWebhooks();
        $alert = $this->alertOf(code: 'webhooks_failing', market: 'KW');
        $seen = [];

        foreach ([1, 2, 3] as $page) {
            $answer = $this->read("alerts/{$alert['id']}?per_page=1&page={$page}")->assertOk();
            $this->assertSame(['page' => $page, 'per_page' => 1, 'total' => 3, 'has_more' => $page < 3, 'withheld' => []], $answer->json('meta'));
            $seen = [...$seen, ...$this->kindsAndIds($answer)];
        }

        $this->assertSame([['order', self::KUWAITI_ORDER], ['seller', self::KUWAITI_SHOP], ['market', null]], $seen);
        $this->assertSame([], $this->read("alerts/{$alert['id']}?per_page=1&page=4")->json('data.entities'), 'and the page after the last holds nothing');
        $this->assertSame(50, $this->read("alerts/{$alert['id']}?per_page=500")->json('meta.per_page'), 'a page is at most fifty');
    }

    /** More products than one page holds are read page by page, each once, and the pages end where the count does. */
    public function test_the_products_behind_an_alert_are_paged_to_the_number_it_counted(): void
    {
        for ($id = 101; $id <= 105; $id++) {
            $this->product(id: $id, country: 'KW', stock: -1);
        }
        $alert = $this->alertOf(code: 'stock_oversold', market: 'KW');
        $seen = [];

        foreach ([1, 2, 3] as $page) {
            $answer = $this->read("alerts/{$alert['id']}?per_page=2&page={$page}")->assertOk();
            $this->assertSame(5, $answer->json('meta.total'));
            $this->assertSame($page < 3, $answer->json('meta.has_more'));
            $seen = [...$seen, ...array_column($answer->json('data.entities'), 'id')];
        }

        $this->assertEqualsCanonicalizing([101, 102, 103, 104, 105], $seen);
    }

    public function test_opening_an_alert_is_one_line_of_the_trail_in_the_alerts_market(): void
    {
        $this->product(id: 5551, country: 'KW', stock: -1);
        $alert = $this->alertOf(code: 'stock_oversold', market: 'KW');
        $lines = DB::table('platform_admin_audit_logs')->count();

        $this->behind($alert['id'])->assertOk();

        $line = DB::table('platform_admin_audit_logs')->orderByDesc('id')->first();
        $this->assertSame($lines + 1, DB::table('platform_admin_audit_logs')->count());
        $this->assertSame(['alerts.entities', 'KW'], [$line->action, $line->market]);
        $this->assertSame($this->sortedByKey(['status' => 200, 'params' => ['id' => $alert['id']]]), $this->contextOf($line));
    }

    /** Three failures in Kuwait: one of an order, one of a shop and one of a checkout whose order was never made. */
    private function giveKuwaitThreeFailedWebhooks(): void
    {
        $this->buildWebhookWorld();
        $this->grantShopMarkets();

        $this->aCouriersEvent($this->aShipmentOf(self::KUWAITI_ORDER), courierConfirms: false);
        $this->anEventForAShop(shop: self::KUWAITI_SHOP);
        $this->aPaymentEvent(id: 'checkout-kw', about: ['storefront' => 'KW'], paid: '149.00');
    }

    /**
     * Reads the alert, asks what is behind it, and follows every link there is.
     *
     * @param array<string, list<int|null>> $behind the ids behind the alert, by the kind of thing they are, in the order of the kinds
     */
    private function assertAlertLeadsTo(string $code, string $market, int $count, array $behind): void
    {
        $alert = $this->alertOf(code: $code, market: $market);
        $this->assertNotNull($alert, "{$code} was raised in {$market}");
        $this->assertSame($count, $alert['count']);
        $this->assertSame(array_keys($behind), array_column($alert['leads_to'], 'kind'));

        $answer = $this->behind($alert['id'])->assertOk();
        $this->assertSame([$alert['id'], $code, $market, $alert['severity'], $count], array_values(array_slice($answer->json('data'), 0, 5)));
        $this->assertSame(count(array_merge(...array_values($behind))), $answer->json('meta.total'));

        $named = [];
        foreach ($answer->json('data.entities') as $entity) {
            $this->assertSame($market, $entity['market']);
            $named[$entity['kind']][] = $entity['id'];
            $this->assertSame([$entity['id']], $this->idsAt($entity['link'], $market), 'the link of one entity opens that one');
        }
        $this->assertSame(array_keys($behind), array_keys($named));

        foreach ($alert['leads_to'] as $way) {
            $this->assertEqualsCanonicalizing($behind[$way['kind']], $named[$way['kind']], "the {$way['kind']} rows behind {$code}");
            $this->assertSame($named[$way['kind']], $this->idsAt($way['link'], $market), 'the link of the alert opens what was counted, in the same order');
        }
    }

    /**
     * What a link opens: the ids of the rows of a list, or null for the market, which is a place this operator has in their list of markets.
     *
     * @return list<int|null>
     */
    private function idsAt(string $link, string $market): array
    {
        if ($link === "markets/{$market}") {
            $this->assertContains($market, array_column($this->read('markets')->assertOk()->json('data.markets'), 'code'));

            return [null];
        }

        $list = Str::before($link, '?');
        $answer = $this->read($link)->assertOk();
        $this->assertSame($market, $answer->json('data.market'));

        return array_column($answer->json("data.{$list}"), self::ID_IN_THE_LIST[$list]);
    }

    /** @return list<array{0: string, 1: ?int}> */
    private function kindsAndIds(TestResponse $answer): array
    {
        return array_map(static fn (array $entity): array => [$entity['kind'], $entity['id']], $answer->json('data.entities'));
    }

    private function assertNotTheirs(TestResponse $response, string $who): void
    {
        $this->assertSame(404, $response->getStatusCode(), $who);
        $response->assertExactJson($this->behind('an-id-nobody-has')->json());
        $response->assertJsonPath('errors.0.code', 'alert_not_found');
    }

    /** @return array<string, mixed>|null */
    private function alertOf(string $code, string $market, ?string $token = null): ?array
    {
        return collect($this->read('alerts?per_page=50', $token)->assertOk()->json('data'))->where('market', $market)->firstWhere('code', $code);
    }

    private function behind(string $alertId, ?string $token = null): TestResponse
    {
        return $this->read("alerts/{$alertId}", $token);
    }

    private function read(string $path, ?string $token = null): TestResponse
    {
        return $this->getJson(self::PREFIX . '/' . $path, $this->bearer($token ?? $this->tokenHolding(PlatformAdminGrant::CAPABILITIES)));
    }

    /** @param list<string> $capabilities */
    private function tokenHolding(array $capabilities): string
    {
        return $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode($capabilities)]));
    }
}
