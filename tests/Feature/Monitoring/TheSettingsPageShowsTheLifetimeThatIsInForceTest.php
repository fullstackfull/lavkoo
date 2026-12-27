<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Operations\MonitoringConfiguration;
use App\Services\Monitoring\Panels\SettingsPanel;
use App\Services\Monitoring\Support\MonitoringSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The rollup command prunes by a lifetime kept on the settings page, and the page went on showing the shipped one. */
class TheSettingsPageShowsTheLifetimeThatIsInForceTest extends TestCase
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
        config(['monitoring.connection' => null, 'monitoring.retention' => ['minute_days' => 7]]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('monitoring_settings');
        parent::tearDown();
    }

    public function test_a_kept_lifetime_is_drawn_as_the_one_in_force(): void
    {
        $this->assertSame(['retention.minute_days'], array_keys(app(MonitoringConfiguration::class)->save(['retention.minute_days' => '3'])['saved']));

        $groups = collect(app(SettingsPanel::class)->data('24h', new Request())['groups'])->keyBy('key');
        $row = collect($groups['retention']['rows'])->firstWhere('key', 'retention.minute_days');

        $this->assertSame(['database', 3], [$row['source'], $row['value']]);
        $this->assertSame(3, app(MonitoringSettings::class)->retentionDays('minute_days', 7));
    }
}
