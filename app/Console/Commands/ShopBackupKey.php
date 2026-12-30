<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SpeaksWithoutADatabase;
use App\Services\Backup\BackupPlan;
use App\Utils\EnvironmentFile;
use Illuminate\Console\Command;

/** Writes the key that locks the copies into `.env`, once. It is never shown, and one that stands there is never replaced: older copies open with it. */
class ShopBackupKey extends Command
{
    use SpeaksWithoutADatabase;

    protected $signature = 'shop:backup-key';

    protected $description = 'Write the key that locks the backup copies into .env, unless one stands there';

    public function handle(BackupPlan $plan): int
    {
        if ($plan->key() !== null || preg_match('/^\s*BACKUP_KEY\s*=\s*\S/m', (string) file_get_contents(app()->environmentFilePath())) === 1) {
            $this->line($this->word('a_key_for_the_copies_stands_there_already_and_stays_because_older_copies_open_with_it'));

            return self::SUCCESS;
        }

        EnvironmentFile::set(path: app()->environmentFilePath(), key: 'BACKUP_KEY', value: 'base64:' . base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen()));

        $this->info($this->word('the_key_for_the_copies_is_written_into_the_file_env'));
        $this->warn($this->word('keep_the_line_backup_key_somewhere_else_too_without_it_no_copy_can_ever_be_opened'));

        if (app()->configurationIsCached()) {
            $this->warn('php artisan config:cache');
        }

        return self::SUCCESS;
    }
}
