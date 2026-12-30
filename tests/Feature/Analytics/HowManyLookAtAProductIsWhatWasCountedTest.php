<?php

namespace Tests\Feature\Analytics;

use App\Models\Product;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\EventRecorder;
use App\Services\Storefront\ProductPageSignalsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The number of people looking at a product is the number of visitors the shop counted on it in the last quarter of an hour, or no number at all. */
class HowManyLookAtAProductIsWhatWasCountedTest extends TestCase
{
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 12:00:00');
        $this->operatingRule(key: 'product_live_viewers_status', value: true);
        $this->operatingRule(key: 'analytics_enabled', value: true);
        $this->plainTable(name: 'analytics_events', columns: 'id name visitor_id entity_type entity_id is_bot is_internal occurred_at');
    }

    public function test_the_number_is_the_different_visitors_of_the_last_fifteen_minutes(): void
    {
        foreach (['one', 'two', 'three', 'four'] as $visitor) {
            $this->aLookAt(product: 12, visitor: $visitor);
        }
        $this->aLookAt(product: 12, visitor: 'one');
        $this->aLookAt(product: 13, visitor: 'five');
        $this->aLookAt(product: 12, visitor: 'six', minutesAgo: 16);
        $this->aLookAt(product: 12, visitor: 'seven', besides: ['is_bot' => 1]);
        $this->aLookAt(product: 12, visitor: 'eight', besides: ['is_internal' => 1]);
        $this->aLookAt(product: 12, visitor: 'nine', besides: ['name' => AnalyticsEvent::CART_ADDED]);
        $this->aLookAt(product: 12, visitor: EventRecorder::NOBODY);

        $this->assertSame(4, $this->said());
        DB::table('analytics_events')->where('occurred_at', '>=', now()->subMinutes(15))->delete();
        Cache::flush();
        $this->assertNull($this->said());
    }

    public function test_so_few_that_it_would_say_who_are_not_said(): void
    {
        $this->aLookAt(product: 12, visitor: 'one');
        $this->aLookAt(product: 12, visitor: 'two');
        $this->assertNull($this->said());

        Cache::flush();
        $this->aLookAt(product: 12, visitor: 'three');
        $this->assertSame(3, $this->said());
    }

    public function test_nothing_is_said_where_nothing_is_counted_or_the_line_is_off_or_there_is_nothing_to_buy(): void
    {
        foreach (['one', 'two', 'three'] as $visitor) {
            $this->aLookAt(product: 12, visitor: $visitor);
        }
        $this->assertNull($this->said(stock: 0));
        $this->operatingRule(key: 'analytics_enabled', value: false);
        $this->assertNull($this->said());
        $this->operatingRule(key: 'analytics_enabled', value: true);
        $this->operatingRule(key: 'product_live_viewers_status', value: false);
        $this->assertNull($this->said());
    }

    private function said(int $stock = 5): ?int
    {
        return app(ProductPageSignalsService::class)->liveViewers(product: (new Product())->forceFill(['id' => 12, 'product_type' => 'physical', 'current_stock' => $stock]));
    }

    private function aLookAt(int $product, string $visitor, int $minutesAgo = 2, array $besides = []): void
    {
        DB::table('analytics_events')->insert($besides + [
            'name' => AnalyticsEvent::PRODUCT_VIEWED, 'entity_type' => 'product', 'entity_id' => (string) $product, 'visitor_id' => $visitor,
            'is_bot' => 0, 'is_internal' => 0, 'occurred_at' => now()->subMinutes($minutesAgo),
        ]);
    }
}
