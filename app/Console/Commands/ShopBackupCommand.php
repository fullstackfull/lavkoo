<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsWithoutAMonitoringStore;
use App\Console\Commands\Concerns\SpeaksWithoutADatabase;
use App\Services\Backup\BackupPlan;
use App\Services\Backup\ShopBackup;
use App\Services\Monitoring\InWords;
use Illuminate\Console\Command;

/** Takes one locked copy of the database into the folder the owner chose. The clock asks every hour and gets one at the hour of the plan. */
class ShopBackupCommand extends Command
{
    use SkipsWithoutAMonitoringStore;
    use SpeaksWithoutADatabase;

    protected $signature = 'shop:backup {--due : take one only when the plan says that it is time}';

    protected $description = 'Take a locked copy of the database and the list of the uploaded files';

    public function handle(BackupPlan $plan, ShopBackup $backup): int
    {
        $this->chooseTheLanguage();

        if (!$plan->isOn()) {
            $this->line(translate('no_place_for_the_copies_is_chosen') . ' (BACKUP_DIRECTORY)');

            return $this->option('due') ? self::SUCCESS : self::FAILURE;
        }

        if ($this->hasNoMonitoringStore(table: 'monitoring_backups')) {
            return self::FAILURE;
        }

        if ($this->option('due') && !$backup->isDue()) {
            return $this->tellOfTheOutside(error: $backup->sendWhatIsOwed()['error']);
        }

        foreach ($plan->lacks() as $lack) {
            $this->error($plan->inWords(lack: $lack));
        }

        if (!$plan->isReady()) {
            return self::FAILURE;
        }

        $taken = $backup->take();

        if (!$taken['ok']) {
            $this->error(translate('the_copy_failed') . ': ' . $taken['error']);

            return self::FAILURE;
        }

        $this->info(translate('the_copy_is_taken') . ': ' . $taken['path'] . ' (' . InWords::weighs(bytes: $taken['size']) . ')');
        $this->line(translate('the_uploaded_files_are_only_listed_in_the_copy_copy_the_folder_storage_yourself'));

        return $this->tellOfTheOutside(error: $taken['outside_error']);
    }

    private function tellOfTheOutside(?string $error): int
    {
        if ($error === null) {
            return self::SUCCESS;
        }

        $this->error(translate('the_copy_here_is_good_and_did_not_reach_the_outside_storage_it_is_sent_again_every_hour') . ': ' . $error);

        return self::FAILURE;
    }
}
