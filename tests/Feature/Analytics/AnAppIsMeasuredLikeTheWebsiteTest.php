<?php

namespace Tests\Feature\Analytics;

use App\Services\Analytics\Analytics;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\EventRecorder;
use App\Services\Analytics\Reporting\AnalyticsReporting;
use App\Services\Analytics\Reporting\Window;
use App\Services\Analytics\Support\ClientEventIngest;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Privacy\ConsentRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** What a customer opens in an app is told by the answers it asks for, its visit is no bounce once it went on, and a visitor of three days is one visitor. */
class AnAppIsMeasuredLikeTheWebsiteTest extends TestCase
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
        config(['analytics.enabled' => true]);
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_what_an_app_opens_is_counted_once_and_only_after_a_yes(): void
    {
        $this->ask('/api/v1/products/details/lamp-12', answer: 'refused');
        $this->assertSame([], $this->told());

        $this->ask('/api/v1/products/details/lamp-12');
        $this->ask('/api/v1/categories/products/1?limit=10&offset=1');
        $this->ask('/api/v1/categories/products/1?limit=10&offset=2');
        $this->ask('/api/v1/brands/products/1?limit=10&offset=1');
        $this->ask('/api/v1/seller?slug=shop-21');
        $this->ask('/api/v1/products/filter', with: ['search' => base64_encode('nothing of this name'), 'category' => '[]', 'brand' => '[]', 'limit' => 20, 'offset' => 1]);

        $this->assertSame([
            [AnalyticsEvent::PRODUCT_VIEWED, 'product', '12', 'app'],
            [AnalyticsEvent::CATEGORY_VIEWED, 'category', '1', 'app'],
            [AnalyticsEvent::BRAND_VIEWED, 'brand', '1', 'app'],
            [AnalyticsEvent::SHOP_VIEWED, 'shop', '21', 'app'],
            [AnalyticsEvent::SEARCH_NO_RESULTS, 'search_term', 'nothing of this name', 'app'],
        ], $this->told());
        $this->assertSame([0, 1], $this->bouncedAndEngaged());
    }

    public function test_an_app_tells_the_steps_of_its_checkout_and_a_browser_cannot(): void
    {
        $steps = ['events' => [['name' => 'checkout_started', 'value' => 9999], ['name' => 'checkout_payment_selected'], ['name' => 'order_placed', 'value' => 9999]]];

        $this->ask('/api/v1/analytics/events', with: $steps, status: 204);
        $this->assertSame(['checkout_started', 'checkout_payment_selected'], array_column($this->told(), 0));
        $this->assertSame(0, DB::table('analytics_events')->where('value', '>', 0)->count());
        $this->assertSame([0, 1], $this->bouncedAndEngaged());
        $this->assertSame(1, (int) DB::table('analytics_sessions')->value('checkouts'));

        DB::table('analytics_events')->delete();
        app(ClientEventIngest::class)->ingest(events: $steps['events'], request: request());
        $this->app->make(EventRecorder::class)->flush();
        $this->assertSame([], $this->told());
    }

    public function test_a_visit_that_only_saw_what_the_first_page_showed_is_a_bounce(): void
    {
        $this->ask('/api/v1/analytics/events', with: ['events' => [['name' => 'section_viewed', 'entity_type' => 'theme_section', 'entity_id' => '4']]], status: 204);

        $this->assertSame([1, 0], $this->bouncedAndEngaged());
    }

    public function test_somebody_who_comes_on_three_days_is_one_visitor(): void
    {
        foreach (['2026-12-17' => ['one', 'two'], '2026-12-18' => ['one'], '2026-12-19' => ['one', 'three']] as $day => $people) {
            foreach ($people as $person) {
                Carbon::setTestNow("$day 12:00:00");
                $this->ask('/api/v1/products/details/lamp-12', person: $person);
            }
        }
        Carbon::setTestNow('2026-12-20 09:00:00');
        Artisan::call('analytics:rollup', ['--date' => '2026-12-20', '--days' => 5]);

        $window = Window::between('2026-12-14', '2026-12-20');
        $totals = app(AnalyticsReporting::class)->totals($window);
        $this->assertSame([5, 3], [$totals['sessions']['value'], $totals['visitors']['value']]);
        $this->assertSame([3], array_column(app(AnalyticsReporting::class)->breakdown($window, 'product')['rows'], 'visitors'));
        $this->assertSame(3, array_sum(array_column(app(AnalyticsReporting::class)->breakdown($window, 'app_version')['rows'], 'visitors')));

        $longAgo = app(AnalyticsReporting::class)->totals(Window::between('2024-12-14', '2026-12-20'));
        $this->assertNull($longAgo['visitors']['value'], 'the visits of that time are no longer kept, so nobody can say how many people made them');
    }

    /** @param array<string, mixed>|null $with */
    private function ask(string $address, ?array $with = null, ?string $answer = 'accepted', string $person = 'one', int $status = 200): void
    {
        foreach ([Analytics::class, PrivacyGate::class, VisitorContext::class, EventRecorder::class] as $keptBetweenRequests) {
            $this->app->forgetInstance($keptBetweenRequests);
        }
        $headers = array_filter(['X-App-Version' => '9.9.9', 'X-Platform' => 'android', 'X-Client-Id' => "installation-of-{$person}-00000000", PrivacyGate::APP_HEADER => $answer]);

        $this->flushHeaders();
        $address .= (str_contains($address, '?') ? '&' : '?') . 'guest_id=' . WholeShop::GUEST_ID;
        ($with === null ? $this->getJson($address, $headers) : $this->postJson($address, $with, $headers))->assertStatus($status);
    }

    /** @return list<array{0: string, 1: string|null, 2: string|null, 3: string}> */
    private function told(): array
    {
        return DB::table('analytics_events')->orderBy('id')->get()->map(static fn (object $event): array => [$event->name, $event->entity_type, $event->entity_id, $event->channel])->all();
    }

    /** @return array{0: int, 1: int} */
    private function bouncedAndEngaged(): array
    {
        $this->assertSame(1, DB::table('analytics_sessions')->count());
        $visit = DB::table('analytics_sessions')->first();

        return [(int) $visit->is_bounce, (int) $visit->is_engaged];
    }
}
