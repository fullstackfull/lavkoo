<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * No column of a long type is declared with a default, in a migration or in the test harness, because MySQL and MariaDB refuse one.
 *
 * `BLOB, TEXT, GEOMETRY or JSON column 'x' can't have a default value` is error 1101, and it is raised when the table is CREATED, not when
 * a row is written -- so a fixture or a migration carrying one does not merely behave differently on the two engines, it cannot be created
 * on a server engine at all. SQLite takes the default without complaint, which is why this is invisible to every local run.
 *
 * It was invisible for exactly that long. `BuildsProductCatalog` declared `products.color_image` as `text(...)->default('[]')`, and the
 * whole Catalogue and Reports families passed on SQLite; the first thing that read it was CI, where
 * `Report pagination tests, MySQL 8` reported 12 errors, every one of them `create table products` failing on that one declaration. The
 * four other fixtures that declare the same column -- `BuildsFulfillmentSchema`, `BuildsSellerApiOrders`, `BuildsStaffScopeWorld`, and the
 * seller API's own product payload -- all have it `nullable()`, so the declaration was the odd one out as well as wrong.
 *
 * This guard is the cheapest possible one: a text scan over `database/migrations`, the modules' migrations and `tests/`, which is where
 * every table of this repository is declared, for a long-type column whose declaration chain also carries a `default(`. It runs on SQLite,
 * where the error cannot otherwise be seen, so the next one is reported at the commit that writes it rather than by a red job.
 *
 * The long types are the ones MySQL's rule names: every TEXT size, every BLOB size, JSON, and the geometry types. `string`, `char`,
 * `enum`, numbers, dates and booleans are not long and may carry a default, which is what most of this repository's defaults are.
 */
class NoTextOrJsonColumnIsGivenADefaultTest extends TestCase
{
    /** The Blueprint methods that make a column MySQL will not let carry a default. */
    private const LONG_TYPES = [
        'text', 'mediumText', 'longText', 'tinyText',
        'json', 'jsonb',
        'binary',
        'geometry', 'geography', 'point', 'lineString', 'polygon', 'geometryCollection',
        'multiPoint', 'multiLineString', 'multiPolygon',
    ];

    /** Where the tables of this repository are declared. */
    private const WHERE_TABLES_ARE_DECLARED = ['database/migrations', 'database/seeders', 'Modules', 'tests'];

    public function test_no_declaration_gives_a_long_column_a_default(): void
    {
        $found = [];

        foreach ($this->declarationsOfLongColumns() as $file => $statements) {
            foreach ($statements as $statement) {
                $found[] = $file . ': ' . $statement;
            }
        }

        $this->assertSame(
            [],
            $found,
            'a TEXT, BLOB, JSON or geometry column is declared with a default. MySQL and MariaDB raise error 1101 when the table is '
            . 'CREATED, so the table cannot exist there at all, and SQLite takes it without complaint -- which is why only CI sees it. '
            . 'Make the column nullable and write the value with the row.',
        );
    }

    /** The scan has to find the long columns themselves, or the case above would pass by reading nothing. */
    public function test_the_scan_reads_the_long_columns_this_repository_declares(): void
    {
        $longColumns = 0;

        foreach ($this->filesThatDeclareTables() as $path) {
            $source = (string) file_get_contents($path);

            foreach (self::LONG_TYPES as $type) {
                $longColumns += substr_count($source, '->' . $type . '(');
            }
        }

        $this->assertGreaterThan(
            500,
            $longColumns,
            'the scan found almost no long column, so it is reading the wrong directories and the case above proves nothing',
        );
    }

    /**
     * Every statement that declares a long column AND a default, by file.
     *
     * Split on `;` because that is what ends a declaration chain, so a chain written over several lines is read whole -- the shape
     * `$table->text('x')` then a newline then `->default([])` is the one a line-by-line scan would miss.
     *
     * @return array<string, list<string>>
     */
    private function declarationsOfLongColumns(): array
    {
        $found = [];

        foreach ($this->filesThatDeclareTables() as $path) {
            $relative = str_replace(dirname(__DIR__, 3) . '/', '', $path);

            foreach (explode(';', (string) file_get_contents($path)) as $statement) {
                if (!str_contains($statement, '->default(')) {
                    continue;
                }

                foreach (self::LONG_TYPES as $type) {
                    if (preg_match('/->' . $type . '\s*\(/', $statement) === 1) {
                        $found[$relative][] = trim(preg_replace('/\s+/', ' ', $statement) ?? '');

                        break;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * The PHP files of the directories where tables are declared.
     *
     * This file is left out by name: it carries every one of those method names as a string to search for.
     *
     * @return list<string>
     */
    private function filesThatDeclareTables(): array
    {
        $root = dirname(__DIR__, 3);
        $files = [];

        foreach (self::WHERE_TABLES_ARE_DECLARED as $directory) {
            if (!is_dir($root . '/' . $directory)) {
                continue;
            }

            $walker = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory));

            foreach ($walker as $file) {
                if ($file->isFile() && $file->getExtension() === 'php' && $file->getPathname() !== __FILE__) {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }
}
