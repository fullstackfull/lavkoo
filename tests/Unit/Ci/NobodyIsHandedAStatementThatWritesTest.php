<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * No document of ours, and no page of the panel, hands a person a statement that writes to the database (m:430): production changes by a
 * migration run by its path or by a command that lists first, and what is typed by hand only reads.
 *
 * `NoDirectSqlOutsideMigrationsTest` reads what the code EXECUTES. This reads what is WRITTEN for somebody to run: the documents an operator
 * follows, and the strings of the application, where the monitoring pages used to print `ALTER TABLE` lines ready to paste.
 *
 * A statement may stand where it describes something. Each such place is listed with its words and its reason, and an entry whose words are
 * gone fails too.
 */
class NobodyIsHandedAStatementThatWritesTest extends TestCase
{
    /** The documents an operator follows. */
    private const FOLLOWED = ['docs/gcc', 'docs/integrations', 'docs/sales-channels', 'docs/wallet', 'docs/address'];

    /** Dated records of work done in this repository's own test databases, and the tracker that quotes them. Nobody runs a server from these. */
    private const RECORDS = [
        'docs/gcc/audits/', 'docs/gcc/handoffs/', 'docs/gcc/tracker/', 'docs/gcc/EXECUTION_STATE.md', 'docs/gcc/VERIFICATION_HANDOFF.md',
        'docs/gcc/HANDOFF-2026-11-30-NEXT-ACCOUNT.md', 'docs/gcc/MIGRATION_REGISTER.md',
    ];

    /** A statement that writes, with what it writes to. `SHOW CREATE TABLE` reads. */
    private const WRITES = '/(?<!SHOW )\b(?:'
        . 'ALTER TABLE [`{%$\w]\S*'
        . '|UPDATE [`{%$\w]\S* SET\b'
        . '|DELETE FROM [`{%$\w]\S*'
        . '|(?:INSERT|REPLACE) (?:IGNORE )?INTO [`{%$\w]\S*'
        . '|CREATE (?:OR REPLACE )?(?:UNIQUE |TEMPORARY )?(?:TABLE|INDEX|DATABASE|USER|VIEW|TRIGGER) [`{%$\w]\S*'
        . '|DROP (?:TABLE|INDEX|DATABASE|USER|VIEW|TRIGGER) [`{%$\w]\S*'
        . '|TRUNCATE (?:TABLE )?[`{%$\w]\S*'
        . ')/';

    /** @var array<string, array{words: list<string>, reason: string}> */
    private const DESCRIBES = [
        'docs/gcc/M-656-STOCK-POOL-UNIQUE-KEY-EXPAND-ONLY.md' => [
            'words' => ['ALTER TABLE inventory_pools', 'DROP INDEX ipool_location_product_variant_unique', 'INSERT INTO inventory_pools'],
            'reason' => 'the steps of a measurement made on a disposable database, with the answers the engine gave',
        ],
        'docs/gcc/GCC-14B-COUNTRY-SCOPED-CODES.md' => [
            'words' => ['CREATE UNIQUE INDEX ...'],
            'reason' => 'what `ProductCodeIndex` builds by itself on the two engines that have no generated column',
        ],
        'docs/gcc/STOREFRONT_FLAG_RUNBOOK.md' => [
            'words' => ['ALTER TABLE products'],
            'reason' => 'the statement the products migration builds, quoted beside the time it took',
        ],
        'docs/integrations/pilot-deployment.md' => [
            'words' => ['ALTER TABLE `order_details`'],
            'reason' => 'what `fulfillment:compatibility` prints about the two widening migrations, to be read before they are run by path',
        ],
        'docs/integrations/staging-validation.md' => [
            'words' => ['CREATE DATABASE pharmacyksa_staging'],
            'reason' => 'makes the empty staging database a copy is restored into, and touches no table of the shop',
        ],
        'docs/wallet/refund-loyalty-idempotency-proposals.md' => [
            'words' => ['UPDATE refund_requests SET', 'UPDATE orders SET', 'UPDATE order_details_rewards SET'],
            'reason' => 'a design: the claim the application code makes inside its own transaction',
        ],
        'app/Services/Catalog/ProductCodeIndex.php' => [
            'words' => ['ALTER TABLE ', 'DROP INDEX IF EXISTS '],
            'reason' => 'run by the command that turns the country-scoped code on or off (NoDirectSqlOutsideMigrationsTest lists it)',
        ],
        'app/Services/Fulfillment/Support/LegacyColumnWidener.php' => [
            'words' => ['ALTER TABLE %s'],
            'reason' => 'run by the two widening migrations, and printed by the readiness report before they are',
        ],
        'app/Services/Fulfillment/Readiness/Staging/SinkTarget.php' => [
            'words' => ['DELETE FROM {$this->table}{$where}', 'UPDATE {$this->table} SET'],
            'reason' => 'a line of the script that empties a STAGING copy, which refuses the live database',
        ],
        'app/Services/Fulfillment/Readiness/Staging/ScrubTable.php' => [
            'words' => ['UPDATE {$this->table} SET'],
            'reason' => 'the same staging script, which empties the personal data of the copy',
        ],
        'app/Services/Fulfillment/Readiness/Staging/SqlDialect.php' => [
            'words' => ['TRUNCATE TABLE {$table}', 'DELETE FROM {$table}'],
            'reason' => 'the same staging script, in the words of each engine',
        ],
        'app/Services/Monitoring/Collectors/DatabaseCollector.php' => [
            'words' => ['CREATE USER {$account}', 'CREATE DATABASE `{$database}`'],
            'reason' => 'shown when the server refuses the login or holds no such database, so no migration can run: it opens an account and an empty database, and touches nothing of the shop',
        ],
    ];

    public function test_no_document_an_operator_follows_hands_over_a_statement_that_writes(): void
    {
        $handedOver = [];
        foreach ($this->documents() as $path) {
            $handedOver = array_merge($handedOver, $this->unexplained($path, $this->read($path)));
        }

        $this->assertSame([], $handedOver, 'name a migration run by its path, or a command that lists first. A statement that only describes something is listed with its reason');
    }

    public function test_no_text_of_the_application_hands_over_a_statement_that_writes(): void
    {
        $handedOver = [];
        foreach ($this->filesUnder(['app', 'Modules', 'resources/views'], 'php') as $path) {
            $handedOver = array_merge($handedOver, $this->unexplained($path, $this->stringsOf($path)));
        }

        $this->assertSame([], $handedOver, 'the panel is read by people who can paste: name a file of database/prepared, or a command that lists first');
    }

    public function test_every_statement_that_is_explained_still_stands_where_it_is_explained(): void
    {
        foreach (self::DESCRIBES as $path => $entry) {
            foreach ($entry['words'] as $words) {
                $this->assertStringContainsString($words, $this->read($path), "{$path} no longer says this: remove it from the list");
            }
            $this->assertGreaterThan(30, mb_strlen($entry['reason']), "{$path} is excused without a reason");
        }
        foreach (self::RECORDS as $record) {
            $this->assertFileExists($this->root() . '/' . $record, 'a record that is gone excuses nothing');
        }
    }

    public function test_every_prepared_file_that_is_named_exists_and_every_file_is_named_somewhere(): void
    {
        $named = [];
        foreach ([...$this->documents(), ...$this->filesUnder(['app'], 'php')] as $path) {
            preg_match_all('#database/prepared/(\w+\.php)#', $this->read($path), $found);
            $named = array_merge($named, $found[1]);
        }
        $files = array_map('basename', glob($this->root() . '/database/prepared/*.php') ?: []);

        $this->assertSame([], array_diff($named, $files), 'an operator is sent to a file that is not there');
        $this->assertSame([], array_diff($files, $named), 'a prepared file nobody is told about');
        $this->assertNotSame([], $files);
    }

    #[DataProvider('lines')]
    public function test_it_tells_a_statement_that_writes_from_one_that_reads(string $line, bool $writes): void
    {
        $this->assertSame($writes, preg_match(self::WRITES, $line) === 1);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function lines(): iterable
    {
        yield 'an index' => ['ALTER TABLE orders ADD INDEX a (b);', true];
        yield 'an update' => ['UPDATE `coupons` SET customer_id = 0', true];
        yield 'a removal' => ['DELETE FROM order_transactions WHERE id = 4', true];
        yield 'an insertion' => ['INSERT IGNORE INTO currencies (code) VALUES (1)', true];
        yield 'a replacement' => ['REPLACE INTO business_settings VALUES (1)', true];
        yield 'an emptying' => ['TRUNCATE sessions;', true];
        yield 'a new index' => ['CREATE UNIQUE INDEX a ON b (c)', true];
        yield 'a dropped table' => ['DROP TABLE IF EXISTS a', true];
        yield 'a structure that is read' => ['SHOW CREATE TABLE orders\G', false];
        yield 'a count' => ['SELECT COUNT(*) FROM orders WHERE updated_at IS NULL', false];
        yield 'prose' => ['the `ALTER TABLE` that engine runs', false];
    }

    /** @return list<string> */
    private function unexplained(string $path, string $text): array
    {
        foreach (self::DESCRIBES[$path]['words'] ?? [] as $words) {
            $text = str_replace($words, '', $text);
        }
        preg_match_all(self::WRITES, $text, $found);

        return array_map(static fn (string $statement): string => "{$path}: {$statement}", $found[0]);
    }

    private function stringsOf(string $path): string
    {
        $source = $this->read($path);
        if (str_ends_with($path, '.blade.php')) {
            return $source;
        }
        if (preg_match(self::WRITES, $source) !== 1) {
            return '';
        }

        $text = '';
        foreach (token_get_all($source) as $token) {
            $isComment = is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true);
            $text .= $isComment ? "\n" : (is_array($token) ? $token[1] : $token);
        }

        return $text;
    }

    /** @return list<string> */
    private function documents(): array
    {
        return array_values(array_filter(
            $this->filesUnder(self::FOLLOWED, 'md'),
            static fn (string $path): bool => array_filter(self::RECORDS, static fn (string $record): bool => str_starts_with($path, $record)) === [],
        ));
    }

    /**
     * @param list<string> $trees
     * @return list<string>
     */
    private function filesUnder(array $trees, string $extension): array
    {
        $paths = [];
        foreach ($trees as $tree) {
            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/' . $tree, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === $extension) {
                    $paths[] = substr($file->getPathname(), strlen($this->root()) + 1);
                }
            }
        }
        sort($paths);

        return $paths;
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($this->root() . '/' . $path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
