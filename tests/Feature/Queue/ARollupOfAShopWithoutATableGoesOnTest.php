<?php

namespace Tests\Feature\Queue;

use App\Console\Commands\AnalyticsRollup;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/** A nightly command of a shop that has not every table does the rest of its work instead of stopping at the one that is missing. */
class ARollupOfAShopWithoutATableGoesOnTest extends TestCase
{
    private const TABLES = ['analytics_events' => 'occurred_at', 'analytics_sessions' => 'started_at', 'analytics_daily' => 'date'];

    protected function tearDown(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_what_is_too_old_is_forgotten_although_the_clicks_of_campaigns_are_not_kept(): void
    {
        foreach (self::TABLES as $table => $column) {
            Schema::dropIfExists($table);
            Schema::create($table, static function (Blueprint $blueprint) use ($column): void {
                $blueprint->id();
                $blueprint->dateTime($column);
            });
            DB::table($table)->insert([[$column => now()->subYears(9)], [$column => now()]]);
        }

        $forgotten = (new ReflectionMethod(AnalyticsRollup::class, 'prune'))->invoke(app(AnalyticsRollup::class));

        $this->assertSame(3, $forgotten, 'one old row of each table that stands');
        $this->assertFalse(Schema::hasTable('analytics_campaign_clicks'));
    }

    public function test_the_telemetry_of_a_shop_that_keeps_none_ends_well(): void
    {
        $this->artisan('telemetry:rollup')->expectsOutputToContain('not installed')->assertSuccessful();
    }
}
