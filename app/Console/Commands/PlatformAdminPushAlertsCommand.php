<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ChecksPlatformAdminCommandInput;
use App\Services\PlatformAdmin\PlatformAdminSchema;
use App\Services\PlatformAdmin\PlatformAdminSettings;
use App\Services\PlatformAdmin\PlatformAlertPushes;
use Illuminate\Console\Command;

class PlatformAdminPushAlertsCommand extends Command
{
    use ChecksPlatformAdminCommandInput;

    protected $signature = 'gcc:platform-admin:alerts:push';

    protected $description = 'Tells the phones of the platform admins of the alerts that stand and that they have not been told of: the market, the code and a count, once per alert. Scheduled only while GCC_PLATFORM_ADMIN_ALERT_PUSH is on, and it ships off';

    public function handle(PlatformAdminSettings $settings, PlatformAdminSchema $schema, PlatformAlertPushes $pushes): int
    {
        if (!$settings->alertPushIsOn()) {
            $this->line('Nothing was sent. GCC_PLATFORM_ADMIN_ALERT_PUSH has to be on, and both GCC_PLATFORM_ADMIN_ALERT_PUSH_SEVERITIES and GCC_PLATFORM_ADMIN_ALERT_PUSH_PROJECT have to be named, on a server whose platform admin API is on.');

            return self::SUCCESS;
        }

        if ($this->migrationsMissing(schema: $schema)) {
            return self::FAILURE;
        }

        if (!$pushes->isReady()) {
            $this->error('What was told (platform_alert_pushes) and which phones are still to be moved (platform_admin_devices.unsettled_at, .ended_at) cannot be remembered yet, so nothing was sent. Run the migrations first.');

            return self::FAILURE;
        }

        $run = $pushes->run();

        $this->info("Alerts of the named severities that stand: {$run->standing}. Told now: {$run->told}. Refused by the push service: {$run->refused}.");
        if (!$run->reachesPhones) {
            $this->line('No push service is bound on this server, so nobody was told and nothing is remembered as told.');
        }

        if ($run->phonesNotMoved > 0) {
            $this->warn("Phones the push service would not move: {$run->phonesNotMoved}. Held back while a phone that may not hear them is on their topic: {$run->heldBack}. The next run tries again.");
        }

        return $run->isComplete() ? self::SUCCESS : self::FAILURE;
    }
}
