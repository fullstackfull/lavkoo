<?php

namespace Tests\Feature\Settings;

use App\Models\BusinessSetting;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** One amount asks for four settings; a sheet of a thousand orders asked the cache for the whole table for each of them. */
final class OneRequestReadsTheSettingsOnceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        $this->set(name: 'refund_day_limit', value: 'v100');
        $this->set(name: 'stock_limit', value: 'v5');
        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
    }

    public function test_a_hundred_questions_open_the_cache_once(): void
    {
        $asked = 0;
        Event::listen(RetrievingKey::class, static function (RetrievingKey $event) use (&$asked): void {
            $asked += $event->key === CACHE_BUSINESS_SETTINGS_TABLE ? 1 : 0;
        });

        foreach (range(1, 50) as $time) {
            $this->assertSame('v100', getWebConfig(name: 'refund_day_limit'));
            $this->assertSame('v5', getWebConfig(name: 'stock_limit'));
            $this->assertNull(getWebConfig(name: 'nobody_wrote_this'));
        }

        $this->assertSame(1, $asked);
    }

    public function test_a_setting_that_is_saved_is_the_one_the_same_request_reads_next(): void
    {
        $this->assertSame('v100', getWebConfig(name: 'refund_day_limit'));

        $this->set(name: 'refund_day_limit', value: 'v200');
        clearWebConfigCacheKeys();
        $this->assertSame('v200', getWebConfig(name: 'refund_day_limit'));

        $this->set(name: 'refund_day_limit', value: 'v300');
        Cache::flush();
        $this->assertSame('v300', getWebConfig(name: 'refund_day_limit'));

        Cache::put(CACHE_BUSINESS_SETTINGS_TABLE, collect([new BusinessSetting(['type' => 'refund_day_limit', 'value' => 'v400'])]));
        $this->assertSame('v400', getWebConfig(name: 'refund_day_limit'));
    }

    public function test_the_next_job_of_a_worker_reads_them_again(): void
    {
        $this->assertSame('v100', getWebConfig(name: 'refund_day_limit'));

        $this->set(name: 'refund_day_limit', value: 'v200');
        Cache::getStore()->forget(CACHE_BUSINESS_SETTINGS_TABLE);
        $this->app->forgetScopedInstances();

        $this->assertSame('v200', getWebConfig(name: 'refund_day_limit'));
    }

    public function test_the_first_of_two_rows_of_one_name_is_read_as_before(): void
    {
        DB::table('business_settings')->insert(['type' => 'refund_day_limit', 'value' => 'v999']);

        $this->assertSame('v100', getWebConfig(name: 'refund_day_limit'));
    }

    private function set(string $name, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $name], ['value' => $value]);
    }
}
