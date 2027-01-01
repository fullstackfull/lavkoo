<?php

namespace App\Services\Geography\Releases;

use RuntimeException;

/**
 * One change of the whole directory at a time, and one package built at a time. The lock is one of the operating system on a file, so a run that is killed gives it back at that moment and the
 * next one goes on without waiting for a time to pass.
 */
final class OneAtATime
{
    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function run(callable $work, string $of = 'directory'): mixed
    {
        $directory = (string) config('geography.directory');
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('The folder of the directory of places cannot be made.');
        }
        $handle = fopen("{$directory}/{$of}.lock", 'cb');
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            throw new AnotherRunException('Another run of the same kind is at work on the directory of places. Nothing was done.');
        }

        try {
            return $work();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
