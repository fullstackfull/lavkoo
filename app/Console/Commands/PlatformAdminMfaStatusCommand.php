<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ChecksPlatformAdminCommandInput;
use App\Exceptions\PlatformAdminMfaRefusedException;
use App\Services\PlatformAdmin\PlatformAdminMfaEnrolment;
use App\Services\PlatformAdmin\PlatformAdminSchema;
use App\Services\PlatformAdmin\PlatformAdminSettings;
use App\Services\Staff\AdminSecondFactor;
use Illuminate\Console\Command;

class PlatformAdminMfaStatusCommand extends Command
{
    use ChecksPlatformAdminCommandInput;

    protected $signature = 'gcc:platform-admin:mfa:status {admin_id? : Only this admin. Leave it out for every admin who holds a grant}';

    protected $description = 'Show the state of the second factor of every platform admin (or one): pending or active, how many recovery codes are left, whether the secret can still be read, and how many open sessions passed it. Never a secret';

    public function handle(PlatformAdminMfaEnrolment $enrolment, PlatformAdminSchema $schema, PlatformAdminSettings $settings, AdminSecondFactor $ofThePanel): int
    {
        if ($this->migrationsMissing(schema: $schema)) {
            return self::FAILURE;
        }

        $adminId = $this->argument('admin_id') === null ? null : $this->adminIdArgument();
        if ($this->argument('admin_id') !== null && $adminId === null) {
            return self::FAILURE;
        }

        try {
            $rows = $enrolment->status(adminId: $adminId);
        } catch (PlatformAdminMfaRefusedException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->line($settings->mfaRequired() ? 'The second factor is required.' : 'The second factor is NOT required (GCC_PLATFORM_ADMIN_MFA_REQUIRED is off): staging only.');
        $this->table(
            ['Admin', 'Factor', 'Active since', 'Codes left', 'Secret', 'Sessions with it', 'Sessions without'],
            array_map(static fn (array $row): array => [
                $row['admin_id'], $row['factor'], $row['since'] ?? '-', $row['codes_left'] ?? '-', $row['secret'] ?? '-', $row['sessions_with'], $row['sessions_without'],
            ], $rows),
        );

        if ($adminId === null) {
            $this->sayWhatThePanelAsks(ofThePanel: $ofThePanel);
        }

        return self::SUCCESS;
    }

    /** The panel asks its highest role for the same factor behind a switch of its own, so whoever that shuts out, or would, is named here before anybody is. */
    private function sayWhatThePanelAsks(AdminSecondFactor $ofThePanel): void
    {
        $asks = $ofThePanel->isRequired();
        $this->line($asks ? 'The panel asks its highest role for it too.' : 'The panel asks nobody for it (GCC_ADMIN_SECOND_FACTOR is off).');

        $without = implode(', ', $ofThePanel->accountsWithoutOne());
        if ($without !== '') {
            $this->warn($asks ? "Shut out of the panel until each has an active one: admin {$without}." : "Before it does, each of these accounts of that role needs an active one: admin {$without}.");
        }
    }
}
