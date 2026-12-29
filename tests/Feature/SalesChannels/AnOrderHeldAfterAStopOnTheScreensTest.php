<?php

namespace Tests\Feature\SalesChannels;

use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\ChannelAttentionReview;
use App\Models\ExternalOrderMapping;
use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStorefrontDecisionTables;

/**
 * Where a person meets a marketplace order whose buyer ordered after our market had stopped (I2-09): the list of what needs a person, with the
 * market, the time of the stop and the time the buyer ordered, and the one button that lets it through; and the page of the order, which says why
 * it is not dispatched. The rule itself is {@see AnOrderPlacedAfterTheStopWaitsForAPersonTest}'s.
 */
class AnOrderHeldAfterAStopOnTheScreensTest extends AdminSalesChannelsTestCase
{
    use BuildsStorefrontDecisionTables;

    private const STOPPED_AT = '2026-11-20 09:00:00';

    private const BOUGHT_AT = '2026-11-20 14:30:00';

    private const WHY = 'The goods are here and the company may finish this one';

    /** Holds the sales-channel module and is no master administrator. */
    private const WITH_THE_MODULE = 4;

    /** Holds `operational_costs` only. */
    private const WITHOUT_THE_MODULE = 5;

    private SalesChannelAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: StorefrontLifecycle::settingName(country: ''));
        config([
            'gcc.storefronts.enabled' => true,
            OrderPlacedAfterTheStop::SETTING => OrderPlacedAfterTheStop::HELD_FOR_A_PERSON,
            'sales_channels.managed_dispatch_enabled' => true,
            'sales_channels.buyer_data_transfer_enabled' => true,
        ]);

        $account = $this->trendyolAccount();
        $account->forceFill([
            'settings' => ['shipment_creation' => 'app'] + (array) $account->settings,
            'capability_approvals' => ['buyer_data_transfer' => ['by' => 1, 'reason' => 'owner approved']] + (array) $account->capability_approvals,
        ])->save();
        $this->account = $account->fresh();

        $this->travelTo(CarbonImmutable::parse(self::STOPPED_AT));
        app(StorefrontLifecycle::class)
            ->pause(country: 'SA', mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the operations team', reason: 'Decision of the meeting');
        $this->travelTo(CarbonImmutable::parse(self::BOUGHT_AT)->addMinutes(5));

        $this->actingAs(Admin::findOrFail(self::WITH_THE_MODULE), 'admin');
    }

    /** Who may let an order through is one of the things under test, so the check of the module stays on. */
    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    public function test_the_list_shows_the_order_with_its_market_the_stop_and_the_buyers_time_and_the_one_thing_to_do_about_it(): void
    {
        $order = $this->anOrderPlacedAfterTheStop();

        $page = $this->get(route('admin.sales-channels.attention'))->assertOk();

        foreach ([
            translate('attention_source_orders_after_a_stop'),
            $order->external_order_id,
            translate('attention_fact_market') . '</dt><dd>' . StorefrontChoice::nameOf(country: 'SA'),
            translate('attention_fact_stopped_since') . '</dt><dd>20 November 2026, 09:00',
            translate('attention_fact_ordered_at') . '</dt><dd>20 November 2026, 14:30',
            translate('attention_why_orders_after_a_stop'),
            translate('let_this_order_through'),
            $this->action($order, 'release'),
        ] as $shown) {
            $page->assertSee($shown, false);
        }
        foreach (['review', 'put_back'] as $other) {
            $page->assertDontSee($this->action($order, $other), false);
        }
    }

    public function test_a_time_nobody_recorded_is_said_to_be_unknown(): void
    {
        DB::table('business_settings')->where('type', StorefrontLifecycle::settingName(country: 'SA'))
            ->update(['value' => json_encode(['state' => StorefrontLifecycle::PAUSED, 'mode' => StorefrontLifecycle::BROWSE_ONLY])]);
        clearWebConfigCacheKeys();
        $this->anOrderPlacedAfterTheStop(['purchased_at' => null]);

        $page = $this->get(route('admin.sales-channels.attention'))->assertOk();

        $page->assertSee(translate('attention_fact_stopped_since') . '</dt><dd>' . translate('not_recorded'), false);
        $page->assertSee(translate('attention_fact_ordered_at') . '</dt><dd>' . translate('not_recorded'), false);
    }

    public function test_a_person_who_may_dispatch_lets_the_order_through_and_says_why(): void
    {
        $order = $this->anOrderPlacedAfterTheStop();

        $this->post($this->action($order, 'release'), ['note' => self::WHY])
            ->assertRedirect(route('admin.sales-channels.attention', ['source' => OrderPlacedAfterTheStop::ATTENTION_SOURCE]));

        $this->assertToastContains(translate('attention_recorded'));
        $review = ChannelAttentionReview::sole();
        $this->assertSame([self::WITH_THE_MODULE, self::WHY, $order->id], [(int) $review->reviewed_by, $review->note, (int) $review->source_row_id]);
        $this->get(route('admin.sales-channels.attention'))->assertOk()->assertDontSee($order->external_order_id, false);
        $this->assertSame([], Http::recorded()->all(), 'letting an order through asks nobody anything');
        $this->assertNull($order->refresh()->order_id, 'and makes no order: the dispatcher does that');
    }

    public function test_without_a_reason_the_order_stays_where_it_is(): void
    {
        $order = $this->anOrderPlacedAfterTheStop();

        $this->post($this->action($order, 'release'), ['note' => '   ']);

        $this->assertToastContains(translate('attention_a_release_needs_a_reason'));
        $this->assertSame(0, ChannelAttentionReview::count());
        $this->get(route('admin.sales-channels.attention'))->assertOk()->assertSee($order->external_order_id, false);
    }

    public function test_an_administrator_without_the_module_lets_nothing_through(): void
    {
        $order = $this->anOrderPlacedAfterTheStop();
        $this->actingAs(Admin::findOrFail(self::WITHOUT_THE_MODULE), 'admin');

        $this->post($this->action($order, 'release'), ['note' => self::WHY])->assertRedirect();

        $this->assertSame(0, ChannelAttentionReview::count());
    }

    public function test_the_page_of_the_order_says_that_a_person_has_to_decide_and_offers_no_dispatch_until_one_has(): void
    {
        $order = $this->anOrderPlacedAfterTheStop();
        $this->routingDecision($order, [
            'action' => 'route_to_provider', 'execution_mode' => 'managed', 'provider' => 'torod_point', 'reason_code' => 'rule_route_to_provider',
        ]);
        $why = e(translate('dispatch_reason_placed_after_the_market_stopped'));
        $page = fn (): string => $this->get(route('admin.sales-channels.orders.show', $order))->assertOk()->getContent();

        $this->assertStringContainsString($why, $page());
        $this->assertStringNotContainsString(route('admin.sales-channels.orders.dispatch', $order), $page());

        $this->post($this->action($order, 'release'), ['note' => self::WHY]);

        $this->assertStringNotContainsString($why, $page());
    }

    public function test_where_a_release_could_not_be_recorded_the_list_says_so_instead_of_offering_it(): void
    {
        $order = $this->anOrderPlacedAfterTheStop();
        Schema::drop('channel_attention_reviews');

        $this->get(route('admin.sales-channels.attention'))->assertOk()
            ->assertSee($order->external_order_id, false)
            ->assertSee(translate('attention_reviews_table_not_migrated'), false)
            ->assertDontSee($this->action($order, 'release'), false);
    }

    public function test_as_the_setting_ships_the_list_does_not_know_these_orders(): void
    {
        config([OrderPlacedAfterTheStop::SETTING => OrderPlacedAfterTheStop::DISPATCHED_AS_TODAY]);
        $order = $this->anOrderPlacedAfterTheStop();

        $this->get(route('admin.sales-channels.attention'))->assertOk()
            ->assertDontSee(translate('attention_source_orders_after_a_stop'), false)
            ->assertDontSee($order->external_order_id, false);
        $this->post($this->action($order, 'release'), ['note' => self::WHY]);

        $this->assertToastContains(translate('attention_action_not_allowed_for_this_source'));
        $this->assertSame(0, ChannelAttentionReview::count());
    }

    /** @param array<string, mixed> $attributes */
    private function anOrderPlacedAfterTheStop(array $attributes = []): ExternalOrderMapping
    {
        $boughtLate = ['external_order_id' => 'BOUGHT-LATE-1', 'purchased_at' => CarbonImmutable::parse(self::BOUGHT_AT)];

        return $this->channelOrder($this->account, $attributes + $boughtLate);
    }

    private function action(ExternalOrderMapping $order, string $action): string
    {
        $source = OrderPlacedAfterTheStop::ATTENTION_SOURCE;

        return route('admin.sales-channels.attention.act', ['source' => $source, 'id' => $order->id, 'action' => $action]);
    }
}
