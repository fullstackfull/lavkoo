<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Operations\MonitoringConfiguration;
use App\Services\Monitoring\RulesInWords;
use App\Services\Monitoring\Support\MonitoringSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The page asked for the currency of the electricity in a field for figures, and the service refused every word: it could never be set. */
class TheRulesOfTheMonitoringAreSetOnTheirPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('monitoring_settings');
        Schema::create('monitoring_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->default('string');
            $table->timestamps();
        });
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        clearWebConfigCacheKeys();
        config(['monitoring.connection' => null, 'monitoring.energy.currency' => null, 'monitoring.thresholds.cpu_warning' => 75]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('monitoring_settings');
        Schema::dropIfExists('business_settings');
        clearWebConfigCacheKeys();
        parent::tearDown();
    }

    public function test_the_currency_is_kept_and_emptied_again(): void
    {
        $configuration = app(MonitoringConfiguration::class);
        $settings = app(MonitoringSettings::class);

        $this->assertSame([], $configuration->save(values: ['energy.currency' => 'sar'])['refused']);
        $settings->forget();
        $this->assertSame('SAR', $settings->get('energy.currency'));

        $this->assertSame(['energy.currency'], array_keys($configuration->save(values: ['energy.currency' => ''])['saved']));
        $settings->forget();
        $this->assertNull($settings->get('energy.currency'));
    }

    #[DataProvider('mistaken')]
    public function test_what_makes_no_sense_is_refused(string $key, mixed $value): void
    {
        $answer = app(MonitoringConfiguration::class)->save(values: [$key => $value]);

        $this->assertSame([[], [$key]], [$answer['saved'], array_keys($answer['refused'])]);
    }

    public static function mistaken(): array
    {
        return [
            'no currency' => ['energy.currency', '12'],
            'a list for a currency' => ['energy.currency', ['SAR']],
            'more than a hundred per cent' => ['thresholds.cpu_warning', '400'],
            'a word for a figure' => ['thresholds.cpu_warning', 'high'],
            'a rule nobody reads' => ['tracing.sample_rate', '1'],
        ];
    }

    public function test_a_value_that_is_in_force_already_is_not_written_down(): void
    {
        $this->assertSame(['saved' => [], 'refused' => []], app(MonitoringConfiguration::class)->save(values: ['thresholds.cpu_warning' => '75']));
    }

    public function test_a_warning_above_its_danger_is_refused_and_both_may_move_together(): void
    {
        config(['monitoring.thresholds.cpu_critical' => 90]);
        $save = fn (array $values): array => array_map(array_keys(...), app(MonitoringConfiguration::class)->save(values: $values));

        $this->assertSame(['saved' => [], 'refused' => ['thresholds.cpu_warning']], $save(['thresholds.cpu_warning' => '95', 'thresholds.cpu_critical' => '90']));
        $this->assertSame(['saved' => [], 'refused' => ['thresholds.cpu_warning', 'thresholds.cpu_critical']], $save(['thresholds.cpu_warning' => '95', 'thresholds.cpu_critical' => '400']));
        $this->assertSame(['saved' => ['thresholds.cpu_warning', 'thresholds.cpu_critical'], 'refused' => []], $save(['thresholds.cpu_warning' => '95', 'thresholds.cpu_critical' => '97']));
    }

    public function test_the_two_limits_of_a_measurement_are_one_pair(): void
    {
        $this->assertSame(['measured' => 'db_latency', 'limit' => 'critical'], RulesInWords::pairOf(path: 'thresholds.db_latency_critical_ms'));
        $this->assertSame(['measured' => 'cpu', 'limit' => 'warning'], RulesInWords::pairOf(path: 'thresholds.cpu_warning'));
        $this->assertNull(RulesInWords::pairOf(path: 'thresholds.payment_failure_rate_warning'));
        $this->assertNotSame(RulesInWords::of(path: 'thresholds.cpu_warning'), RulesInWords::of(path: 'thresholds.cpu_critical'));
    }
}
