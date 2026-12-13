<?php

namespace Tests\Support;

/**
 * The pristine text of the tracked language files, read ONCE PER PROCESS, and what a test has written into them since.
 *
 * It is a class and not part of {@see RestoresLanguageFiles} because a trait's static property belongs to the class that uses the trait,
 * not to the trait: measured on PHP 8.3, a parent and a child that both `use` it each get their own. 196 classes use it, the seven files
 * are 3.8MB together, and a copy per class would have held up to three quarters of a gigabyte for the length of a run -- where the
 * per-instance copy it replaced was freed after each test. One class, one copy.
 */
final class LanguageFiles
{
    /** Every locale the repository tracks a new-messages file for. */
    private const LOCALES = ['ae', 'bd', 'en', 'es', 'in', 'ks', 'sa'];

    /** @var array<string, string>|null the pristine text of each file */
    private static ?array $copies = null;

    /**
     * The modification time a file is stamped with once it is known to hold the copy this process took.
     *
     * The fast path below reads a file's size and modification time instead of its 3.8MB, and the comment on it used to
     * say that a write "always moves both". It does not. A write that leaves the byte count where it was -- `var_export`
     * normalising a file it added no key to -- moves only the time, and a write that lands in the same WHOLE SECOND as
     * the mark moves neither, because `filemtime()` has no finer resolution. The file then counted as pristine while it
     * held something else, the restore skipped it, and the next test that armed the digest guard was failed for a
     * difference it had not made: measured 2026-12-09 on `tests/Feature/Security` (4,853 tests, one failure),
     * `SocialLoginConfirmationTest` reported `new-messages.php` moving under it, and passed alone.
     *
     * A time in the past that no write can produce makes the fast path sound: `rename()` and `file_put_contents()` both
     * set the time to NOW, so a file still carrying the stamp has not been written since it was stamped.
     */
    private const PRISTINE_AT = 315532800;

    /** @var array<string, int> the size and modification time each file is known to have, so an unchanged file is never read again */
    private static array $sizes = [];

    /** @var array<string, int> */
    private static array $times = [];

    /** @var string|null the working tree this process took its copy of, for the question below */
    private static ?string $directory = null;

    /** @var bool whether this process has already arranged to put the files back if it is killed */
    private static bool $aKillIsHandled = false;

    /**
     * Takes the copy, once.
     *
     * A copy is only taken of a WHOLE file: two test processes may share one working tree, and a copy taken while another process was
     * part-way through a write must never be written back.
     */
    public static function remember(string $directory): void
    {
        if (self::$copies !== null) {
            return;
        }

        // Every locale directory git tracks, not only the three a test was once seen to dirty: a refusal rendered with `lang: bd`
        // rewrites resources/lang/bd/new-messages.php whole (var_export normalisation, 530 lines), and a trait that only remembered
        // en/sa/ae left that in the tree (measured; found by Reviewer B).
        self::$directory = $directory;
        self::announceThisRun();
        self::putTheFilesBackIfThisRunIsKilled();

        self::$copies = [];
        foreach (self::LOCALES as $locale) {
            $path = $directory . "/resources/lang/{$locale}/new-messages.php";
            if (!is_file($path)) {
                continue;
            }
            $contents = (string) file_get_contents($path);
            if (str_starts_with($contents, "<?php\n") && str_ends_with($contents, "];\n")) {
                self::$copies[$path] = $contents;
                self::markPristine($path);
            }
        }
    }

    /**
     * Which keys each file has GAINED since the copy was taken, so that a guard can NAME them rather than report a dirty tree.
     *
     * A file that moved and gained nothing is not reported here, and that is the whole difference between this and
     * {@see self::filesThatMoved()}: a test must never be failed for a write that named no key. It happened -- the guard reported
     * "write 0 key(s)" and named none, which is unanswerable -- whenever a SECOND test process in the same working tree put the file
     * back while this one was between two tests. The restore still needs that file, so the restore reads the other question.
     *
     * @return array<string, non-empty-list<string>> path => the keys it gained
     */
    public static function keysWritten(): array
    {
        return array_filter(self::filesThatMoved());
    }

    /**
     * Which tracked files are not byte for byte the copy this process took, with the keys each has gained -- a list that is empty for a
     * file whose text moved without gaining one. This is what the restore puts back.
     *
     * The common answer is "none", and it is reached without reading a single byte: a file still carrying the stamp
     * {@see self::PRISTINE_AT} puts on it, at the size it had then, has not been written since, and the 3.8MB are read only for a file
     * that no longer carries it. The stamp is what makes that sound -- size and modification time alone do not, as the constant's own
     * comment records.
     *
     * @return array<string, list<string>> path => the keys it gained
     */
    public static function filesThatMoved(): array
    {
        $written = [];
        clearstatcache();

        foreach (self::$copies ?? [] as $path => $contents) {
            if (!is_file($path)) {
                continue;
            }

            if (filesize($path) === self::$sizes[$path] && filemtime($path) === self::$times[$path]) {
                continue;
            }

            $now = (string) file_get_contents($path);
            if ($now === $contents) {
                self::markPristine($path);
                continue;
            }

            $written[$path] = array_values(array_diff(self::keysIn($now), self::keysIn($contents)));
        }

        return $written;
    }

    /** Puts back every file a test wrote to, in one step each, so a reader never sees half a file. */
    public static function restore(): void
    {
        foreach (array_keys(self::filesThatMoved()) as $path) {
            $staging = $path . '.' . getmypid() . '.tmp';
            file_put_contents($staging, self::$copies[$path]);
            chmod($staging, fileperms($path) & 0777);
            rename($staging, $path);
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($path, true);
            }
            self::markPristine($path);
        }
    }

    /**
     * The process ids of OTHER test runs live in the same working tree.
     *
     * Two phpunit processes in one tree share these files, and the guard that names an offending test cannot work there: each sees the
     * other's writes against its own copy and blames whichever of its own tests happens to be in teardown at that moment. Measured on
     * 2026-12-05, running the SQLite suite and the MariaDB suite together in ONE worktree: 31 failures in one run, among them
     * `Unit\Wallet\OneWalletWriterTest`, which reads source files and renders nothing, failed for `address_not_found!`, and eight
     * storefront tests failed for keys of the admin coupon and product forms. The restore is safe either way -- a whole file is replaced
     * -- so this is asked only by the guard that assigns blame.
     *
     * Each run announces itself with a file named after its pid, and removes it on the way out; a file whose process is gone is swept, so
     * a run that was killed does not hold the next one up.
     *
     * @return list<int>
     */
    public static function otherLiveRuns(): array
    {
        $directory = self::liveRunsDirectory();
        $others = [];

        foreach ((array) glob($directory . '/*') as $file) {
            $pid = (int) basename((string) $file);
            if ($pid === 0 || $pid === getmypid()) {
                continue;
            }

            if (self::processIsLive($pid)) {
                if (!self::oneOfUsStartedTheOther($pid)) {
                    $others[] = $pid;
                }

                continue;
            }

            @unlink((string) $file);
        }

        return $others;
    }

    /**
     * Puts the files back when the run is KILLED rather than finished.
     *
     * PHP CLI runs neither a test's `tearDown` nor a `register_shutdown_function` on SIGINT or SIGTERM, so the one state a run
     * stopped by hand leaves behind is the writes of the test it was in the middle of. Measured 2026-12-13: a 461-file run stopped
     * by hand left three validator keys in `en/new-messages.php`, and the next run's `setUp` put them back -- which is why the
     * tree looked clean afterwards and why this was nearly filed as a gap in the restore. The restore has no gap. The WINDOW is
     * the cost: a commit made while those keys sit in the tree carries them, `language-files-unchanged` then fails the head that
     * was pushed, and a key a test invented becomes indistinguishable from one a feature added -- the same trap that cost two CI
     * rounds in one day.
     *
     * The handler restores, puts the default disposition back and re-raises, so the process still dies of the signal it was sent
     * and the status a caller reads is the one the kill meant; it does not turn a kill into a clean exit. pcntl is not everywhere
     * -- CI's PHP need not have it -- and its absence is no error here: it only means a killed run leaves what it always left.
     * SIGKILL is handled by nothing, by design, and nothing here pretends otherwise.
     */
    private static function putTheFilesBackIfThisRunIsKilled(): void
    {
        if (self::$aKillIsHandled || !function_exists('pcntl_async_signals') || !function_exists('pcntl_signal')) {
            return;
        }

        self::$aKillIsHandled = true;
        pcntl_async_signals(true);

        foreach ([SIGINT, SIGTERM] as $signal) {
            pcntl_signal($signal, static function (int $signal): void {
                self::restore();
                pcntl_signal($signal, SIG_DFL);

                if (function_exists('posix_kill') && function_exists('posix_getpid')) {
                    posix_kill(posix_getpid(), $signal);
                }

                exit(128 + $signal);
            });
        }
    }

    /** Announces this process in the tree it is testing, once, and takes the announcement back when it ends however it ends. */
    private static function announceThisRun(): void
    {
        $directory = self::liveRunsDirectory();
        if (!is_dir($directory)) {
            @mkdir($directory, 0777, true);
        }

        $announcement = $directory . '/' . getmypid();
        @file_put_contents($announcement, (string) self::$directory);
        register_shutdown_function(static fn (): bool => @unlink($announcement));
    }

    /** Outside the working tree, because a file inside it would be the very dirt this class exists to keep out. */
    private static function liveRunsDirectory(): string
    {
        return sys_get_temp_dir() . '/lavkoo-test-runs-' . md5((string) self::$directory);
    }

    /**
     * Is this run and the other one the same run, in two processes?
     *
     * {@see \Tests\Unit\Ci\CiLanguageFilesStayUnchangedTest} proves the naming switch by STARTING a phpunit of its own on a fixture in
     * this same tree, and a suite that deliberately starts a child must not be stopped for it: the child's write is the thing being
     * measured and the parent is waiting for it. So a run related to this one by descent is not a competitor. Two runs with no such
     * relation -- one worktree, two engines -- are, and are what the refusal is for.
     */
    private static function oneOfUsStartedTheOther(int $pid): bool
    {
        return in_array($pid, self::ancestorsOf(getmypid()), true) || in_array(getmypid(), self::ancestorsOf($pid), true);
    }

    /**
     * @return list<int> every process above this one, up to the first that cannot be read
     */
    private static function ancestorsOf(int $pid): array
    {
        $ancestors = [];

        while (($parent = self::parentOf($pid)) !== null && $parent > 1 && !in_array($parent, $ancestors, true)) {
            $ancestors[] = $parent;
            $pid = $parent;
        }

        return $ancestors;
    }

    /** The fourth field of `/proc/<pid>/stat`, read past the comm field, which may itself hold spaces and brackets. */
    private static function parentOf(int $pid): ?int
    {
        $stat = @file_get_contents('/proc/' . $pid . '/stat');
        if ($stat === false || ($afterComm = strrpos($stat, ') ')) === false) {
            return null;
        }

        $fields = explode(' ', substr($stat, $afterComm + 2));

        return isset($fields[1]) ? (int) $fields[1] : null;
    }

    /** `/proc` first: it answers for a process this one may not signal, and every engine of this suite runs on Linux. */
    private static function processIsLive(int $pid): bool
    {
        if (is_dir('/proc/' . $pid)) {
            return true;
        }

        return function_exists('posix_kill') && posix_kill($pid, 0);
    }

    private static function markPristine(string $path): void
    {
        @touch($path, self::PRISTINE_AT);
        clearstatcache(true, $path);
        self::$sizes[$path] = (int) filesize($path);
        // The stamp as it was ASKED for, and not as it reads back: in a tree where the time could not be set, no file ever matches,
        // so every file's bytes are read and the answer is slow instead of wrong.
        self::$times[$path] = self::PRISTINE_AT;

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }

    /**
     * The keys of a language file, read from its text rather than by including it: a file this process has already included is answered
     * from OPcache, and the whole point here is to read what is on disk now.
     *
     * Either quote style: translate() writes every key through var_export, which single-quotes it, but `bd` and `in` still hold the
     * double-quoted rows they were first written with -- so a regex that read only one style saw the whole file change the moment one key
     * was appended and the file was rewritten normalised, and reported 377 new keys instead of one (measured).
     *
     * @return list<string>
     */
    private static function keysIn(string $contents): array
    {
        preg_match_all('/^\t([\'"])((?:\\\\.|(?!\1).)*)\1 => /m', $contents, $matches);

        return array_map(
            static fn (string $key): string => str_replace(['\\\'', '\\"', '\\\\'], ["'", '"', '\\'], $key),
            $matches[2],
        );
    }
}
