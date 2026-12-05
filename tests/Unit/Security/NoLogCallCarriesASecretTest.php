<?php

namespace Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;

/**
 * No log call anywhere in the application records a secret.
 *
 * **Why this exists beside `OtpLoggingTest`, which is not replaced.** That test pins THREE named files -- the vendor password reset, the
 * Zender gateway and the admin screen that sends through it -- and says so in its own docblock, because those are the places that once
 * wrote a code. It is a ban on a regression in three files. It is not a census, so a log call added anywhere else in 3139 files is
 * outside it, and "whoever can read the log could then reset the password of the account" is not a property of three files.
 *
 * This reads every `Log::` and `logger()` call in `app/` and `Modules/` and asks two questions of each: does a context KEY name a
 * secret, and does a VALUE expression name one. It needs no list of blessed files, which is the point: the fix for a call this test
 * names is to stop logging the secret, not to add the file here.
 *
 * **What the census found, 2026-12-04:** 136 log calls across 3139 files, 108 distinct context keys, and not one secret recorded.
 *
 * Those figures took three attempts, and the two wrong ones are the reason this scan is written the way it is. A first pass looking
 * only for a `T_STRING` of `Log` reported 128 calls -- it was blind to the 14 written with a qualified name, because PHP 8 reads
 * `\Illuminate\Support\Facades\Log` as ONE token. A second pass that knew those tokens reported 197, because `use
 * Illuminate\Support\Facades\Log;` carries the same token as a call and has no parenthesis of its own, so the walk ran on to
 * whatever `(` came next and read unrelated code as the call's text. Both mistakes were caught by MUTATING this test rather than by
 * reading it: a `['password' => ...]` call injected with a qualified name went unseen and the test stayed green.
 * The only call carrying any secret material was `app/Services/DeliverySyriaService.php:190`, which logged the first six characters of a
 * bearer token, the whole parcel body (a customer's name, phone and address) and a hardcoded Syrian URL -- in a class NOTHING
 * references, which the 2026-11-12 discovery had already recorded as dormant legacy code beside a live `App\Services\DeliverySyria\`
 * client that makes no log call at all. It is deleted in the same commit as this test, which is why this test is green rather than
 * carrying an exception for it.
 *
 * The two calls in `ZenderOtpService` that hand `$otp` to {@see \App\Services\Security\LoggableMessagingPayload} are the right pattern
 * and are allowed by name: the code is passed IN ORDER TO BE REMOVED from the gateway's echoed response, which that class's own unit
 * test measures. An allowance for one redaction helper is not an allow-list of files.
 */
final class NoLogCallCarriesASecretTest extends TestCase
{
    /**
     * Words that are never innocuous ANYWHERE in a context key: `otp_attempt`, `attempt_otp` and `otp` are all the same thing.
     */
    private const NEVER_IN_A_KEY = ['otp', 'password', 'passwd', 'secret', 'cvv', 'cvc'];

    /**
     * Words banned where the key ENDS with them, because the key then names that thing: `access_token` is a token and `token_exists` is
     * a boolean. A key is read as its underscore, dot and dash separated tokens, so `shipping_method_id` does not carry `pin` and
     * `mapping_id` does not either -- a substring match would say both do, which is how a scan of this kind goes wrong.
     */
    private const NOT_AS_THE_LAST_WORD = ['token', 'authorization', 'bearer', 'credential', 'credentials', 'signature', 'apikey', 'pan'];

    /** The one class whose job is to take a secret so it can take it OUT of what is logged. */
    private const REDACTION_HELPER = 'LoggableMessagingPayload';

    /** A floor under the scan: a reader that finds a handful of calls has stopped working and must fail rather than pass. */
    private const FEWEST_CALLS_THAT_MEANS_IT_IS_READING = 100;

    private const FEWEST_FILES_THAT_MEANS_IT_IS_READING = 2500;

    public function test_no_context_key_of_any_log_call_names_a_secret(): void
    {
        $calls = $this->everyLogCall();
        $named = [];

        foreach ($calls as $call) {
            foreach ($this->contextKeysOf($call['call']) as $key) {
                if ($this->keyNamesASecret($key)) {
                    $named[] = "{$call['file']}:{$call['line']}  key '{$key}'";
                }
            }
        }

        $this->assertSame([], $named);
    }

    public function test_no_value_handed_to_a_log_call_names_a_secret(): void
    {
        $named = [];

        foreach ($this->everyLogCall() as $call) {
            if (str_contains($call['call'], self::REDACTION_HELPER)) {
                continue;
            }

            foreach ([...self::NEVER_IN_A_KEY, ...self::NOT_AS_THE_LAST_WORD] as $word) {
                if (preg_match('/\$[A-Za-z_]*' . $word . '[A-Za-z_]*\b|->\s*[A-Za-z_]*' . $word . '[A-Za-z_]*\b/i', $call['call']) === 1) {
                    $named[] = "{$call['file']}:{$call['line']}  a value naming '{$word}'";

                    break;
                }
            }
        }

        $this->assertSame([], $named);
    }

    /** The scan is reading the application, not an empty set -- without this the two cases above could pass on nothing. */
    public function test_the_scan_is_reading_the_application(): void
    {
        $this->assertGreaterThanOrEqual(self::FEWEST_FILES_THAT_MEANS_IT_IS_READING, count($this->everyPhpFile()));
        $this->assertGreaterThanOrEqual(self::FEWEST_CALLS_THAT_MEANS_IT_IS_READING, count($this->everyLogCall()));
    }

    /**
     * The classifier that tells a call from a mention, proven against both -- because the application contains only one of them.
     *
     * @return void
     */
    public function test_the_scan_knows_a_call_from_a_mention(): void
    {
        $shapes = [
            ['<?php use Illuminate\Support\Facades\Log;', false, 'an import'],
            ['<?php $app->bind(Log::class, fn () => null);', false, 'a class name handed to something that opens a bracket'],
            ['<?php function write(Log $log) {}', false, 'a type hint'],
            ['<?php $logger = Log::class;', false, 'a class name assigned'],
            ['<?php Log::warning("x");', true, 'a call'],
            ['<?php \Illuminate\Support\Facades\Log::info("x");', true, 'a call written with a qualified name'],
            ['<?php Facades\Log::info("x");', true, 'a call written with a partly qualified name'],
            ['<?php logger("x");', true, 'the helper function'],
        ];

        foreach ($shapes as [$code, $isACall, $what]) {
            $tokens = token_get_all($code);
            $read = false;

            foreach ($tokens as $position => $token) {
                if ($this->isTheLogger($token) && $this->isACallAndNotAnImport($tokens, $position)) {
                    $read = true;
                }
            }

            $this->assertSame($isACall, $read, $what);
        }
    }

    /** Whether a context key names a secret, reading the key as its own words rather than as a run of characters. */
    private function keyNamesASecret(string $key): bool
    {
        $words = preg_split('/[_.\-]+/', strtolower($key)) ?: [];

        if (array_intersect($words, self::NEVER_IN_A_KEY) !== []) {
            return true;
        }

        return in_array(end($words), self::NOT_AS_THE_LAST_WORD, true);
    }

    /** @return list<string> every quoted array key the call text passes, at any depth */
    private function contextKeysOf(string $call): array
    {
        preg_match_all('/[\'"]([A-Za-z0-9_.\-]{1,40})[\'"]\s*=>/', $call, $matches);

        return $matches[1];
    }

    /**
     * Every log call in the application, read with a brace-balanced walk of the tokens rather than with a regex.
     *
     * A regex that stops at the first `);` cuts a call short wherever its context holds a nested array or a call of its own, and the
     * part it cuts off is exactly where a secret would sit.
     *
     * @return list<array{file: string, line: int, call: string}>
     */
    private function everyLogCall(): array
    {
        static $calls = null;

        if ($calls !== null) {
            return $calls;
        }

        $calls = [];

        foreach ($this->everyPhpFile() as $path) {
            $tokens = token_get_all((string) file_get_contents($path));
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                if (!$this->isTheLogger($tokens[$i]) || !$this->isACallAndNotAnImport($tokens, $i)) {
                    continue;
                }

                $text = '';
                $depth = 0;
                $open = false;

                for ($j = $i; $j < $count; $j++) {
                    $piece = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                    $text .= $piece;

                    if ($piece === '(') {
                        $depth++;
                        $open = true;
                    } elseif ($piece === ')' && --$depth === 0 && $open) {
                        break;
                    } elseif (!$open && $piece === ';') {
                        break;
                    }
                }

                if ($open) {
                    $calls[] = ['file' => $this->relative($path), 'line' => $tokens[$i][2], 'call' => $text];
                }
            }
        }

        return $calls;
    }

    /**
     * Whether this logger token is being CALLED here, rather than imported or named.
     *
     * `use Illuminate\Support\Facades\Log;` carries the same token as a call does, and it has no parenthesis of its own -- so a walk
     * that simply runs forward to the next `(` swallows whatever code happens to follow the import. Measured on this tree with BOTH
     * defences off: 197 "log calls" where there are 136, and the text read for each was arbitrary code from further down the file,
     * which can hide a secret as easily as invent one. So a call has to look like a call: `Log::warning(`, or `logger(`.
     *
     * The walk's own stop at a `;` reached before any `(` is the other defence, and it alone answers every import in the application
     * today: removing just this helper still reports 136. What it answers that the `;` stop does not is `Log::class` handed to
     * something that DOES open a parenthesis -- `$app->bind(Log::class, fn () => null)` -- where the walk would balance the closure's
     * own brackets and read that code as a log call's text. No site of this tree has that shape, so the thing that proves this helper
     * answers it is `test_the_scan_knows_a_call_from_a_mention` and not the application happening not to contain one.
     *
     * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function isACallAndNotAnImport(array $tokens, int $at): bool
    {
        $next = $this->tokenAfter($tokens, $at);

        if ($next === null) {
            return false;
        }

        if ($next === '(') {
            return true;
        }

        if (!is_array($next) || $next[0] !== T_DOUBLE_COLON) {
            return false;
        }

        $method = $this->tokenAfter($tokens, $at, 2);

        return is_array($method) && $method[0] === T_STRING;
    }

    /**
     * The next significant token after a position, skipping whitespace and comments.
     *
     * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
     * @return array{0: int, 1: string, 2: int}|string|null
     */
    private function tokenAfter(array $tokens, int $at, int $howMany = 1): array|string|null
    {
        $count = count($tokens);
        $seen = 0;

        for ($i = $at + 1; $i < $count; $i++) {
            if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            if (++$seen === $howMany) {
                return $tokens[$i];
            }
        }

        return null;
    }

    /**
     * Whether this token is the logger being called.
     *
     * It is not enough to look for a `T_STRING` of `Log`: PHP 8 reads `\Illuminate\Support\Facades\Log` and `Facades\Log` as ONE
     * token each (`T_NAME_FULLY_QUALIFIED`, `T_NAME_QUALIFIED`), so a scan that only knows `T_STRING` is blind to every call written
     * with a qualified name. The mutations that proved this test has teeth are what found that: a `['password' => ...]` call injected
     * as `\Illuminate\Support\Facades\Log::info()` went unseen, and the test passed.
     *
     * @param array{0: int, 1: string, 2: int}|string $token
     */
    private function isTheLogger(array|string $token): bool
    {
        if (!is_array($token)) {
            return false;
        }

        $kinds = [T_STRING];

        foreach (['T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED', 'T_NAME_RELATIVE'] as $name) {
            if (defined($name)) {
                $kinds[] = constant($name);
            }
        }

        if (!in_array($token[0], $kinds, true)) {
            return false;
        }

        $segments = explode('\\', $token[1]);

        return in_array(end($segments), ['Log', 'logger'], true);
    }

    /** @return list<string> */
    private function everyPhpFile(): array
    {
        static $files = null;

        if ($files !== null) {
            return $files;
        }

        $files = [];

        foreach (['app', 'Modules'] as $directory) {
            $walk = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->root() . '/' . $directory, FilesystemIterator::SKIP_DOTS),
            );

            foreach ($walk as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private function relative(string $path): string
    {
        return str_replace($this->root() . '/', '', $path);
    }
}
