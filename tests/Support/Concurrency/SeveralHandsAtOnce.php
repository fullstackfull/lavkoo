<?php

namespace Tests\Support\Concurrency;

use Illuminate\Support\Facades\DB;
use Throwable;

/** Several hands on one thing at the same moment, as processes of their own with connections of their own. A database in memory has only one. */
trait SeveralHandsAtOnce
{
    private const HANDS = 4;

    private function needsARealServer(): void
    {
        if (!ConcurrentRunner::available() || !function_exists('pcntl_fork')) {
            $this->markTestSkipped('needs two connections to one database: phpunit.mysql.xml');
        }
    }

    /** @param callable(): bool $work @return int for how many of the hands it answered true */
    private function atOnce(callable $work): int
    {
        DB::disconnect();
        $start = microtime(true) + 1.5;
        $hands = array_map(static function () use ($work, $start): int {
            $hand = pcntl_fork();
            if ($hand !== 0) {
                return $hand;
            }
            DB::reconnect();
            usleep((int) max(0, ($start - microtime(true)) * 1_000_000));
            try {
                $done = $work();
            } catch (Throwable) {
                $done = false;
            }
            // Killed and not ended: a process that ends by itself would print the end of the test run a second time.
            posix_kill(getmypid(), $done ? SIGUSR1 : SIGKILL);
            exit;
        }, range(1, self::HANDS));
        $answers = array_map(static function (int $hand): int {
            pcntl_waitpid($hand, $status);

            return pcntl_wtermsig($status);
        }, $hands);
        DB::reconnect();

        return count(array_keys($answers, SIGUSR1, true));
    }
}
