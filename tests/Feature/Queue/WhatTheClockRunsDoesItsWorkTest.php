<?php

namespace Tests\Feature\Queue;

use App\Models\SellerBulkJob;
use App\Models\SellerInsight;
use App\Models\SellerWebhookDelivery;
use App\Services\Marketplace\Bulk\BulkPriceOperation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The commands of the schedule nobody presses: each is run as the clock runs it, and what it left in the tables is read. */
class WhatTheClockRunsDoesItsWorkTest extends TestCase
{
    use OpensTheWholeShop;

    private const MADE_HERE = ['api_changes', 'api_snapshots', 'telemetry_requests', 'telemetry_daily', 'visit_sessions'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->travelTo('2026-12-20 10:30:00');
    }

    protected function tearDown(): void
    {
        array_map(Schema::dropIfExists(...), self::MADE_HERE);
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_a_campaign_starts_and_ends_at_its_own_moment(): void
    {
        $this->empty('experience_campaigns');
        $campaign = static fn (string $name, string $status, $from, $until): array => ['name' => $name, 'status' => $status, 'page' => 'home', 'priority' => 1, 'overrides' => '[]', 'starts_at' => $from, 'ends_at' => $until];
        DB::table('experience_campaigns')->insert([
            $campaign('due', 'scheduled', now()->subMinute(), now()->addDay()),
            $campaign('due without an end', 'scheduled', now()->subMinute(), null),
            $campaign('not yet', 'scheduled', now()->addMinute(), now()->addDay()),
            $campaign('over', 'active', now()->subDay(), now()->subMinute()),
            $campaign('still running', 'active', now()->subDay(), now()->addDay()),
            $campaign('a draft', 'draft', now()->subDay(), now()->addDay()),
        ]);

        $this->artisan('commerce:campaigns-tick')->expectsOutputToContain('Activated 2, ended 1 campaign(s).')->assertSuccessful();

        $this->assertSame(
            ['due' => 'active', 'due without an end' => 'active', 'not yet' => 'scheduled', 'over' => 'ended', 'still running' => 'active', 'a draft' => 'draft'],
            DB::table('experience_campaigns')->orderBy('id')->pluck('status', 'name')->all(),
        );
    }

    public function test_the_figures_of_each_product_are_those_of_the_last_thirty_days(): void
    {
        $this->empty('product_metrics', 'order_details', 'reviews', 'wishlists', 'analytics_daily');
        foreach ([2, 9, 45] as $daysAgo) {
            $this->shop->row('order_details', WholeShop::SHOP, ['product_id' => WholeShop::PRODUCT, 'created_at' => now()->subDays($daysAgo)]);
        }
        foreach ([[5, 1], [2, 1], [1, 0]] as [$rating, $shown]) {
            $this->shop->row('reviews', WholeShop::CUSTOMER, ['product_id' => WholeShop::PRODUCT, 'rating' => $rating, 'status' => $shown, 'delivery_man_id' => null]);
        }
        $this->shop->row('wishlists', WholeShop::CUSTOMER, ['product_id' => WholeShop::PRODUCT, 'customer_id' => WholeShop::CUSTOMER_ID]);
        $this->shop->row('analytics_daily', WholeShop::PLATFORM, ['date' => now()->subDay()->toDateString(), 'dimension' => 'product', 'dimension_key' => (string) WholeShop::PRODUCT, 'pageviews' => 40, 'cart_adds' => 6]);
        $this->shop->row('product_metrics', WholeShop::PLATFORM, ['product_id' => 999, 'sales_30d' => 1]);

        $this->artisan('commerce:metrics-refresh')->assertSuccessful();

        $figures = DB::table('product_metrics')->where('product_id', WholeShop::PRODUCT)->sole();
        $this->assertSame([2, 40, 6, 3.5, 1], [(int) $figures->sales_30d, (int) $figures->views_30d, (int) $figures->carted_30d, (float) $figures->rating, (int) $figures->wishlist_count]);
        $this->assertSame(0, (int) DB::table('product_metrics')->where('product_id', WholeShop::OTHER_PRODUCT)->value('sales_30d'));
        $this->assertFalse(DB::table('product_metrics')->where('product_id', 999)->exists(), 'the row of a product that is gone');
    }

    public function test_a_shop_that_cancels_too_much_is_written_down_and_struck_off_when_it_does_better(): void
    {
        $this->empty('seller_sla_breaches', 'orders', 'reviews');
        $order = fn (int $id, string $status) => $this->shop->row('orders', WholeShop::CUSTOMER, ['id' => $id, 'seller_id' => WholeShop::SHOP_ID, 'seller_is' => 'seller', 'order_status' => $status]);
        $order(1, 'canceled');
        $order(2, 'delivered');

        $this->artisan('marketplace:evaluate-sla')->assertSuccessful();
        $this->artisan('marketplace:evaluate-sla')->assertSuccessful();

        $breach = DB::table('seller_sla_breaches')->where('metric', 'cancellation_rate')->sole();
        $this->assertSame([WholeShop::SHOP_ID, 0.5, 'open'], [(int) $breach->seller_id, (float) $breach->actual_value, $breach->status]);

        array_map(static fn (int $id) => $order($id, 'delivered'), range(3, 30));
        $this->artisan('marketplace:evaluate-sla')->assertSuccessful();
        $this->assertSame('cleared', DB::table('seller_sla_breaches')->where('metric', 'cancellation_rate')->sole()->status);
    }

    public function test_the_shops_warnings_are_worked_out_and_end_when_their_cause_does(): void
    {
        $this->twoProductsShareABarcode();

        $this->artisan('seller:refresh-insights')->assertSuccessful();

        $warning = $this->warningOfTheBarcode();
        $this->assertSame([WholeShop::SHOP_ID, 'open', 1], [$warning->seller_id, $warning->status, (int) $warning->metric]);

        DB::table('products')->update(['barcode' => null]);
        $this->artisan('seller:refresh-insights')->assertSuccessful();
        $this->assertSame('resolved', $this->warningOfTheBarcode()->status);
    }

    public function test_a_warning_nobody_answered_is_raised_a_step_and_the_hourly_reading_does_not_lower_it_again(): void
    {
        $this->twoProductsShareABarcode();
        $this->artisan('seller:refresh-insights')->assertSuccessful();
        SellerInsight::query()->where('entity_id', '!=', 'duplicate_barcode')->delete();
        $step = array_keys(SellerInsight::SEVERITY_ORDER);
        $first = $this->warningOfTheBarcode()->severity;
        $this->assertNotSame(SellerInsight::SEVERITY_CRITICAL, $first);
        $raised = $step[array_search($first, $step, true) - 1];

        $this->travel(15)->days();
        $this->artisan('seller:escalate-issues')->expectsOutputToContain('1 issue(s) escalated.')->assertSuccessful();
        $this->assertSame([$raised, 1], [$this->warningOfTheBarcode()->severity, $this->warningOfTheBarcode()->escalation_level]);

        $this->artisan('seller:escalate-issues')->expectsOutputToContain('0 issue(s) escalated.')->assertSuccessful();

        $this->travel(1)->hours();
        $this->artisan('seller:refresh-insights')->assertSuccessful();
        $this->assertSame($raised, $this->warningOfTheBarcode()->severity, 'the cause stands and nobody answered');
        $this->assertCount(1, $this->warningOfTheBarcode()->metadata['escalations'] ?? []);

        $this->travel(3)->days();
        $this->artisan('seller:refresh-insights')->assertSuccessful();
        $this->artisan('seller:escalate-issues')->assertSuccessful();
        $this->assertSame([SellerInsight::SEVERITY_CRITICAL, 2], [$this->warningOfTheBarcode()->severity, $this->warningOfTheBarcode()->escalation_level], 'a reading an hour ago does not start the wait again');
    }

    public function test_a_notice_to_a_shops_own_system_that_failed_is_sent_again_when_it_is_due(): void
    {
        $this->empty('seller_webhooks', 'seller_webhook_deliveries');
        $this->shop->row('seller_webhooks', WholeShop::SHOP, ['id' => 1, 'seller_id' => WholeShop::SHOP_ID, 'url' => 'https://93.184.216.34/hook', 'secret' => 'the-secret-of-the-shop', 'consecutive_failures' => 1]);
        foreach (['due' => now()->subMinute(), 'later' => now()->addHour()] as $event => $nextAttempt) {
            $this->shop->row('seller_webhook_deliveries', WholeShop::SHOP, ['webhook_id' => 1, 'seller_id' => WholeShop::SHOP_ID, 'event' => $event, 'payload' => '{"order":7}', 'status' => SellerWebhookDelivery::STATUS_PENDING, 'attempts' => 1, 'next_attempt_at' => $nextAttempt, 'delivered_at' => null]);
        }
        Http::fake(['93.184.216.34/*' => Http::response('ok')]);

        $this->artisan('seller:retry-webhooks')->expectsOutputToContain('1 deliverie(s) re-queued.')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->header('X-Seller-Event') === ['due'] && $request->header('X-Seller-Signature') === [hash_hmac('sha256', $request->body(), 'the-secret-of-the-shop')]);
        $this->assertSame(['due' => SellerWebhookDelivery::STATUS_DELIVERED, 'later' => SellerWebhookDelivery::STATUS_PENDING], DB::table('seller_webhook_deliveries')->orderBy('id')->pluck('status', 'event')->all());
    }

    public function test_a_change_of_many_products_the_queue_never_took_is_done_by_the_clock(): void
    {
        $this->empty('seller_bulk_jobs');
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['unit_price' => 100, 'purchase_price' => 10, 'discount' => 0, 'variation' => '[]']);
        $job = static fn (string $status, $at, float $price): array => [
            'seller_id' => WholeShop::SHOP_ID, 'type' => 'price_update', 'status' => $status, 'total' => 2, 'processed' => 0, 'succeeded' => 0, 'failed' => 0, 'created_at' => $at,
            'input' => json_encode(['product_ids' => [WholeShop::PRODUCT, WholeShop::OTHER_PRODUCT], 'settings' => ['mode' => BulkPriceOperation::MODES[0], 'value' => $price]]),
        ];
        DB::table('seller_bulk_jobs')->insert([$job(SellerBulkJob::STATUS_QUEUED, now()->subHour(), 55), $job(SellerBulkJob::STATUS_QUEUED, now(), 77)]);
        $theirs = DB::table('products')->where('id', WholeShop::OTHER_PRODUCT)->value('unit_price');

        $this->artisan('seller:run-stuck-bulk-jobs')->assertSuccessful();

        $this->assertSame([SellerBulkJob::STATUS_PARTIAL, SellerBulkJob::STATUS_QUEUED], DB::table('seller_bulk_jobs')->orderBy('id')->pluck('status')->all(), 'the one that has only just been asked for is left to the queue');
        $this->assertSame(55.0, (float) DB::table('products')->where('id', WholeShop::PRODUCT)->value('unit_price'));
        $this->assertEquals($theirs, DB::table('products')->where('id', WholeShop::OTHER_PRODUCT)->value('unit_price'), 'a product of another shop is refused');
    }

    public function test_the_words_products_are_found_by_are_written_again_every_week(): void
    {
        $this->empty('product_search_index');
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['name' => 'Vitamin Orange']);
        $this->shop->row('product_search_index', WholeShop::PLATFORM, ['product_id' => WholeShop::PRODUCT, 'locale' => 'en', 'name_normalized' => 'an older name']);

        $this->artisan('search:reindex-products')->expectsOutputToContain('Done: ' . DB::table('products')->count() . ' products')->assertSuccessful();

        $this->assertSame(DB::table('products')->count(), DB::table('product_search_index')->distinct()->count('product_id'));
        $this->assertStringContainsString('vitamin orange', implode('|', DB::table('product_search_index')->where('product_id', WholeShop::PRODUCT)->pluck('name_normalized')->all()));
        $this->assertFalse(DB::table('product_search_index')->where('name_normalized', 'an older name')->exists());
    }

    public function test_the_weekly_picture_of_the_api_says_what_changed_since_the_one_before(): void
    {
        Schema::create('api_snapshots', static function (Blueprint $table): void {
            $table->id();
            $table->string('label');
            $table->string('app_version')->nullable();
            $table->string('fingerprint');
            $table->integer('endpoint_count');
            $table->longText('payload');
            $table->integer('captured_by')->nullable();
            $table->dateTime('captured_at');
        });
        Schema::create('api_changes', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('snapshot_id');
            foreach (['endpoint_id', 'endpoint', 'change_type', 'detail_type', 'detail', 'severity', 'audience', 'version'] as $column) {
                $table->text($column)->nullable();
            }
            $table->dateTime('detected_at')->nullable();
        });

        $this->artisan('api:snapshot')->expectsOutputToContain('This is the first snapshot')->assertSuccessful();
        $first = DB::table('api_snapshots')->sole();
        $this->assertGreaterThan(500, $first->endpoint_count);

        $before = json_decode($first->payload, true);
        $before['an-address-that-was-taken-away'] = ['path' => 'api/v9/taken-away', 'endpoint' => 'GET api/v9/taken-away', 'deprecated' => false] + reset($before);
        DB::table('api_snapshots')->update(['payload' => json_encode($before)]);
        $this->travel(7)->days();

        $this->artisan('api:snapshot')->expectsOutputToContain('1 BREAKING change(s) detected')->assertSuccessful();
        $this->assertSame(2, DB::table('api_snapshots')->count());
        $this->assertSame(['GET api/v9/taken-away' => 'breaking'], DB::table('api_changes')->pluck('severity', 'endpoint')->all());
    }

    public function test_the_requests_of_today_and_of_yesterday_are_counted_each_under_its_day_and_the_old_ones_are_forgotten(): void
    {
        $this->makeTheTablesOfTheTelemetry();
        $this->empty('orders');
        $request = static fn ($at, string $path, string $visitor, int $status = 200): array => ['channel' => 'web', 'path' => $path, 'visitor_id' => $visitor, 'status' => $status, 'duration_ms' => 100, 'created_at' => $at];
        DB::table('telemetry_requests')->insert([
            $request(now(), 'checkout', 'a'), $request(now(), 'checkout', 'b', 500), $request(now(), 'checkout', 'b'),
            $request(now()->subDay(), 'cart', 'a'),
            $request(now()->subDays(90), 'cart', 'a'),
        ]);
        DB::table('visit_sessions')->insert([['visitor_id' => 'a', 'started_at' => now()->subDays(90), 'last_activity_at' => now()->subDays(90)], ['visitor_id' => 'a', 'started_at' => now(), 'last_activity_at' => now()]]);
        $counted = static fn (string $day): array => DB::table('telemetry_daily')->where(['date' => $day, 'scope' => 'path'])->get()->mapWithKeys(static fn (object $row): array => [$row->key => [(int) $row->hits, (int) $row->visitors, (int) $row->errors]])->all();

        $this->artisan('telemetry:rollup')->assertSuccessful();
        $this->assertSame(['checkout' => [3, 2, 1]], $counted('2026-12-20'));
        $this->assertSame([], $counted('2026-12-19'));

        $this->artisan('telemetry:rollup', ['--date' => 'yesterday'])->assertSuccessful();
        $this->assertSame(['cart' => [1, 1, 0]], $counted('2026-12-19'));
        $this->assertSame(5, DB::table('telemetry_requests')->count());

        $this->artisan('telemetry:rollup', ['--prune' => true])->expectsOutputToContain('pruned 1 requests, 1 sessions')->assertSuccessful();
        $this->assertSame([4, 1], [DB::table('telemetry_requests')->count(), DB::table('visit_sessions')->count()]);
        $this->assertSame(['checkout' => [3, 2, 1]], $counted('2026-12-20'), 'a day counted again is not counted twice');
    }

    private function empty(string ...$tables): void
    {
        foreach ($tables as $table) {
            DB::table($table)->delete();
        }
    }

    private function twoProductsShareABarcode(): void
    {
        $this->empty('seller_insights', 'product_stocks');
        DB::table('products')->update(['barcode' => null]);
        DB::table('products')->whereIn('id', [WholeShop::IN_HOUSE_PRODUCT, WholeShop::PRODUCT])->update(['barcode' => '6281000000017', 'added_by' => 'seller', 'user_id' => WholeShop::SHOP_ID]);
    }

    private function warningOfTheBarcode(): SellerInsight
    {
        return SellerInsight::query()->where('entity_id', 'duplicate_barcode')->sole();
    }

    private function makeTheTablesOfTheTelemetry(): void
    {
        Schema::create('telemetry_requests', static function (Blueprint $table): void {
            $table->id();
            $table->string('channel');
            $table->string('path');
            $table->string('visitor_id');
            $table->integer('status');
            $table->integer('duration_ms');
            $table->dateTime('created_at');
        });
        Schema::create('telemetry_daily', static function (Blueprint $table): void {
            $table->date('date');
            $table->string('scope');
            $table->string('key');
            foreach (['hits', 'visitors', 'errors', 'orders'] as $count) {
                $table->integer($count)->default(0);
            }
            $table->integer('avg_duration_ms')->nullable();
            $table->decimal('revenue', 24, 3)->default(0);
            $table->unique(['date', 'scope', 'key']);
        });
        Schema::create('visit_sessions', static function (Blueprint $table): void {
            $table->id();
            foreach (['visitor_id', 'referrer_domain', 'utm_source', 'device'] as $word) {
                $table->string($word)->nullable();
            }
            $table->dateTime('started_at');
            $table->dateTime('last_activity_at');
        });
    }
}
