<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * One reader answers "what HTTP status does this caught exception mean", and nothing works it out again.
 *
 * `Controller::errorResponse(string $message, int $status)` declares an int. Forty-eight catch blocks across the six
 * controllers of the AI module each computed that int themselves with `$e->getCode() > 0 ? $e->getCode() : 500`, and a
 * `QueryException` carries a STRING SQLSTATE as its code: '42S02' satisfies `> 0` under PHP's loose comparison while
 * failing `is_int()`, so the string reached a parameter typed `int` and the catch block raised a `TypeError` instead of
 * returning the JSON refusal it was written for. Measured live on 2026-12-18 at
 * `API/V3/AIAuctionProductController.php:74` and `:157`.
 *
 * `Modules\AI\app\Traits\AnswersACaughtException` is now the only place that asks, and the only caller of
 * `errorResponse()`. This census is what stops a 49th hand-written copy: it counts the call sites rather than trusting
 * that nobody adds one, and it fails with the file and line of any new reader of an exception's code.
 *
 * The token walk skips comments and strings, so the prose above -- which quotes the broken ternary on purpose -- is not
 * itself a finding.
 */
class EveryRefusalFromACaughtExceptionComesFromTheOneReaderTest extends TestCase
{
    private const THE_READER = 'Modules/AI/app/Traits/AnswersACaughtException.php';

    /** The controllers whose every handler is a try/catch around one AI call. */
    private const THE_CONTROLLERS = [
        'Modules/AI/app/Http/Controllers/API/V3/AIAuctionProductController.php',
        'Modules/AI/app/Http/Controllers/API/V3/AIProductController.php',
        'Modules/AI/app/Http/Controllers/Vendor/AIProductController.php',
        'Modules/AI/app/Http/Controllers/Vendor/AIAuctionProductController.php',
        'Modules/AI/app/Http/Controllers/Admin/AIProductController.php',
        'Modules/AI/app/Http/Controllers/Admin/Blog/AIBlogController.php',
    ];

    /**
     * Reading an exception's code is not forbidden; working a response status out of it is. Each entry states why the
     * read is sound, and a line that moves is a prompt to read it again.
     */
    private const DECLARED_READS_OF_AN_EXCEPTIONS_CODE = [
        // printed into an operator's readiness report, never used as a status
        'app/Services/Fulfillment/Readiness/Staging/OutboundAudit.php:56',
        // the one reader itself, which checks is_int() and the HTTP range before trusting it
        'Modules/AI/app/Traits/AnswersACaughtException.php:53',
        // The reply of the mail host (535: the sign-in was refused), which chooses a sentence and is nobody's status.
        'app/Services/MailService.php:71',
    ];

    private const WHERE_PHP_LIVES = ['app', 'routes', 'config', 'bootstrap', 'Modules'];

    public function test_the_one_reader_is_in_the_tree(): void
    {
        $this->assertFileExists($this->path(self::THE_READER));
    }

    public function test_every_controller_of_the_module_uses_the_one_reader(): void
    {
        foreach (self::THE_CONTROLLERS as $controller) {
            $source = file_get_contents($this->path($controller));

            $this->assertStringContainsString('use AnswersACaughtException;', $source, "{$controller} answers a caught exception without the one reader");
            $this->assertStringContainsString('errorResponseFor($e)', $source, "{$controller} no longer hands its caught exception over");
        }
    }

    public function test_the_refusal_is_written_in_exactly_one_place(): void
    {
        $callers = [];

        foreach ($this->everyPhpFile() as $relative => $absolute) {
            foreach ($this->executableCalls(file_get_contents($absolute)) as [$line, $call]) {
                if ($call === 'errorResponse') {
                    $callers[] = "{$relative}:{$line}";
                }
            }
        }

        $this->assertSame(['Modules/AI/app/Traits/AnswersACaughtException.php:45'], $callers, 'errorResponse() is called from the one reader and nowhere else');
    }

    public function test_nothing_works_a_status_out_of_an_exceptions_code(): void
    {
        $reads = [];

        foreach ($this->everyPhpFile() as $relative => $absolute) {
            foreach ($this->executableCalls(file_get_contents($absolute)) as [$line, $call]) {
                if ($call === 'getCode') {
                    $reads[] = "{$relative}:{$line}";
                }
            }
        }

        sort($reads);
        $declared = self::DECLARED_READS_OF_AN_EXCEPTIONS_CODE;
        sort($declared);

        $this->assertSame($declared, $reads, 'an exception code read anywhere else is a status worked out by hand again');
    }

    public function test_the_reader_finds_a_call_in_each_shape_the_tree_holds(): void
    {
        $source = <<<'SOURCE'
        <?php
        /** a docblock naming $e->getCode() > 0 ? $e->getCode() : 500 */
        class Example
        {
            public function answer($e)
            {
                // a comment naming getCode()
                $sql = 'select getCode() from x';
                $status = $e->getCode();

                return $this->errorResponse(message: $e->getMessage(), status: $status);
            }
        }
        SOURCE;

        $names = array_column($this->executableCalls($source), 1);

        $this->assertSame(['getCode', 'errorResponse', 'getMessage'], $names, 'the walk reads calls, skips declarations, comments and strings, and keeps two calls on one line');
    }

    /**
     * Every function or method CALLED in this source, as [line, name] pairs: comments and strings are not tokens the
     * walk looks at, and a name introduced by `function`, `new`, `class`, `use` or `::` is a declaration or a type
     * rather than a call, so `protected function errorResponse(...)` is not counted as calling itself.
     *
     * @return list<array{int, string}>
     */
    private function executableCalls(string $source): array
    {
        $tokens = token_get_all($source);
        $calls = [];
        $notACall = [T_FUNCTION, T_NEW, T_CLASS, T_TRAIT, T_INTERFACE, T_USE, T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_FN];

        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_STRING) {
                continue;
            }

            $before = $index - 1;
            while (isset($tokens[$before]) && is_array($tokens[$before]) && $tokens[$before][0] === T_WHITESPACE) {
                $before--;
            }

            $previous = $tokens[$before] ?? null;

            if (is_array($previous) && in_array($previous[0], $notACall, true) && $previous[0] !== T_OBJECT_OPERATOR) {
                continue;
            }

            $next = $index + 1;
            while (isset($tokens[$next]) && is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) {
                $next++;
            }

            if (($tokens[$next] ?? null) === '(') {
                $calls[] = [$token[2], $token[1]];
            }
        }

        return $calls;
    }

    /** @return array<string, string> relative path => absolute path */
    private function everyPhpFile(): array
    {
        $files = [];

        foreach (self::WHERE_PHP_LIVES as $directory) {
            $root = $this->path($directory);

            if (!is_dir($root)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[substr($file->getPathname(), strlen($this->path('')))] = $file->getPathname();
                }
            }
        }

        ksort($files);

        return $files;
    }

    private function path(string $relative): string
    {
        return dirname(__DIR__, 3) . '/' . $relative;
    }
}
