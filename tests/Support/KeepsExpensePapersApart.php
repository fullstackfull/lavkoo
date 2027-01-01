<?php

namespace Tests\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** `Storage::fake()` empties one folder that every process without a test token shares, and the papers of a test beside this one with it. */
trait KeepsExpensePapersApart
{
    protected function keepPapersInAFolderOfThisTest(): void
    {
        $folder = sys_get_temp_dir() . '/expenses-' . getmypid() . '-' . bin2hex(random_bytes(6));
        Storage::set('local', Storage::createLocalDriver(['root' => $folder]));
        $this->beforeApplicationDestroyed(static fn (): bool => File::deleteDirectory($folder));
    }
}
