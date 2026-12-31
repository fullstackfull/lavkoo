<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** Takes away the files of the cache whose time is over. A cache that is not kept in files does this by itself. */
class ForgetExpiredCacheFilesCommand extends Command
{
    /** The first ten figures of a file are the second it expires in, as the file store of Laravel writes them. */
    private const FIGURES_OF_A_TIME = 10;

    protected $signature = 'cache:forget-expired';

    protected $description = 'Delete the expired files of every cache store that is kept in files.';

    public function handle(): int
    {
        $forgotten = 0;
        foreach (array_unique(array_column(array_filter(config('cache.stores'), static fn (array $store): bool => $store['driver'] === 'file'), 'path')) as $folder) {
            foreach (File::isDirectory($folder) ? File::allFiles($folder) : [] as $file) {
                $expires = @file_get_contents($file->getPathname(), length: self::FIGURES_OF_A_TIME);
                if (is_string($expires) && preg_match('/^\d{10}$/', $expires) === 1 && (int) $expires < time() && @unlink($file->getPathname())) {
                    $forgotten++;
                }
            }
        }

        $this->line("Forgotten: $forgotten.");

        return self::SUCCESS;
    }
}
