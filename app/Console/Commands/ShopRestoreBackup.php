<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SpeaksWithoutADatabase;
use App\Services\Backup\BackupPlan;
use App\Services\Backup\ShopBackup;
use Illuminate\Console\Command;
use Throwable;

/** Opens a copy and puts it into a database that is named and empty. It replaces nothing, so it can be tried any day beside the running shop. */
class ShopRestoreBackup extends Command
{
    use SpeaksWithoutADatabase;

    protected $signature = 'shop:restore-backup
                            {copy : the path of the locked copy}
                            {--database= : the name of an EMPTY database on the same server that the shop\'s user may write to}';

    protected $description = 'Put a locked copy into a named, empty database';

    public function handle(BackupPlan $plan, ShopBackup $backup): int
    {
        $this->chooseTheLanguage();

        $database = trim((string) $this->option('database'));
        $key = $plan->key();

        if ($database === '' || $key === null) {
            $this->error(translate($database === '' ? 'name_the_empty_database_the_copy_goes_into' : 'the_key_that_locks_the_copies_is_missing') . ($database === '' ? ' (--database=)' : ' (BACKUP_KEY)'));

            return self::INVALID;
        }

        try {
            $restored = $backup->restore(from: (string) $this->argument('copy'), database: $database, key: $key);
        } catch (Throwable $exception) {
            $this->error(translate('the_copy_was_not_put_back') . ': ' . $exception->getMessage());

            return self::FAILURE;
        }

        $this->line($restored['report']);
        $this->info(translate('the_copy_is_back_in_the_database') . ' ' . $database);
        $restored['counts_moved'] && $this->line(translate('all_tables_are_there_some_counts_differ_because_the_shop_was_open_while_the_copy_was_taken'));
        $this->line(strtr(translate('of_:listed_uploaded_files_the_copy_names_:missing_are_not_in_the_folder_storage'), [':listed' => number_format($restored['listed_files']), ':missing' => number_format($restored['missing_files'])]));

        return self::SUCCESS;
    }
}
