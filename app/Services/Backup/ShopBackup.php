<?php

namespace App\Services\Backup;

use App\Services\Monitoring\Operations\MonitoringJournal;
use App\Services\Monitoring\Support\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * A locked copy of the database, with the list of the uploaded files, in a folder outside the shop.
 *
 * The dump is taken by the same scripts a release uses (`resources/backup-tools`, level with `scripts/deploy`): one consistent reading, no table
 * locked, checked to its last line. The uploaded files themselves are NOT in the copy, only their names, sizes and dates.
 *
 * Every file it writes carries the name of the database, and it sees no other: several shops of one hosting account may share a folder.
 */
class ShopBackup
{
    private const NAME = 'shop-backup-';

    private const WORK = '.shop-backup-work-';

    private const RESTORE_WORK = '.shop-restore-work-';

    private const UPLOADS = 'uploaded-files.tsv.gz';

    /** What `restore-backup.sh` says of a table that is whole and into which the open shop wrote while the copy was taken. */
    private const WAS_OPEN = ': the shop was open';

    /** A copy that fails is tried again the next hour, and after this many times the next day. */
    private const TRIES = 3;

    public function __construct(
        private readonly BackupPlan $plan,
        private readonly MonitoringJournal $journal,
    ) {
    }

    /** Whether the last moment of the plan went by without a good copy and without too many bad ones. */
    public function isDue(): bool
    {
        $since = $this->plan->lastMoment()->copy()->utc();
        $statuses = DB::connection(config('monitoring.connection'))->table('monitoring_backups')
            ->where('kind', 'database')->where('started_at', '>=', $since->toDateTimeString())
            ->get(['status', 'destination'])
            ->filter(fn (object $row): bool => dirname((string) $row->destination) === $this->plan->directory() && $this->dateIn(name: basename((string) $row->destination)) !== null)
            ->pluck('status');

        return !$statuses->contains('success') && $statuses->count() < self::TRIES;
    }

    /** @return array{ok: bool, path: ?string, size: ?int, removed: int, error: ?string, outside_error: ?string, recorded: bool} */
    public function take(): array
    {
        $began = Clock::now();
        $path = $this->plan->directory() . '/' . $this->prefix() . $began->format('Ymd_His') . '.sealed';
        $removed = 0;
        $outsideError = null;

        try {
            $lock = $this->lock();
            $this->seal(path: $path);
            $error = null;
            // The copy is good from here on: what goes wrong now is told beside it and never makes it a failed one.
            $removed = $this->removeOld();
            $outsideError = $this->plan->goesOutside() ? $this->failureOfSending(path: $path) : null;
        } catch (Throwable $exception) {
            $error = Str::limit(trim($exception->getMessage()), 400);
        } finally {
            if (isset($lock) && is_resource($lock)) {
                fclose($lock);
            }
        }

        clearstatcache();
        $size = is_file($path) ? (int) filesize($path) : null;
        $recorded = $this->journal->recordBackup([
            'kind' => 'database',
            'status' => $error === null ? 'success' : 'failed',
            'destination' => $path,
            'size_bytes' => $size,
            'duration' => (int) $began->diffInSeconds(Clock::now(), true),
            'started_at' => $began->toDateTimeString(),
            'error' => $error,
            'outside_error' => $outsideError,
        ]);

        return ['ok' => $error === null, 'path' => $size === null ? null : $path, 'size' => $size, 'removed' => $removed, 'error' => $error, 'outside_error' => $outsideError, 'recorded' => $recorded['ok']];
    }

    /** The newest good copy, while it stands here and the outside storage has not got it. */
    private function owedOutside(): ?object
    {
        $newest = DB::connection(config('monitoring.connection'))->table('monitoring_backups')
            ->where('kind', 'database')->where('status', 'success')->orderByDesc('started_at')->orderByDesc('id')->first(['id', 'destination', 'error']);

        return $newest !== null && !empty($newest->error) && $this->plan->goesOutside()
            && $this->dateIn(name: basename((string) $newest->destination)) !== null && is_file((string) $newest->destination) ? $newest : null;
    }

    /**
     * Sends the newest copy outside again where that failed, instead of taking another one.
     *
     * @return array{sent: bool, error: ?string}
     */
    public function sendWhatIsOwed(): array
    {
        $owed = $this->owedOutside();

        if ($owed === null) {
            return ['sent' => false, 'error' => null];
        }

        try {
            $lock = $this->lock();
            $error = $this->failureOfSending(path: $owed->destination);
            DB::connection(config('monitoring.connection'))->table('monitoring_backups')->where('id', $owed->id)->update(['error' => $error, 'updated_at' => Clock::stamp()]);
        } catch (Throwable $exception) {
            $error = Str::limit(trim($exception->getMessage()), 400);
        } finally {
            if (isset($lock) && is_resource($lock)) {
                fclose($lock);
            }
        }

        return ['sent' => $error === null, 'error' => $error];
    }

    /**
     * Puts a copy into a database that is named and holds nothing.
     *
     * @return array{report: string, counts_moved: bool, missing_files: int, listed_files: int}
     */
    public function restore(string $from, string $database, #[\SensitiveParameter] string $key): array
    {
        $this->refuseUnlessEmpty(database: $database);
        $work = $this->workIn(directory: dirname(realpath($from) ?: $from), prefix: self::RESTORE_WORK);

        try {
            $this->unpack(from: $from, into: $work, key: $key);
            $loading = $this->process(command: ['bash', $this->tool('restore-backup.sh'), '--backup=' . $work, '--app=' . $this->shop(), '--database=' . $database, '--other-database']);

            // It ends well only when every table holds the rows the dump holds, so whatever else it says is a trial that failed.
            if ($loading->run() !== 0) {
                $this->rememberTheTrial(from: $from, result: $why = $this->lastLines(process: $loading), failed: true);
                preg_match_all('/^(?:  (?:DIFFERS|EMPTY) |[<>] ).*$/m', $loading->getOutput() . "\n" . $loading->getErrorOutput(), $numbers);

                throw new RuntimeException(implode("\n", ['', ...$numbers[0], $why]));
            }

            $files = $this->uploadsMissingFrom(list: $work . '/' . self::UPLOADS);
        } finally {
            File::deleteDirectory($work);
        }

        $this->rememberTheTrial(from: $from, result: 'restored into ' . $database);

        return ['report' => trim($loading->getOutput()), 'counts_moved' => str_contains($loading->getOutput(), self::WAS_OPEN), ...$files];
    }

    /** @return resource */
    private function lock()
    {
        $lock = fopen($this->plan->directory() . '/.' . $this->prefix() . 'lock', 'c');

        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('another copy is being taken at this moment');
        }

        // Nobody else is at work here now, so what stands about was left by a run that was killed, and it is not locked.
        foreach (scandir($this->plan->directory()) ?: [] as $name) {
            $path = $this->plan->directory() . '/' . $name;

            $isWork = preg_match('/^' . preg_quote($this->workPrefix(), '/') . '[0-9a-f]{12}$/', $name) === 1;
            // A restore asks for no lock, so only one that began the day before is surely over.
            $isOldRestore = str_starts_with($name, self::RESTORE_WORK) && (int) @filemtime($path) < time() - 86400;

            if ($isWork || $isOldRestore) {
                File::deleteDirectory($path);
            } elseif (str_ends_with($name, '.part') && $this->dateIn(name: substr($name, 0, -5)) !== null) {
                @unlink($path);
            }
        }

        return $lock;
    }

    private function seal(string $path): void
    {
        $key = $this->plan->key() ?? throw new RuntimeException('the key that locks the copies is missing');
        $work = $this->workIn(directory: $this->plan->directory(), prefix: $this->workPrefix());

        try {
            $this->run(command: ['bash', $this->tool('backup.sh'), '--app=' . $this->shop(), '--to=' . $work, '--db-only']);
            $taken = (glob($work . '/*', GLOB_ONLYDIR) ?: [])[0] ?? throw new RuntimeException('the dump was not found where it was written');
            $this->listUploads(into: $taken . '/' . self::UPLOADS);

            $packed = new Process(['tar', '-cf', '-', '-C', $taken, '.'], timeout: null);
            $packed->start();
            SealedFile::write(path: $path . '.part', content: $packed->getIterator(Process::ITER_SKIP_ERR), key: $key);

            if ($packed->wait() !== 0) {
                throw new RuntimeException('the copy could not be packed: ' . $this->lastLines(process: $packed));
            }

            foreach (SealedFile::read(path: $path . '.part', key: $key) as $piece) {
                // Read to its end: a copy that does not open is no copy.
            }

            rename($path . '.part', $path) || throw new RuntimeException('the copy could not be given its name');
        } finally {
            File::deleteDirectory($work);
            if (is_file($path . '.part')) {
                unlink($path . '.part');
            }
        }
    }

    /** Copies older than the plan keeps them, here and outside; the newest one stays however old it is. */
    private function removeOld(): int
    {
        $old = $this->tooOld(names: scandir($this->plan->directory()) ?: []);

        return count(array_filter($old, fn (string $name): bool => @unlink($this->plan->directory() . '/' . $name)));
    }

    private function failureOfSending(string $path): ?string
    {
        if (!$this->plan->outsideIsSetUp()) {
            return 'its access is not written into .env yet (BACKUP_S3_KEY, BACKUP_S3_SECRET, BACKUP_S3_BUCKET)';
        }

        try {
            $this->sendOutside(path: $path);

            return null;
        } catch (Throwable $exception) {
            return Str::limit(trim($exception->getMessage()), 400);
        }
    }

    private function sendOutside(string $path): void
    {
        $name = basename($path);
        $file = fopen($path, 'rb');

        try {
            $disk = Storage::disk($this->plan->outsideDisk());
            $arrived = $disk->writeStream($name, $file) && $disk->size($name) === filesize($path);
        } catch (Throwable $exception) {
            throw new RuntimeException('the copy on this server is good, the one outside failed: ' . $exception->getMessage(), previous: $exception);
        } finally {
            is_resource($file) && fclose($file);
        }

        if (!$arrived) {
            throw new RuntimeException('the copy on this server is good, the one outside did not arrive whole');
        }

        try {
            $disk->delete($this->tooOld(names: array_map(basename(...), $disk->files())));
        } catch (Throwable $exception) {
            // The copy arrived; what is too old there is asked for again after the next one.
            report($exception);
        }
    }

    /**
     * @param array<int, string> $names
     * @return list<string> those of this shop alone
     */
    private function tooOld(array $names): array
    {
        $dated = [];

        foreach ($names as $name) {
            if (($date = $this->dateIn(name: $name)) !== null) {
                $dated[$name] = $date;
            }
        }

        arsort($dated);
        $limit = Clock::now()->subDays($this->plan->keepDays())->format('Ymd_His');

        return array_keys(array_filter(array_slice($dated, 1, null, true), static fn (string $taken): bool => $taken < $limit));
    }

    /** When a copy of THIS shop was taken, by its name, and null for every other file. */
    private function dateIn(string $name): ?string
    {
        return preg_match('/^' . preg_quote($this->prefix(), '/') . '(\d{8}_\d{6})\.sealed$/', $name, $match) === 1 ? $match[1] : null;
    }

    private function prefix(): string
    {
        return self::NAME . $this->nameOfTheShop() . '-';
    }

    private function workPrefix(): string
    {
        return self::WORK . $this->nameOfTheShop() . '-';
    }

    private function nameOfTheShop(): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', basename((string) config('database.connections.' . config('database.default') . '.database'))), '-') ?: 'shop';
    }

    /** Name, size and time of every uploaded file, so that after a loss it is known which are missing. */
    private function listUploads(string $into): void
    {
        $list = gzopen($into, 'wb6') ?: throw new RuntimeException('the list of the uploaded files could not be written');

        foreach ($this->uploads() as $name => [$size, $time]) {
            gzwrite($list, addcslashes($name, "\0..\37\\") . "\t{$size}\t{$time}\n");
        }

        gzclose($list);
    }

    /** @return iterable<string, array{0: int, 1: int}> */
    private function uploads(): iterable
    {
        $root = storage_path('app');

        foreach (['public', 'private'] as $folder) {
            if (!is_dir("{$root}/{$folder}")) {
                continue;
            }

            $seen = [realpath("{$root}/{$folder}") => true];
            // A folder may be a link to a bigger disk. Each is entered once, or a link to a folder above itself would be followed for ever.
            $within = new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator("{$root}/{$folder}", RecursiveDirectoryIterator::SKIP_DOTS | RecursiveDirectoryIterator::FOLLOW_SYMLINKS),
                static function (SplFileInfo $file) use (&$seen): bool {
                    $stands = $file->isDir() ? $file->getRealPath() : null;
                    $isNew = $stands === null || !isset($seen[$stands]);
                    $stands === null || $seen[$stands] = true;

                    return $isNew;
                },
            );
            $files = new RecursiveIteratorIterator($within, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);

            foreach ($files as $file) {
                if ($file->isFile()) {
                    yield substr($file->getPathname(), strlen($root) + 1) => [(int) $file->getSize(), (int) $file->getMTime()];
                }
            }
        }
    }

    /** @return array{missing_files: int, listed_files: int} */
    private function uploadsMissingFrom(string $list): array
    {
        $missing = 0;
        $listed = 0;
        $lines = is_file($list) ? gzopen($list, 'rb') : false;

        while ($lines !== false && ($line = gzgets($lines)) !== false) {
            $listed++;
            $missing += is_file(storage_path('app') . '/' . stripcslashes(explode("\t", $line)[0])) ? 0 : 1;
        }

        return ['missing_files' => $missing, 'listed_files' => $listed];
    }

    private function unpack(string $from, string $into, #[\SensitiveParameter] string $key): void
    {
        $complaints = tmpfile();
        $tar = proc_open(['tar', '-xf', '-', '--no-same-owner', '-C', $into], [['pipe', 'r'], ['file', '/dev/null', 'w'], $complaints], $pipes);

        if (!is_resource($tar)) {
            throw new RuntimeException("'tar' cannot be started on this server");
        }

        try {
            foreach (SealedFile::read(path: $from, key: $key) as $piece) {
                if (@fwrite($pipes[0], $piece) !== strlen($piece)) {
                    break;
                }
            }
        } finally {
            fclose($pipes[0]);
            $ended = proc_close($tar);
        }

        if ($ended !== 0) {
            rewind($complaints);
            throw new RuntimeException('the copy could not be unpacked: ' . Str::limit(trim((string) stream_get_contents($complaints)), 300));
        }
    }

    private function refuseUnlessEmpty(string $database): void
    {
        if (preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $database) !== 1) {
            throw new RuntimeException('the name of the database has characters that are not passed on');
        }

        $connection = DB::connection();

        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('a copy goes back into MySQL or MariaDB only');
        }

        if ($connection->selectOne('select count(*) as found from information_schema.schemata where schema_name = ?', [$database])->found == 0) {
            throw new RuntimeException("there is no database '{$database}' that this shop may use: create an empty one first");
        }

        $holds = (int) $connection->selectOne(
            'select (select count(*) from information_schema.tables where table_schema = ?) + (select count(*) from information_schema.routines where routine_schema = ?)
                + (select count(*) from information_schema.events where event_schema = ?) as holds',
            [$database, $database, $database],
        )->holds;

        if ($holds > 0) {
            throw new RuntimeException("the database '{$database}' is not empty ({$holds} things stand in it), and a copy never replaces anything. Nothing was changed");
        }
    }

    private function rememberTheTrial(string $from, string $result, bool $failed = false): void
    {
        try {
            $copy = DB::connection(config('monitoring.connection'))->table('monitoring_backups')->where('destination', 'like', '%/' . basename($from))->where('status', 'success')->value('id');

            if ($copy !== null) {
                $this->journal->recordRestoreTest(backupId: (int) $copy, failed: $failed, result: $result);
            }
        } catch (Throwable) {
            // On a new server there may be nothing to write it into yet, and the copy is back all the same.
        }
    }

    private function workIn(string $directory, string $prefix): string
    {
        $work = $directory . '/' . $prefix . bin2hex(random_bytes(6));

        if (!@mkdir($work, 0700)) {
            throw new RuntimeException("no folder can be made in {$directory}");
        }

        return $work;
    }

    /** @param list<string> $command */
    private function run(array $command): void
    {
        $process = $this->process(command: $command);

        if ($process->run() !== 0) {
            throw new RuntimeException($this->lastLines(process: $process));
        }
    }

    /** @param list<string> $command */
    private function process(array $command): Process
    {
        // The scripts look for `php` by its name: they get the one this command runs on.
        return new Process($command, env: ['PATH' => dirname(PHP_BINARY) . ':' . (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin')], timeout: null);
    }

    private function lastLines(Process $process): string
    {
        $said = array_filter(explode("\n", trim($process->getErrorOutput()) ?: trim($process->getOutput())), static fn (string $line): bool => !preg_match('/^[<>] |stopped unexpectedly|unfinished backup in/', $line));

        return Str::limit(implode(' ', array_slice($said, -3)), 300) ?: 'a program of the server ended with ' . $process->getExitCode();
    }

    private function tool(string $name): string
    {
        return resource_path('backup-tools/' . $name);
    }

    /** The folder whose `.env` names the database. */
    private function shop(): string
    {
        return app()->environmentPath();
    }
}
