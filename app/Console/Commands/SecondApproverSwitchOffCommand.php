<?php

namespace App\Console\Commands;

use App\Exceptions\AuditLineNotWrittenException;
use App\Exceptions\SecondApproverReleaseRefusedException;
use App\Services\Approvals\SecondApproverRelease;
use Illuminate\Console\Command;

class SecondApproverSwitchOffCommand extends Command
{
    protected $signature = SecondApproverRelease::COMMAND . '
        {setting : The setting to switch off, such as payout_dual_control_amount}
        {--asked-by= : Required. The id of the administrator who asked for it, recorded on the audit trail}
        {--reason= : Required. Why it is switched off, recorded on the audit trail}';

    protected $description = 'Switch off a setting that asks for a second person, where the shop has nobody left who could approve that in the panel. Only an operator on the server can do this';

    public function handle(SecondApproverRelease $release): int
    {
        $setting = (string) $this->argument('setting');

        try {
            $release->switchOff(setting: $setting, askedBy: trim((string) $this->option('asked-by')), reason: (string) $this->option('reason'));
        } catch (SecondApproverReleaseRefusedException|AuditLineNotWrittenException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->info("{$setting} is off. A payout that already waits for its approvals still does.");

        return self::SUCCESS;
    }
}
