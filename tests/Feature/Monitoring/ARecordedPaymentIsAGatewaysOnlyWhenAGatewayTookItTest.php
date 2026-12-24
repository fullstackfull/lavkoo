<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Panels\PaymentsPanel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The payments page calls a recorded payment a gateway's only when a gateway took it (D2-10).
 *
 * The rate of the page is the gateways' alone, so a word the page cannot place is neither counted for them nor against them -- it is "unknown". That
 * is the right answer for a method nobody configured, and the wrong one for a word the platform's own checkouts, tills and marketplaces write: the
 * money of a wallet or of a counter is known, and no gateway saw it.
 */
class ARecordedPaymentIsAGatewaysOnlyWhenAGatewayTookItTest extends TestCase
{
    private const TABLES = ['analytics_events', 'addon_settings'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['analytics.enabled' => true]);
        $this->dropTheTables();
        Schema::create('addon_settings', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key_name')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('live');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('analytics_events', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 48);
            $table->string('entity_id', 64)->nullable();
            $table->decimal('value', 24, 4)->nullable();
            $table->string('currency', 16)->nullable();
            $table->timestamp('occurred_at')->nullable();
        });
        DB::table('addon_settings')->insert(['id' => 'setting-1', 'key_name' => 'paytabs', 'settings_type' => 'payment_config', 'mode' => 'live', 'is_active' => 1]);
    }

    protected function tearDown(): void
    {
        $this->dropTheTables();

        parent::tearDown();
    }

    public function test_every_word_the_platform_writes_for_money_no_gateway_took_is_offline_and_only_a_configured_gateway_is_a_gateway(): void
    {
        foreach (['cash_on_delivery', 'offline_payment', 'pay_by_wallet', 'cash', 'card', 'wallet', 'marketplace_prepaid', 'paytabs', 'a_method_nobody_configured'] as $method) {
            $this->aPaymentIsRecorded(method: $method);
        }

        $volume = app(PaymentsPanel::class)->data('24h', Request::create('/'))['volume'];

        $this->assertSame('ok', $volume['state']);
        $kinds = array_column($volume['rows'], 'kind', 'gateway');
        ksort($kinds);
        $this->assertSame([
            'a_method_nobody_configured' => 'unknown',
            'card' => 'offline',
            'cash' => 'offline',
            'cash_on_delivery' => 'offline',
            'marketplace_prepaid' => 'offline',
            'offline_payment' => 'offline',
            'pay_by_wallet' => 'offline',
            'paytabs' => 'gateway',
            'wallet' => 'offline',
        ], $kinds);
        $this->assertSame([1, 7, 1], [$volume['totals']['gateway_succeeded'], $volume['totals']['offline_succeeded'], $volume['totals']['unclassified_succeeded']]);
    }

    public function test_the_word_of_a_marketplace_order_is_the_one_its_own_setting_names(): void
    {
        config(['sales_channels.dispatch.payment_method' => 'paid_at_the_marketplace']);
        $this->aPaymentIsRecorded(method: 'paid_at_the_marketplace');

        $volume = app(PaymentsPanel::class)->data('24h', Request::create('/'))['volume'];

        $this->assertSame(['paid_at_the_marketplace' => 'offline'], array_column($volume['rows'], 'kind', 'gateway'));
    }

    private function aPaymentIsRecorded(string $method): void
    {
        DB::table('analytics_events')->insert([
            'name' => 'payment_succeeded', 'entity_id' => $method, 'value' => 10, 'currency' => 'SAR', 'occurred_at' => now()->subHour()->toDateTimeString(),
        ]);
    }

    private function dropTheTables(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
}
