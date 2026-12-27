<?php

namespace Tests\Feature\Monitoring;

use App\Http\Controllers\Admin\Telemetry\MonitoringActionController;
use App\Services\Monitoring\MonitoringPermissionService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Each of these buttons was a page of an error on a host that was never given the tables of monitoring. */
class AnActionOfMonitoringSaysWhenThereIsNowhereToKeepItTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    /** @return array<string, array{string, list<string|int>}> */
    public static function actions(): array
    {
        return [
            'settings' => ['saveSettings', []], 'a probe' => ['addJourney', []], 'a probe taken away' => ['removeJourney', []], 'a note' => ['annotate', []],
            'a backup' => ['recordBackup', []], 'a restore' => ['recordRestoreTest', []], 'a deployment' => ['recordDeployment', []],
            'an incident' => ['incident', ['acknowledge', 1]], 'a rule' => ['alertRule', ['seed']],
        ];
    }

    /** @param list<string|int> $of */
    #[DataProvider('actions')]
    public function test_the_operator_is_told_and_sent_back(string $action, array $of): void
    {
        config(['monitoring.connection' => config('database.default')]);
        $this->mock(MonitoringPermissionService::class)->shouldReceive('canEditSettings')->andReturnTrue();
        ToastMagic::shouldReceive('error')->once()->with(translate('monitoring_keeps_nothing_on_this_server_its_tables_are_not_there'));

        $answer = app(MonitoringActionController::class)->{$action}(Request::create('/', 'POST'), ...$of);

        self::assertStringContainsString('/admin/monitoring/', $answer->getTargetUrl());
    }
}
