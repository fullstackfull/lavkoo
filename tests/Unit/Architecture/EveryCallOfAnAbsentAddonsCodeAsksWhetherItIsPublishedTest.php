<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Code of an add-on that is not in this repository is only reached after asking whether the add-on is published.
 *
 * `modules_statuses.json` enables five modules. Two of their directories are in no checkout of this repository, because both are
 * bought and dropped into an installation: `Modules/Gateways` is ignored at `.gitignore:25`, and `Modules/Auction` was never
 * committed at all -- `git log --all -- Modules/Auction` is zero commits and `git ls-files Modules/Auction` is zero files. So this
 * repository, every CI run of it and every developer's checkout ARE an installation without those add-ons, and a reference to
 * their code that nothing guards is a PHP `Error` on a real page rather than a feature that is quietly off.
 *
 * Measured 2026-12-18 over `app`, `routes`, `config`, `bootstrap` and `Modules`: 83 executable references, of which 80 asked
 * first. The one that did not was `Modules/AI/app/Services/Auction/AuctionResourceService::generalSetupData()`, reached by three
 * live route groups and fixed in the commit that added this file; two remain and are declared below. Blade is not walked: 46 more
 * references live in templates, 41 of them under `resources/themes/default/auction/`, which are the ADD-ON'S OWN views and render
 * only from its own routes, and the five in the core panels' sidebars and headers each ask with `file_exists` first.
 *
 * The question counts however the application spells it, because it spells it four ways and all four are the same question:
 * `getCheckAddonPublishedStatus()` (which itself answers 0 unless `Modules/{name}/Addon/info.php` is on disk and says published),
 * `config('get_payment_publish_status')`, `file_exists()` / `is_file()` on a path inside the add-on, and a private method one hop
 * away that calls one of those (`AuctionMenuWithRoutesTrait::isAuctionAddonPublished()`). The guard may stand in the reference's
 * own function, in any function around it, or at the file's top level, and must stand BEFORE it -- which is how the eleven
 * references inside `DB::transaction(function () ...)` in `module-helper.php` count as asked, their guard being the first line of
 * the function that opens the transaction.
 *
 * The reader walks PHP TOKENS, so the add-on's name inside a comment or this file's own prose is not a reference, and an import
 * (`use Modules\Auction\...;`) is not one either: PHP resolves a class name when it is used, not when it is imported. A reference
 * reached through the import's alias IS one, and so is a class named inside a string, because `Module::find()` and the container
 * take strings. It reads its own reader first ({@see self::test_the_reader_finds_a_reference_in_each_shape_the_tree_holds()}): a
 * census whose reader has gone blind reads as green.
 */
class EveryCallOfAnAbsentAddonsCodeAsksWhetherItIsPublishedTest extends TestCase
{
    /** Each spelling of "is this add-on published", as a called name or as the key of a config read. */
    private const THE_QUESTION = [
        'getCheckAddonPublishedStatus',
        'addon_published_status',
        'get_payment_publish_status',
        'file_exists',
        'is_file',
        'isAuctionAddonPublished',
        'loadAuctionAddonRoutes',
    ];

    private const WHERE_PHP_LIVES = ['app', 'routes', 'config', 'bootstrap', 'Modules'];

    /**
     * The references that cannot ask, and why each one may stay.
     *
     * Both are Eloquent relations declared for the add-on's own use: `hasMany(AuctionProduct::class, ...)` in a method a relation
     * name resolves to, where there is no request, no response and nothing to refuse with. Nothing in this repository calls either
     * -- which {@see self::test_nothing_in_this_repository_calls_the_relations_that_cannot_ask()} is what holds them harmless --
     * and the add-on, which brings the class with it, is what calls them.
     */
    private const DECLARED_EXCEPTIONS = [
        'app/Models/Brand.php:70',
        'app/Models/Category.php:92',
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, bool> the modules the installation enables, as `modules_statuses.json` holds them */
    private function enabledModules(): array
    {
        $statuses = json_decode((string) file_get_contents($this->repositoryRoot() . '/modules_statuses.json'), true);

        self::assertIsArray($statuses, 'modules_statuses.json does not read as a list of modules');

        return array_filter($statuses, static fn ($enabled) => $enabled === true);
    }

    /** @return array<int, string> the enabled modules whose code is not in this repository */
    private function absentModules(): array
    {
        $absent = [];

        foreach (array_keys($this->enabledModules()) as $module) {
            if (!is_dir($this->repositoryRoot() . '/Modules/' . $module)) {
                $absent[] = $module;
            }
        }

        return $absent;
    }

    /**
     * Every reference to this module's code in this source that nothing asked about first, by line.
     *
     * @return array<int, int>
     */
    private function referencesThatDoNotAsk(string $source, string $module): array
    {
        $tokens = @token_get_all($source);
        $aliases = $this->importedAliases($tokens, $module);
        $scopes = $this->functionBodies($tokens);
        $unasked = [];

        foreach ($tokens as $index => $token) {
            if (!is_array($token) || !$this->isAReference($tokens, $index, $module, $aliases)) {
                continue;
            }

            if (!$this->somethingAsksBefore($tokens, $index, $scopes)) {
                $unasked[] = $token[2];
            }
        }

        return $unasked;
    }

    /** @param array<int, mixed> $tokens @return array<string, true> the names this file imported the module's classes under */
    private function importedAliases(array $tokens, string $module): array
    {
        $prefix = 'Modules\\' . $module . '\\';
        $aliases = [];

        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_USE) {
                continue;
            }

            $imported = '';

            for ($i = $index + 1, $count = count($tokens); $i < $count; $i++) {
                if (in_array($tokens[$i], [';', '{', ','], true)) {
                    break;
                }

                $imported .= is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
            }

            $imported = trim($imported);

            if (!str_starts_with(ltrim($imported, '\\'), $prefix)) {
                continue;
            }

            $renamed = preg_split('/\s+as\s+/i', $imported);
            $aliases[count($renamed) > 1 ? trim($renamed[1]) : basename(str_replace('\\', '/', trim($renamed[0])))] = true;
        }

        return $aliases;
    }

    /** @param array<int, mixed> $tokens @return array<int, array{0: int, 1: int}> the first and last token of every function body */
    private function functionBodies(array $tokens): array
    {
        $bodies = [];

        for ($index = 0, $count = count($tokens); $index < $count; $index++) {
            if (!is_array($tokens[$index]) || $tokens[$index][0] !== T_FUNCTION) {
                continue;
            }

            $depth = 0;
            $opened = null;

            for ($i = $index + 1; $i < $count; $i++) {
                if ($tokens[$i] === '{') {
                    $opened ??= $i;
                    $depth++;
                    continue;
                }

                if ($tokens[$i] === ';' && $opened === null) {
                    break;
                }

                if ($tokens[$i] === '}') {
                    $depth--;

                    if ($depth === 0 && $opened !== null) {
                        $bodies[] = [$opened, $i];
                        break;
                    }
                }
            }
        }

        return $bodies;
    }

    /** @param array<int, mixed> $tokens @param array<string, true> $aliases */
    private function isAReference(array $tokens, int $index, string $module, array $aliases): bool
    {
        $token = $tokens[$index];

        if (!in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING, T_CONSTANT_ENCAPSED_STRING], true)) {
            return false;
        }

        $named = str_contains($token[1], 'Modules\\' . $module . '\\')
            || str_contains(stripslashes($token[1]), 'Modules/' . $module . '/')
            || ($token[0] === T_STRING && isset($aliases[$token[1]]));

        if (!$named) {
            return false;
        }

        for ($before = $index - 1; $before >= 0; $before--) {
            if (is_array($tokens[$before]) && in_array($tokens[$before][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            // The name of an import, or of a trait a class composes: neither resolves the class where it is written.
            return !(is_array($tokens[$before]) && $tokens[$before][0] === T_USE);
        }

        return true;
    }

    /** @param array<int, mixed> $tokens @param array<int, array{0: int, 1: int}> $scopes */
    private function somethingAsksBefore(array $tokens, int $index, array $scopes): bool
    {
        $containers = [0];

        foreach ($scopes as $scope) {
            if ($index > $scope[0] && $index < $scope[1]) {
                $containers[] = $scope[0];
            }
        }

        foreach ($containers as $start) {
            for ($i = $start; $i < $index; $i++) {
                $token = $tokens[$i];

                if (!is_array($token) || !in_array($token[0], [T_STRING, T_CONSTANT_ENCAPSED_STRING], true)) {
                    continue;
                }

                if (in_array(trim($token[1], "'\""), self::THE_QUESTION, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private function everyPhpFile(): array
    {
        $found = [];

        foreach (self::WHERE_PHP_LIVES as $directory) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->repositoryRoot() . '/' . $directory, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $found[] = str_replace($this->repositoryRoot() . '/', '', $file->getPathname());
                }
            }
        }

        sort($found);

        return $found;
    }

    /**
     * The premise. If a session ever vendors one of these add-ons, this is the test that says so, loudly, rather than the census
     * below quietly passing because there is nothing left to measure.
     */
    public function test_two_of_the_five_enabled_modules_are_not_in_this_repository(): void
    {
        $this->assertSame(['Blog', 'Gateways', 'TaxModule', 'AI', 'Auction'], array_keys($this->enabledModules()));
        $this->assertSame(['Gateways', 'Auction'], $this->absentModules());
    }

    public function test_every_reference_to_an_absent_addons_code_asks_whether_it_is_published(): void
    {
        $unasked = [];

        foreach ($this->absentModules() as $module) {
            foreach ($this->everyPhpFile() as $file) {
                $source = (string) file_get_contents($this->repositoryRoot() . '/' . $file);

                if (!str_contains($source, 'Modules\\' . $module) && !str_contains($source, 'Modules/' . $module)) {
                    continue;
                }

                foreach ($this->referencesThatDoNotAsk($source, $module) as $line) {
                    $unasked[] = $file . ':' . $line;
                }
            }
        }

        sort($unasked);

        $this->assertSame(
            self::DECLARED_EXCEPTIONS,
            $unasked,
            "a line reaches an add-on this repository does not hold without asking whether it is published first.\n"
            . 'Ask with getCheckAddonPublishedStatus(moduleName: ...) in that function or one around it, or declare it here with its reason.',
        );
    }

    /** What holds the two declared exceptions harmless: the add-on calls them, and nothing here does. */
    public function test_nothing_in_this_repository_calls_the_relations_that_cannot_ask(): void
    {
        $calls = [];

        foreach ($this->everyPhpFile() as $file) {
            $source = (string) file_get_contents($this->repositoryRoot() . '/' . $file);

            foreach (['->auctionProduct', "'auctionProduct'", '"auctionProduct"'] as $call) {
                if (str_contains($source, $call)) {
                    $calls[] = $file . ' => ' . $call;
                }
            }
        }

        $this->assertSame([], $calls, 'the auction relation of Brand or Category is called here, so its missing class is reachable');
    }

    /** The reader, read. Each shape is one the tree holds today, and the last two are the ones it must NOT count. */
    public function test_the_reader_finds_a_reference_in_each_shape_the_tree_holds(): void
    {
        $shapes = [
            'a fully qualified name' => ['<?php function f() { return \Modules\Auction\app\Models\AuctionProduct::find(1); }', [1]],
            'an imported alias' => ['<?php' . "\n" . 'use Modules\Auction\app\Models\AuctionProduct;' . "\n" . 'function f() { AuctionProduct::find(1); }', [3]],
            'a class named in a string' => ['<?php function f() { $m = "Modules\Auction\app\Models\AuctionProduct"; }', [1]],
            'a path inside the add-on' => ['<?php function f() { include base_path("Modules/Auction/Addon/info.php"); }', [1]],
            'the import alone' => ['<?php use Modules\Auction\app\Models\AuctionProduct;', []],
            'the name inside a comment' => ['<?php function f() { /* \Modules\Auction\app\Models\AuctionProduct */ }', []],
            'asked in the same function' => ['<?php function f() { if (getCheckAddonPublishedStatus("Auction")) { \Modules\Auction\app\Enums\X::Y; } }', []],
            'asked in the function around it' => [
                '<?php function f() { if (!getCheckAddonPublishedStatus("Auction")) { return; }' . "\n"
                . 'DB::transaction(function () { \Modules\Auction\app\Enums\X::Y; }); }',
                [],
            ],
            'asked only AFTER it' => [
                '<?php function f() { \Modules\Auction\app\Enums\X::Y;' . "\n" . 'getCheckAddonPublishedStatus("Auction"); }',
                [1],
            ],
        ];

        foreach ($shapes as $shape => [$source, $expected]) {
            $this->assertSame($expected, $this->referencesThatDoNotAsk($source, 'Auction'), 'the reader is blind to ' . $shape);
        }
    }
}
