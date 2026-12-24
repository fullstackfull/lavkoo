<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\ComparesSaudiGoldenAnswers;
use Tests\Support\Structure\RealStructure;
use Tests\Support\Structure\StructureFile;
use Tests\TestCase;

/**
 * The tests can be run over the tables of a real database (`m:491`, `m:927`) without anything that is in it: the export takes no row, a file
 * that holds one is refused before a statement runs, and what the tests would do to a real table is left undone.
 */
class ARealStructureCarriesNoRowTest extends TestCase
{
    use ComparesSaudiGoldenAnswers;

    private const TWO_TABLES = <<<'SQL'
        -- MySQL dump
        /*!40101 SET NAMES utf8mb4 */;
        DROP TABLE IF EXISTS `orders`;
        CREATE TABLE `orders` (
          `id` bigint NOT NULL AUTO_INCREMENT,
          `note` varchar(191) DEFAULT 'one; two' COMMENT 'INSERT INTO; it''s text',
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB AUTO_INCREMENT=81234 DEFAULT CHARSET=utf8mb4;
        CREATE TABLE `shops` (`id` bigint NOT NULL);
        -- Dump completed
        SQL;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/structure-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        putenv(RealStructure::VARIABLE);
        RealStructure::lay();
        if ($this->isARealEngine()) {
            Schema::dropAllTables();
        }
        (new Process(['rm', '-rf', $this->folder]))->run();

        parent::tearDown();
    }

    public function test_a_file_of_tables_is_read_whatever_its_texts_say(): void
    {
        $this->assertSame(['orders', 'shops'], StructureFile::read($this->fileWith(self::TWO_TABLES))->names());
    }

    /** @return array<string, array{string}> */
    public static function whatAStructureMayNotHold(): array
    {
        return [
            'a row' => ["INSERT INTO `orders` VALUES (1,'x');"],
            'a row behind a version comment' => ["/*!50000 INSERT INTO `orders` VALUES (1,'x') */;"],
            'a table made from another' => ['CREATE TABLE `copy` (`id` int) AS SELECT * FROM `orders`;'],
            'a view' => ['CREATE VIEW `v` AS SELECT 1;'],
            'a trigger' => ['CREATE TRIGGER `t` BEFORE INSERT ON `orders` FOR EACH ROW SET NEW.id = 1;'],
            'another drop' => ['DROP DATABASE `shop`;'],
            'a file to load' => ["LOAD DATA INFILE '/tmp/x' INTO TABLE `orders`;"],
        ];
    }

    #[DataProvider('whatAStructureMayNotHold')]
    public function test_a_file_that_holds_anything_else_is_refused_whole(string $statement): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is refused');

        StructureFile::read($this->fileWith(self::TWO_TABLES . "\n" . $statement));
    }

    public function test_a_column_that_is_missing_is_still_a_difference_and_one_that_is_more_is_not(): void
    {
        $recorded = ['order' => ['id' => 1, 'amount' => 100], 'details' => '{"price":100,"tax":0}'];

        $this->assertSame($recorded, $this->onlyWhatWasRecorded(['order' => ['id' => 1, 'amount' => 100, 'zone' => 4], 'details' => '{"price":100,"zone":4,"tax":0}'], $recorded, 'an answer'));
        $this->assertNotSame($recorded, $this->onlyWhatWasRecorded(['order' => ['id' => 1, 'zone' => 4], 'details' => '{"price":100,"tax":0}'], $recorded, 'an answer'));
        $this->assertNotSame($recorded, $this->onlyWhatWasRecorded(['order' => ['id' => 1, 'amount' => 100], 'details' => '{"price":100}'], $recorded, 'an answer'));
        $this->assertNotSame($recorded, $this->onlyWhatWasRecorded(['order' => ['id' => 1, 'amount' => 99], 'details' => '{"price":100,"tax":0}'], $recorded, 'an answer'));
    }

    public function test_without_a_real_engine_nothing_is_run_over_a_structure(): void
    {
        $this->expectExceptionMessage(RealStructure::VARIABLE);

        RealStructure::refuseWithoutARealEngine();
    }

    public function test_what_is_exported_is_laid_and_the_real_table_is_kept_as_it_is(): void
    {
        $this->needsARealEngine();
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->string('customer', 40)->default('nobody; yet');
        });
        DB::table('orders')->insert([['customer' => 'Somebody Real'], ['customer' => 'Another Person']]);
        DB::statement('CREATE VIEW buyers AS SELECT customer FROM orders');

        $export = $this->export($this->folder . '/structure.sql');
        $text = (string) file_get_contents($this->folder . '/structure.sql');

        $this->assertSame(0, $export->getExitCode(), $export->getErrorOutput());
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->folder . '/structure.sql')), -4));
        foreach (['Somebody Real', 'Another Person', 'INSERT', 'AUTO_INCREMENT=', 'buyers'] as $never) {
            $this->assertStringNotContainsString($never, $text);
        }

        Schema::dropAllViews();
        Schema::dropAllTables();
        putenv(RealStructure::VARIABLE . '=' . $this->folder . '/structure.sql');
        RealStructure::lay();

        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(1, DB::table('orders')->insertGetId(['customer' => 'the first order of a test']));

        Schema::table('orders', static fn (Blueprint $table) => $table->dropColumn('customer'));
        $this->assertTrue(Schema::hasColumn('orders', 'customer'), 'a test does not change a real table');
        Schema::drop('orders');
        Schema::create('orders', static fn (Blueprint $table) => $table->id());
        $this->assertTrue(Schema::hasColumn('orders', 'customer'));
        $this->assertSame(0, DB::table('orders')->count(), 'what a test drops to make anew is at least empty');

        RealStructure::leaveToTheTest('orders');
        Schema::drop('orders');
        $this->assertFalse(Schema::hasTable('orders'));
    }

    public function test_nothing_is_written_over_or_inside_the_application(): void
    {
        file_put_contents($this->folder . '/there.sql', 'kept');

        $this->assertStringContainsString('already exists', $this->export($this->folder . '/there.sql')->getErrorOutput());
        $this->assertStringContainsString('inside the application', $this->export($this->folder . '/app/structure.sql')->getErrorOutput());
        $this->assertSame('kept', file_get_contents($this->folder . '/there.sql'));
    }

    private function export(string $out): Process
    {
        @mkdir($this->folder . '/app');
        touch($this->folder . '/app/artisan');
        $settings = ['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DB::connection()->getDatabaseName(), ...array_map(strval(...), array_filter(['DB_HOST' => getenv('DB_HOST'), 'DB_PORT' => getenv('DB_PORT'), 'DB_SOCKET' => getenv('DB_SOCKET'), 'DB_USERNAME' => getenv('DB_USERNAME'), 'DB_PASSWORD' => getenv('DB_PASSWORD')]))];
        file_put_contents($this->folder . '/app/.env', implode("\n", array_map(static fn (string $name, string $value): string => "{$name}=\"" . addcslashes($value, '"\\') . '"', array_keys($settings), $settings)));

        $process = new Process(['bash', base_path('scripts/deploy/export-structure.sh'), '--app=' . $this->folder . '/app', '--out=' . $out], timeout: 120);
        $process->run();

        return $process;
    }

    private function fileWith(string $sql): string
    {
        file_put_contents($this->folder . '/a.sql', $sql);

        return $this->folder . '/a.sql';
    }

    private function needsARealEngine(): void
    {
        if (!$this->isARealEngine()) {
            $this->markTestSkipped('This run has no MySQL or MariaDB to export and lay a structure on.');
        }
    }

    private function isARealEngine(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
}
