<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Support\ColumnTypeFidelity;
use Tests\Support\MoneyColumnPrecisionScanner;

/**
 * An owner class's declaration is read, so the four fidelity guards measure the shapes this round collapsed.
 *
 * `tests/Support/ProviderFulfillmentsTable` was written on 2026-12-13 to hold the one declaration of
 * `provider_fulfillments`, and the move put its seven columns where NO fidelity guard could see them. MEASURED at the
 * time: `ColumnTypeFidelity::declarationsUnder('tests/Support')` attributed zero declarations to the table, and of the
 * 13 it attributed to `digital_product_variations` not one came from `DigitalProductVariationsTable`. Two separate
 * reads were missing, and the first alone does not reach the second:
 *
 * - **the delegation.** The scanner takes a table from "the first string argument of the call whose closure takes a
 *   `Blueprint`". An owner builds its table as `Schema::create('t', static fn (Blueprint $table) =>
 *   self::declare($table))` and states the columns in `declare()`, which is nobody's second argument, so every column
 *   it declared was dropped. Both halves live in one file, so the resolution needs no cross-file lookup.
 * - **the reserved word.** `declare` is a PHP keyword, so `public static function declare(Blueprint $table)` is
 *   tokenized `T_DECLARE`, and a reader that asks for `T_STRING` learns neither the method a column is declared in nor
 *   the method a `self::` call names. That is why `ProviderFulfillmentsTable`'s columns had no METHOD either.
 *
 * What closing it changed in the guards, measured before it was written: nothing. `production()` stays at 1,914
 * columns, `tests/Support` stays at zero type divergences, and the nullability census stays at 948 over the same 200
 * files -- the three owner classes were already written against production's own shape. The guards could not see them,
 * which is the whole point: the NEXT owner class is measured instead of trusted.
 */
class TheScannerReadsAnOwnerClasssDeclarationTest extends TestCase
{
    /** The owner classes in the tree, and the table each one declares. */
    private const OWNERS = [
        'tests/Support/ProviderFulfillmentsTable.php' => 'provider_fulfillments',
        'tests/Support/DigitalProductVariationsTable.php' => 'digital_product_variations',
        'tests/Support/SystemTaxSetupsTable.php' => 'system_tax_setups',
    ];

    public function test_a_column_declared_in_a_method_an_arrow_closure_calls_names_that_creates_table(): void
    {
        $declarations = $this->scan(<<<'CODE'
            <?php
            final class OwnerOne
            {
                public static function createFresh(): void
                {
                    Schema::create('shipments', static fn (Blueprint $table) => self::shape($table));
                }

                public static function shape(Blueprint $table): void
                {
                    $table->string('reference', 40);
                }
            }
            CODE);

        $this->assertSame(
            [['shipments', 'reference', 'shape']],
            array_map(fn (array $row) => [$row['table'], $row['column'], $row['method']], $declarations),
            'A column declared in the method a `Schema::create` closure calls belongs to that create\'s table.',
        );
        $this->assertSame([], $declarations[0]['unresolved'], 'With the table read, nothing is left unresolved.');
    }

    public function test_a_method_named_after_a_reserved_word_is_still_a_method(): void
    {
        $declarations = $this->scan(<<<'CODE'
            <?php
            final class OwnerTwo
            {
                public static function createFresh(): void
                {
                    Schema::create('holds', static fn (Blueprint $table) => self::declare($table));
                }

                public static function declare(Blueprint $table): void
                {
                    $table->string('provider', 32);
                }
            }
            CODE);

        $this->assertSame(
            [['holds', 'provider', 'declare']],
            array_map(fn (array $row) => [$row['table'], $row['column'], $row['method']], $declarations),
            '`declare` is a keyword, and a method may still be named after one: the tokenizer gives T_DECLARE, not T_STRING.',
        );
    }

    public function test_a_method_two_creates_call_for_different_tables_is_left_unresolved(): void
    {
        $declarations = $this->scan(<<<'CODE'
            <?php
            final class OwnerThree
            {
                public static function createBoth(): void
                {
                    Schema::create('first_table', static fn (Blueprint $table) => self::shape($table));
                    Schema::create('second_table', static fn (Blueprint $table) => self::shape($table));
                }

                public static function shape(Blueprint $table): void
                {
                    $table->string('name');
                }
            }
            CODE);

        $this->assertNull($declarations[0]['table'], 'A method called for two tables names neither: guessing is worse than saying nothing.');
        $this->assertContains('table', $declarations[0]['unresolved'], 'What could not be read is reported as unread.');
    }

    public function test_a_constant_read_through_self_is_not_a_call_that_delegates(): void
    {
        $declarations = $this->scan(<<<'CODE'
            <?php
            final class OwnerFour
            {
                private const SHAPE = 'nothing';

                public static function createFresh(): void
                {
                    Schema::create('plain_table', static function (Blueprint $table): void {
                        $table->string(self::SHAPE);
                    });
                }

                public static function shape(Blueprint $table): void
                {
                    $table->string('loose');
                }
            }
            CODE);

        $tables = array_map(fn (array $row) => $row['table'], $declarations);
        $this->assertSame(['plain_table', null], $tables, '`self::SHAPE` is a constant, not a call, so `shape()` is nobody\'s delegate.');
    }

    public function test_every_owner_class_in_the_tree_has_its_declaration_attributed(): void
    {
        $attributed = [];
        foreach (ColumnTypeFidelity::declarationsUnder('tests/Support') as $declaration) {
            if (isset(self::OWNERS[$declaration['file']]) && $declaration['table'] !== null) {
                $attributed[$declaration['file']][$declaration['table']] = true;
            }
        }

        foreach (self::OWNERS as $file => $table) {
            $this->assertSame(
                [$table => true],
                $attributed[$file] ?? [],
                $file . ' declares ' . $table . ', and the fidelity guards read it there. A guard that cannot see a shape cannot hold it to production.',
            );
        }
    }

    /** @return list<array<string, mixed>> */
    private function scan(string $code): array
    {
        return (new MoneyColumnPrecisionScanner())->declarationsIn($code, 'a-snippet.php');
    }
}
