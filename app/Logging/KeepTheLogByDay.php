<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Handler\StreamHandler;

/**
 * Keeps `laravel.log` one day long: the first line of a new day puts the file aside as `laravel-2026-12-30.log`, and files put aside longer
 * ago than the channel's `days` are removed.
 *
 * The file of today keeps its name, because the panel, the runbooks and the server's own tools read it by that name; the `daily` driver of the
 * framework would write no file of that name at all. A long-running worker follows by itself: the stream handler opens its path again when the
 * file under it is another one.
 *
 * Nothing here may stop a line from being written, so what cannot be renamed or removed stays as it is.
 */
final class KeepTheLogByDay
{
    private const DAYS = 14;

    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            if ($handler instanceof StreamHandler && $handler->getUrl() !== null) {
                $this->putAside(path: $handler->getUrl(), days: (int) config('logging.channels.single.days', self::DAYS));
            }
        }
    }

    /**
     * Done with the rights of the one the log belongs to: the clock may run as root beside a website that runs as somebody else, and a file of
     * root would be closed to the website from midnight on. Where the rights cannot be taken on, the file is left to its owner.
     */
    public function putAside(string $path, int $days): void
    {
        if (!$this->isOfAnEarlierDay(path: $path)) {
            return;
        }

        $owner = (int) @fileowner($path);
        $user = $this->whoRuns();

        if ($user === $owner) {
            $this->change(path: $path, days: $days);

            return;
        }

        if ($user !== 0 || !function_exists('posix_seteuid') || !function_exists('posix_setegid')) {
            return;
        }

        $group = posix_getegid();
        if (!posix_setegid((int) filegroup($path))) {
            return;
        }

        try {
            posix_seteuid($owner) && $this->change(path: $path, days: $days);
        } finally {
            posix_seteuid($user);
            posix_setegid($group);
        }
    }

    /** Some hosts take the functions that say it away, so a file made for the purpose tells it as well. */
    private function whoRuns(): int
    {
        if (function_exists('posix_geteuid')) {
            return posix_geteuid();
        }

        $file = tmpfile();

        return $file === false ? -1 : (int) fstat($file)['uid'];
    }

    private function change(string $path, int $days): void
    {
        if (!$this->isOfAnEarlierDay(path: $path) || ($lock = @fopen(dirname($path) . '/.rotation.lock', 'c')) === false) {
            return;
        }

        // Another request may have done it between the look and the lock.
        if (flock($lock, LOCK_EX | LOCK_NB) && $this->isOfAnEarlierDay(path: $path)) {
            $mode = fileperms($path) & 0775;
            $aside = $this->nameOf(path: $path, day: date('Y-m-d', (int) filemtime($path)));

            if (!file_exists($aside) && @rename($path, $aside)) {
                // Made at once and with the rights its owner and its group had, so that the website finds it open. Everyone else never may write.
                @touch($path) && @chmod($path, $mode);
                $this->removeOlderThan(path: $path, days: $days);
            }
        }

        fclose($lock);
    }

    private function isOfAnEarlierDay(string $path): bool
    {
        clearstatcache(true, $path);
        $written = @filemtime($path);

        return $written !== false && date('Y-m-d', $written) < date('Y-m-d');
    }

    private function nameOf(string $path, string $day): string
    {
        return dirname($path) . '/' . pathinfo($path, PATHINFO_FILENAME) . "-{$day}.log";
    }

    private function removeOlderThan(string $path, int $days): void
    {
        $oldest = $this->nameOf(path: $path, day: date('Y-m-d', strtotime('-' . max(1, $days) . ' days')));

        foreach (glob($this->nameOf(path: $path, day: '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]')) ?: [] as $file) {
            if ($file < $oldest) {
                @unlink($file);
            }
        }
    }
}
