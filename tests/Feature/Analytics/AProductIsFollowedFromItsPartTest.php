<?php

namespace Tests\Feature\Analytics;

use App\Models\ExperienceExperiment;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\EventRecorder;
use App\Services\Analytics\Reporting\WhatThePartsSold;
use App\Services\Analytics\Reporting\Window;
use App\Services\Analytics\Support\ClientEventIngest;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Analytics\WayToTheBasket;
use App\Services\Commerce\ExperimentResolver;
use App\Services\Privacy\ConsentRules;
use App\Utils\OrderManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** From the click in a part of a page to the line of the order: of whoever may be measured, only while the shop follows it, and with the figures a person works out by hand. */
class AProductIsFollowedFromItsPartTest extends TestCase
{
    use OpensTheWholeShop, SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        foreach (['events', 'sessions', 'visitors', 'daily', 'health'] as $table) {
            Schema::dropIfExists("analytics_{$table}");
        }
        foreach (glob(database_path('installation-tables/*analytics*.php')) as $migration) {
            (require $migration)->up();
        }
        (require database_path('migrations/2027_06_01_100500_keep_the_part_a_product_was_taken_from.php'))->up();
        config(['analytics.enabled' => true]);
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
        $this->operatingRule(key: WayToTheBasket::SWITCH, value: '1');
        DB::table('carts')->delete();
        Carbon::setTestNow('2026-12-20 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_an_app_tells_the_part_and_the_order_keeps_it(): void
    {
        $this->putIntoTheBasket(from: '12|hero:b');

        $this->assertSame('12|hero:b', DB::table('carts')->value('came_from'));
        $added = DB::table('analytics_events')->where('name', AnalyticsEvent::CART_ADDED)->first();
        $this->assertEquals(['section' => '12', 'experiment' => 'hero:b'], json_decode($added->properties, true), 'MySQL keeps the keys of a JSON column in its own order');

        $line = (array) DB::table('carts')->first();
        DB::table('orders')->insert([...(array) DB::table('orders')->first(), 'id' => 900]);
        OrderManager::addOrderDetailsData(orderId: 900, vendorCart: ['applied_tax_cart_list' => [], 'coupon_code' => null, 'coupon_discount' => 0, 'cart_list' => [$line]]);
        $this->assertSame('12|hero:b', DB::table('order_details')->where('order_id', 900)->value('came_from'));
    }

    public function test_a_browser_keeps_it_beside_the_product(): void
    {
        $way = app(WayToTheBasket::class);
        $request = request();
        $request->cookies->set(PrivacyGate::CONSENT_COOKIE, PrivacyGate::ACCEPTED);
        $request->cookies->set(WayToTheBasket::COOKIE, '7~similar-products,lamp-12~campaign-4,8~<script>');

        $this->assertSame(['came_from' => 'similar-products'], $way->ofProduct(request: $request, productId: 7, slug: 'chair-7'));
        $this->assertSame(['came_from' => 'campaign-4'], $way->ofProduct(request: $request, productId: 12, slug: 'lamp-12'));
        $this->assertSame([], $way->ofProduct(request: $request, productId: 8, slug: 'table-8'));
        $this->assertSame([], $way->ofProduct(request: $request, productId: 9, slug: 'bed-9'));
    }

    public function test_nothing_is_kept_of_who_said_no_nor_while_the_switch_is_off(): void
    {
        $this->putIntoTheBasket(from: '12', answer: 'refused');
        $this->assertSame([1, null], [DB::table('carts')->count(), DB::table('carts')->value('came_from')]);

        DB::table('carts')->delete();
        $this->operatingRule(key: WayToTheBasket::SWITCH, value: '0');
        $this->putIntoTheBasket(from: '12');
        $this->assertSame([1, null], [DB::table('carts')->count(), DB::table('carts')->value('came_from')]);
        $this->assertSame(0, $this->told(['name' => 'section_clicked', 'entity_type' => 'theme_section', 'entity_id' => '12']));
    }

    public function test_a_click_is_counted_only_in_a_part_that_can_exist(): void
    {
        $this->assertSame(1, $this->told(['name' => 'section_clicked', 'entity_type' => 'theme_section', 'entity_id' => 'similar-products']));
        $this->app->make(EventRecorder::class)->flush();
        $this->assertSame('similar-products', DB::table('analytics_events')->where('name', 'section_clicked')->value('entity_id'));
        $this->assertArrayNotHasKey('entity_id', app(ClientEventIngest::class)->clean(['entity_type' => 'theme_section', 'entity_id' => 'anything-else']));
    }

    /**
     * Worked out by hand. The first part has two numbers, because the theme was published anew: one, two and three saw it, two of them under both numbers. Two clicked, one put
     * something in the basket. Order 901 holds 2 x 50 less 10 and 1 x 30 = 120 riyals, order 902 1 x 12.345 dinars, and order 903 was cancelled.
     */
    public function test_the_figures_of_the_parts_are_those_of_the_orders(): void
    {
        DB::table('theme_sections')->delete();
        foreach ([31, 47] as $number) {
            DB::table('theme_sections')->insert(['id' => $number, 'uuid' => 'the-same', 'theme_version_id' => $number, 'page' => 'home', 'type' => 'product_grid']);
        }
        foreach ([['one', 31], ['two', 31], ['one', 47], ['two', 47], ['three', 47], ['', 47]] as [$person, $number]) {
            $this->did(name: AnalyticsEvent::SECTION_VIEWED, person: $person, section: (string) $number);
        }
        $this->did(name: AnalyticsEvent::SECTION_VIEWED, person: 'one', section: 'similar-products');
        $this->did(name: AnalyticsEvent::SECTION_CLICKED, person: 'one', section: '31');
        $this->did(name: AnalyticsEvent::SECTION_CLICKED, person: 'one', section: '47');
        $this->did(name: AnalyticsEvent::SECTION_CLICKED, person: 'two', section: '47');
        $this->did(name: AnalyticsEvent::CART_ADDED, person: 'two', section: '47');
        $this->sold(order: 901, currency: 'SAR', lines: [['31', 2, 50, 10], ['47', 1, 30, 0], [null, 1, 500, 0]]);
        $this->sold(order: 902, currency: 'KWD', lines: [['47', 1, 12.345, 0]]);
        $this->sold(order: 903, currency: 'SAR', lines: [['47', 1, 700, 0]], status: 'canceled');

        [$grid, $similar] = app(WhatThePartsSold::class)->of(window: Window::make('7d'));

        $this->assertSame([3, 2, 1, 2, 2, 4], [$grid['seen'], $grid['clicked'], $grid['added'], $grid['orders'], $grid['buyers'], $grid['pieces']]);
        $this->assertSame(['KWD' => 12.345, 'SAR' => 120.0], $grid['taken']);
        $this->assertSame([translate('similar_products'), 1, 0, 0, []], [$similar['name'], $similar['seen'], $similar['clicked'], $similar['orders'], $similar['taken']]);

        $page = view('admin-views.analytics.sections.parts', ['data' => ['is_followed' => true, 'parts' => [$grid, $similar]]])->render();
        $this->assertStringContainsString('66.7%', $page);
        $this->assertStringContainsString('12.345', $page);
    }

    public function test_the_section_as_it_was_published_is_counted_beside_its_versions(): void
    {
        $this->did(name: AnalyticsEvent::SECTION_VIEWED, person: 'one', section: '31', experiment: 'hero:control');
        $this->did(name: AnalyticsEvent::SECTION_VIEWED, person: 'two', section: '31', experiment: 'hero:b');
        $this->did(name: AnalyticsEvent::SECTION_VIEWED, person: 'three', section: '31', experiment: 'other:b');
        $this->sold(order: 901, currency: 'SAR', lines: [['31|hero:b', 1, 40, 0]]);

        $came = app(WhatThePartsSold::class)->ofExperiment(key: 'hero', versions: ['b', 'c'], window: Window::make('30d'));

        $this->assertSame(['control', 'b', 'c'], array_keys($came));
        $this->assertSame([1, 1, 0], array_column($came, 'seen'));
        $this->assertSame([0, 1, 0], array_column($came, 'orders'));
        $this->assertSame(['SAR' => 40.0], $came['b']['taken']);
    }

    /** 10 of 200 against 24 of 200: 5 % and 12 %, 17 of 200 on the average, so the spread is 0.0279 and the difference 2.51 times that. */
    public function test_a_version_is_called_better_only_when_chance_does_not_explain_it(): void
    {
        $published = ['seen' => 200, 'buyers' => 10];

        $this->assertSame('b', WhatThePartsSold::better(['control' => $published, 'b' => ['seen' => 200, 'buyers' => 24]]));
        $this->assertNull(WhatThePartsSold::better(['control' => $published, 'b' => ['seen' => 200, 'buyers' => 24], 'c' => ['seen' => 200, 'buyers' => 9]]), 'one of several is always ahead');
        $this->assertNull(WhatThePartsSold::better(['control' => $published, 'b' => ['seen' => 200, 'buyers' => 17]]));
        $this->assertNull(WhatThePartsSold::better(['control' => ['seen' => 40, 'buyers' => 1], 'b' => ['seen' => 40, 'buyers' => 12]]), 'too few saw it');
    }

    public function test_who_keeps_the_published_section_is_marked_only_while_it_is_followed(): void
    {
        DB::table('experience_experiments')->delete();
        ExperienceExperiment::query()->forceCreate(['key' => 'hero', 'name' => 'Hero', 'section_uuid' => 'the-same', 'page' => 'home', 'status' => 'running', 'variants' => [['key' => 'b', 'weight' => 0, 'settings' => ['title' => 'New']]]]);
        Cache::flush();

        $assigned = app(ExperimentResolver::class)->assignmentsFor(page: 'home', subject: 'v1');
        $this->assertSame([['title' => 'Old'], ['key' => 'hero', 'variant' => 'control']], app(ExperimentResolver::class)->patch(uuid: 'the-same', settings: ['title' => 'Old'], assignments: $assigned));

        $this->operatingRule(key: WayToTheBasket::SWITCH, value: '0');
        $this->app->forgetInstance(WayToTheBasket::class);
        $this->assertSame([], app(ExperimentResolver::class)->assignmentsFor(page: 'home', subject: 'v1'));
    }

    private function putIntoTheBasket(string $from, string $answer = 'accepted'): void
    {
        foreach ([Analytics::class, PrivacyGate::class, VisitorContext::class, EventRecorder::class, WayToTheBasket::class] as $keptBetweenRequests) {
            $this->app->forgetInstance($keptBetweenRequests);
        }
        $this->flushHeaders();
        $this->postJson('/api/v1/cart/add?guest_id=' . WholeShop::GUEST_ID, ['id' => 12, 'quantity' => 1, 'came_from' => $from], [
            'X-App-Version' => '9.9.9', 'X-Platform' => 'android', 'X-Client-Id' => 'installation-of-one-00000000', PrivacyGate::APP_HEADER => $answer,
        ])->assertOk();
    }

    /** @param array<string, mixed> $event */
    private function told(array $event): int
    {
        $this->app->forgetInstance(WayToTheBasket::class);
        $request = request();
        $request->headers->set(PrivacyGate::APP_HEADER, PrivacyGate::ACCEPTED);
        $this->app->forgetInstance(PrivacyGate::class);

        return app(ClientEventIngest::class)->ingest(events: [$event], request: $request);
    }

    private function did(string $name, string $person, string $section, ?string $experiment = null): void
    {
        $isAdded = $name === AnalyticsEvent::CART_ADDED;
        DB::table('analytics_events')->insert([
            'name' => $name, 'visitor_id' => $person, 'is_bot' => 0, 'is_internal' => 0, 'occurred_at' => '2026-12-19 10:00:00',
            'entity_type' => $isAdded ? 'product' : 'theme_section', 'entity_id' => $isAdded ? '12' : $section,
            'properties' => json_encode(array_filter(['section' => $isAdded ? $section : null, 'experiment' => $experiment])),
        ]);
    }

    /** @param list<array{0: string|null, 1: int, 2: float|int, 3: float|int}> $lines way, pieces, price, discount of the line */
    private function sold(int $order, string $currency, array $lines, string $status = 'delivered'): void
    {
        $like = (array) DB::table('orders')->first();
        DB::table('orders')->insert([...$like, 'id' => $order, 'customer_id' => $order, 'currency_code' => $currency, 'order_status' => $status, 'created_at' => '2026-12-19 11:00:00']);
        foreach ($lines as [$way, $pieces, $price, $discount]) {
            DB::table('order_details')->insert(['order_id' => $order, 'product_id' => 12, 'qty' => $pieces, 'price' => $price, 'discount' => $discount, 'came_from' => $way, 'created_at' => '2026-12-19 11:00:00']);
        }
    }
}
