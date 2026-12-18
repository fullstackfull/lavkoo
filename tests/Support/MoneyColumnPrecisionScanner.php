<?php

namespace Tests\Support;

/**
 * Reads every `decimal(column, precision, scale)` a PHP file declares, and which table it declares it on.
 *
 * It exists so that the test harness's money columns can be compared with the platform's own migrations instead of
 * being typed from memory. `BuildsPaymentRequestsTable` is the reason: it declared `decimal(24,2)` where
 * `2026_05_07_000001_update_all_decimal_columns_to_40_20` gives the real column `DECIMAL(40,20)`, so every test of a
 * three-decimal currency measured a column four fils narrower than production, and the harness's truncation was
 * recorded as a platform defect. One fixture read its precision out of the migration; nothing checked the rest.
 *
 * Three forms are read, because the migrations use all three:
 *
 * - `$table->decimal('cost', 21, 12)` — the ordinary Blueprint call, in a `Schema::create` or a `Schema::table`.
 * - `$table->decimal('cost')` — the same call with Laravel's own defaults, which are `decimal(8, 2)`.
 * - `"ALTER TABLE `x` MODIFY COLUMN `y` DECIMAL(40,20) ..."` — raw SQL in a `DB::statement`, which is how the
 *   40,20 sweep is written.
 *
 * A table is read from the call that takes the closure, not from the nearest `Schema::` line: the harness builds its
 * tables through helpers (`createTableOnce('users', function (Blueprint $table) { ... })`) as often as through
 * `Schema::create`, so what names the table is **the first string argument of the call whose closure takes a
 * `Blueprint`**. A `self::TABLE` constant in the same file is resolved; anything else — a variable table name, a
 * variable column name, a precision computed at runtime — is reported as unresolved rather than guessed at, so a
 * caller can count what the scan could not read instead of mistaking it for nothing to read.
 *
 * It reads TEXT. It says nothing about what a column does at runtime, and on SQLite a declared precision has no
 * effect at all: these declarations bite only on MySQL and MariaDB.
 */
final class MoneyColumnPrecisionScanner
{
    /** Laravel's own defaults for `Blueprint::decimal()`, which is what a call that names no precision declares. */
    public const IMPLICIT_PRECISION = 8;
    public const IMPLICIT_SCALE = 2;

    /** What an untyped table-builder closure calls its blueprint, for the fixtures that leave the type off. */
    private const BLUEPRINT_PARAMETER_NAMES = ['$table', '$blueprint', '$t'];

    /**
     * The Blueprint methods worth reading, and the type each declares.
     *
     * `decimal` is the one this scanner is for, and `unsignedDecimal` reads as the same type because for this scan it
     * is one -- a column written that way must not fall out of the comparison. The rest are here because a money
     * column declared as one of them is the same mistake written larger: `integer('loyalty_point')` keeps no fraction
     * at all and `float` keeps an approximation of one. Which of them is wrong for which column is the caller's
     * judgement, not the scanner's.
     *
     * A method missing from this list does not merely go unread -- it can make the scan give a WRONG ANSWER, which is
     * why `json`, the three other text lengths and `mediumInteger` were added on 2026-12-05. `reviews.attachment` is
     * the proof: `2023_10_30_152005` makes it `json()` in `up()` and `string()` in `down()`, and with `json` unread
     * the LAST FORWARD declaration a caller could see was the `string` of `2023_06_04_210726`. A caller asking what
     * production declares that column was told `string`, confidently, and was wrong. The same blind spot hid
     * `shops.setup_guide_app`, which `2025_05_19_125200` creates a `json` and one fixture built as a `longText`.
     *
     * Date, time and enum columns are still unread. That is a real gap and not a silent one: a fixture that declares
     * `dateTime` where production declares `timestamp` is invisible to every caller of this scanner, and closing it
     * is its own increment. What is NOT acceptable is a half-read type -- one whose `up()` form is unread while an
     * older forward declaration of the same column is read -- because that is the wrong answer above rather than a
     * missing one. Every type added here is added in both directions at once.
     */
    private const COLUMN_TYPES = [
        'decimal' => 'decimal',
        'unsignedDecimal' => 'decimal',
        'float' => 'float',
        'double' => 'double',
        'integer' => 'integer',
        'unsignedInteger' => 'unsignedInteger',
        'bigInteger' => 'bigInteger',
        'unsignedBigInteger' => 'unsignedBigInteger',
        'smallInteger' => 'smallInteger',
        'unsignedSmallInteger' => 'unsignedSmallInteger',
        'tinyInteger' => 'tinyInteger',
        'unsignedTinyInteger' => 'unsignedTinyInteger',
        'mediumInteger' => 'mediumInteger',
        'unsignedMediumInteger' => 'unsignedMediumInteger',
        'string' => 'string',
        'char' => 'char',
        'tinyText' => 'tinyText',
        'text' => 'text',
        'mediumText' => 'mediumText',
        'longText' => 'longText',
        'json' => 'json',
        'jsonb' => 'jsonb',
        'boolean' => 'boolean',
    ];

    /** The types whose second and third arguments are a precision and a scale, and which therefore have one to compare. */
    private const TYPES_WITH_A_PRECISION = ['decimal', 'float', 'double'];

    /**
     * Every column declaration in one file's code that could carry money, resolved ones and unresolved ones together.
     *
     * An unresolved declaration carries null in the part that could not be read, and `unresolved` names which part.
     *
     * @return list<array{file: string, line: int, method: ?string, table: ?string, column: ?string, type: string, precision: ?int, scale: ?int, implicit: bool, form: string, unresolved: list<string>}>
     */
    public function declarationsIn(string $code, string $file): array
    {
        $tokens = token_get_all($code);
        $constants = $this->constantsIn($tokens);
        $declarations = [];
        $tableOfDepth = [];
        $verbOfDepth = [];
        $methodOfDepth = [];
        $pendingTable = null;
        $pendingVerb = null;
        $pendingTableIsUnread = false;
        $pendingMethod = null;
        $arrowTable = null;
        $arrowVerb = null;
        $delegated = [];
        $depth = 0;
        $count = count($tokens);

        for ($index = 0; $index < $count; $index++) {
            $token = $tokens[$index];

            if ($token === ';') {
                $arrowTable = null;
                $arrowVerb = null;
                continue;
            }

            if ($token === '{') {
                $depth++;
                if ($pendingTable !== null || $pendingTableIsUnread) {
                    $tableOfDepth[$depth] = $pendingTable;
                    $verbOfDepth[$depth] = $pendingVerb;
                    $pendingTable = null;
                    $pendingVerb = null;
                    $pendingTableIsUnread = false;
                }
                if ($pendingMethod !== null) {
                    $methodOfDepth[$depth] = $pendingMethod;
                    $pendingMethod = null;
                }
                continue;
            }

            if ($token === '}') {
                unset($tableOfDepth[$depth], $verbOfDepth[$depth], $methodOfDepth[$depth]);
                $depth--;
                continue;
            }

            if (!is_array($token)) {
                continue;
            }

            if ($token[0] === T_FUNCTION || $token[0] === T_FN) {
                $pendingMethod = $this->methodNameAt(tokens: $tokens, index: $index);
                if (!$this->buildsATable(tokens: $tokens, index: $index)) {
                    continue;
                }

                $named = $this->tableNamedBefore(tokens: $tokens, index: $index, constants: $constants);

                // An arrow function has no brace to hang the table on, so it holds until the statement ends.
                if ($token[0] === T_FN) {
                    $arrowTable = $named['table'];
                    $arrowVerb = $named['verb'];
                    continue;
                }

                $pendingTable = $named['table'];
                $pendingVerb = $named['verb'];
                $pendingTableIsUnread = $named['found'];
                continue;
            }

            if ($token[0] === T_DOUBLE_COLON) {
                $method = $this->ownMethodCalledAt(tokens: $tokens, index: $index);
                $under = $arrowTable ?? $this->innermost(ofDepth: $tableOfDepth, depth: $depth);
                if ($method !== null && $under !== null) {
                    $delegated[$method][$under] = true;
                }
                continue;
            }

            if ($token[0] === T_STRING && isset(self::COLUMN_TYPES[$token[1]]) && $this->isACallOn(tokens: $tokens, index: $index)) {
                $declaration = $this->blueprintDeclaration(tokens: $tokens, index: $index, constants: $constants, type: self::COLUMN_TYPES[$token[1]]);
                if ($declaration === null) {
                    continue;
                }

                $declarations[] = $declaration + [
                    'file' => $file,
                    'line' => $token[2],
                    'method' => $this->innermost(ofDepth: $methodOfDepth, depth: $depth),
                    'table' => $arrowTable ?? $this->innermost(ofDepth: $tableOfDepth, depth: $depth),
                    'verb' => $arrowVerb ?? $this->innermost(ofDepth: $verbOfDepth, depth: $depth),
                    'nullable' => $this->chainSaysNullable(tokens: $tokens, index: $index),
                ];
                continue;
            }

            if ($token[0] === T_CONSTANT_ENCAPSED_STRING && stripos($token[1], 'ALTER TABLE') !== false) {
                $alteration = $this->alterStatement(literal: $token[1]);
                if ($alteration !== null) {
                    $declarations[] = $alteration + [
                        'file' => $file,
                        'line' => $token[2],
                        'method' => $this->innermost(ofDepth: $methodOfDepth, depth: $depth),
                    ];
                }
            }
        }

        $declarations = array_map(
            fn (array $declaration): array => $this->tableOfTheCreateThatCallsIt(declaration: $declaration, delegated: $delegated),
            $declarations,
        );

        return array_map(fn (array $declaration): array => $this->withUnresolvedParts($declaration), $declarations);
    }

    /**
     * The table of the `Schema::create` that CALLS this method, for a declaration made inside a method that is
     * nobody's second argument.
     *
     * An owner class states its shape in `declare(Blueprint $table)` and builds it in
     * `Schema::create('t', static fn (Blueprint $table) => self::declare($table))`. The method takes a Blueprint, so
     * the scan reads its columns, but no string argument precedes it, so every column it declares was dropped. Both
     * halves live in the one file, so the resolution needs no cross-file lookup: a method called under exactly one
     * table declares that table's columns, and a method called under two is left unresolved rather than guessed at.
     *
     * @param  array<string, mixed>  $declaration
     * @param  array<string, array<string, true>>  $delegated
     * @return array<string, mixed>
     */
    private function tableOfTheCreateThatCallsIt(array $declaration, array $delegated): array
    {
        if (($declaration['table'] ?? null) !== null || ($declaration['method'] ?? null) === null) {
            return $declaration;
        }

        $tables = array_keys($delegated[$declaration['method']] ?? []);
        if (count($tables) !== 1) {
            return $declaration;
        }

        $declaration['table'] = $tables[0];

        return $declaration;
    }

    /** The name of the method in `self::name(` or `static::name(`, which is a call this file makes on itself. */
    private function ownMethodCalledAt(array $tokens, int $index): ?string
    {
        $before = $this->previousMeaningful(tokens: $tokens, index: $index - 1);
        if ($before === null || !is_array($tokens[$before])) {
            return null;
        }

        $caller = $tokens[$before][1];
        if ($caller !== 'self' && $caller !== 'static') {
            return null;
        }

        $name = $this->nextMeaningful(tokens: $tokens, index: $index + 1);
        $called = $name === null ? null : $this->wordAt(tokens: $tokens, index: $name);
        if ($called === null) {
            return null;
        }

        $parenthesis = $this->nextMeaningful(tokens: $tokens, index: $name + 1);

        return $parenthesis !== null && $tokens[$parenthesis] === '(' ? $called : null;
    }

    /**
     * The constants a file declares, so that `Schema::create(self::TABLE, ...)` names a table and
     * `decimal('amount', self::DIGITS, 3)` names a precision, rather than both reading as nothing.
     */
    private function constantsIn(array $tokens): array
    {
        $constants = [];
        $count = count($tokens);

        for ($index = 0; $index < $count; $index++) {
            if (!is_array($tokens[$index]) || $tokens[$index][0] !== T_CONST) {
                continue;
            }

            $name = $this->nextMeaningful(tokens: $tokens, index: $index + 1);
            $equals = $name === null ? null : $this->nextMeaningful(tokens: $tokens, index: $name + 1);
            $value = $equals === null || $tokens[$equals] !== '=' ? null : $this->nextMeaningful(tokens: $tokens, index: $equals + 1);

            if ($value === null || !is_array($tokens[$value])) {
                continue;
            }

            if ($tokens[$value][0] === T_CONSTANT_ENCAPSED_STRING) {
                $constants[$tokens[$name][1]] = $this->valueOf(text: $tokens[$value][1]);
            } elseif ($tokens[$value][0] === T_LNUMBER) {
                $constants[$tokens[$name][1]] = (int) $tokens[$value][1];
            }
        }

        return $constants;
    }

    /**
     * Whether the closure starting at this token is a table builder: its first parameter is a `Blueprint`, or it is
     * untyped and carries one of the names the harness gives a blueprint. Some fixtures leave the type off.
     */
    private function buildsATable(array $tokens, int $index): bool
    {
        $count = count($tokens);

        for ($cursor = $index + 1; $cursor < min($index + 12, $count); $cursor++) {
            $token = $tokens[$cursor];

            if (is_array($token) && $token[0] === T_STRING && $token[1] === 'Blueprint') {
                return true;
            }

            if (is_array($token) && $token[0] === T_VARIABLE) {
                return in_array($token[1], self::BLUEPRINT_PARAMETER_NAMES, true);
            }

            if ($token === ')' || $token === '{' || $token === ';') {
                return false;
            }
        }

        return false;
    }

    /**
     * The table named by the argument before this closure: `create('users', function (Blueprint $table) ...)`.
     *
     * `found` says whether an argument was there at all, so that a table named by a variable is told apart from a
     * closure that is nobody's second argument. `verb` is the method the closure is an argument to -- `create` or
     * `table` on the facade, or a helper's own name -- which is how a declaration that BUILDS a table is told from one
     * that adds a column to a table already built. The scanner reads both the same way on purpose, because a money
     * precision is wrong wherever it is written; only a guard that counts a table's whole shape needs the difference.
     *
     * @return array{table: ?string, found: bool, verb: ?string}
     */
    private function tableNamedBefore(array $tokens, int $index, array $constants): array
    {
        $before = $this->previousMeaningful(tokens: $tokens, index: $index - 1);
        if ($before !== null && is_array($tokens[$before]) && $tokens[$before][0] === T_STATIC) {
            $before = $this->previousMeaningful(tokens: $tokens, index: $before - 1);
        }

        // `Schema::table(table: 'coupons', callback: function (Blueprint $table) ...)`: the repository's own standard is
        // named arguments, so the label is stepped over to reach the comma and the argument before it.
        if ($before !== null && $tokens[$before] === ':') {
            $label = $this->previousMeaningful(tokens: $tokens, index: $before - 1);
            $before = $label === null ? null : $this->previousMeaningful(tokens: $tokens, index: $label - 1);
        }

        $comma = $before;
        if ($comma === null || $tokens[$comma] !== ',') {
            return ['table' => null, 'found' => false, 'verb' => null];
        }

        $argument = $this->previousMeaningful(tokens: $tokens, index: $comma - 1);
        if ($argument === null) {
            return ['table' => null, 'found' => false, 'verb' => null];
        }

        $verb = $this->verbOfTheCallNaming(tokens: $tokens, index: $argument);
        $token = $tokens[$argument];

        if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
            return ['table' => $this->valueOf(text: $token[1]), 'found' => true, 'verb' => $verb];
        }

        if (is_array($token) && $token[0] === T_STRING && isset($constants[$token[1]])) {
            return ['table' => $constants[$token[1]], 'found' => true, 'verb' => $verb];
        }

        return ['table' => null, 'found' => true, 'verb' => $verb];
    }

    /** The method the table-naming argument was passed to: `create`, `table`, or a helper's own name. */
    private function verbOfTheCallNaming(array $tokens, int $index): ?string
    {
        $open = $this->previousMeaningful(tokens: $tokens, index: $index - 1);

        // `Schema::create(table: 'users', callback: ...)`: step over this argument's own label as well.
        if ($open !== null && $tokens[$open] === ':') {
            $label = $this->previousMeaningful(tokens: $tokens, index: $open - 1);
            $open = $label === null ? null : $this->previousMeaningful(tokens: $tokens, index: $label - 1);
        }

        if ($open === null || $tokens[$open] !== '(') {
            return null;
        }

        $name = $this->previousMeaningful(tokens: $tokens, index: $open - 1);
        if ($name === null || !is_array($tokens[$name]) || $tokens[$name][0] !== T_STRING) {
            return null;
        }

        return $tokens[$name][1];
    }

    /** Whether this `decimal` token is a method call (`$table->decimal(`) rather than a word that happens to read the same. */
    private function isACallOn(array $tokens, int $index): bool
    {
        $before = $this->previousMeaningful(tokens: $tokens, index: $index - 1);
        $after = $this->nextMeaningful(tokens: $tokens, index: $index + 1);

        return $before !== null
            && is_array($tokens[$before])
            && in_array($tokens[$before][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)
            && $after !== null
            && $tokens[$after] === '(';
    }

    /**
     * Whether a column declaration's own modifier chain makes it nullable.
     *
     * Read from the chain and not from the type, because nullability is never in the arguments: `->nullable()` is a call
     * on what the column call returns. The chain is walked from this call's closing bracket to the end of the statement,
     * so a `->default(null)` or a `->change()` further along is seen, and the NEXT column's chain is not.
     *
     * `->nullable(false)` is Laravel's way of saying NOT NULL explicitly and is read as such; anything else inside the
     * brackets -- a variable, a constant -- cannot be judged, and the column is reported NOT nullable, which is the
     * declaration's own default. A guard built on this therefore understates how lax a fixture is rather than inventing
     * laxity that is not written down.
     */
    private function chainSaysNullable(array $tokens, int $index): bool
    {
        $cursor = $this->nextMeaningful(tokens: $tokens, index: $index + 1);
        if ($cursor === null || $tokens[$cursor] !== '(') {
            return false;
        }

        $depth = 0;
        $count = count($tokens);

        for (; $cursor < $count; $cursor++) {
            $token = $tokens[$cursor];

            if ($token === '(') {
                $depth++;

                continue;
            }

            if ($token === ')') {
                $depth--;

                continue;
            }

            // The statement ends, and with it this column's chain. A comma at depth zero ends it too: that is an
            // argument list, not a chain.
            if ($depth === 0 && ($token === ';' || $token === ',')) {
                return false;
            }

            // Depth zero is the chain itself: the walk starts on the column call's own opening bracket, so its arguments
            // are depth one and a `nullable` nested in them is somebody else's.
            if ($depth !== 0 || !is_array($token) || $token[0] !== T_STRING || $token[1] !== 'nullable') {
                continue;
            }

            if (!$this->isACallOn(tokens: $tokens, index: $cursor)) {
                continue;
            }

            $inside = $this->nextMeaningful(tokens: $tokens, index: $cursor + 2);

            return $inside === null
                || !is_array($tokens[$inside])
                || strtolower((string) $tokens[$inside][1]) !== 'false';
        }

        return false;
    }

    /**
     * The column, type, precision and scale of one column declaration, with nulls where an argument is not a literal.
     *
     * A type that carries no precision reports none: an `integer('loyalty_point')` has no scale to compare, and saying
     * it has one of zero would read as a declaration somebody made.
     *
     * @return ?array{column: ?string, type: string, precision: ?int, scale: ?int, implicit: bool, form: string}
     */
    private function blueprintDeclaration(array $tokens, int $index, array $constants, string $type): ?array
    {
        $arguments = $this->argumentsAt(tokens: $tokens, index: $index + 1);
        if ($arguments === null) {
            return null;
        }

        $carriesPrecision = in_array($type, self::TYPES_WITH_A_PRECISION, true);
        $spread = $this->spreadsItsArguments(arguments: $arguments);
        $named = $carriesPrecision && !$spread && count($arguments) >= 3;

        if ($carriesPrecision && $spread) {
            return [
                'column' => $this->stringArgument(argument: $arguments[0] ?? null, constants: $constants),
                'type' => $type,
                'precision' => null,
                'scale' => null,
                'implicit' => false,
                'form' => 'blueprint',
            ];
        }

        return [
            'column' => $this->stringArgument(argument: $arguments[0] ?? null, constants: $constants),
            'type' => $type,
            'precision' => $named ? $this->integerArgument(argument: $arguments[1], constants: $constants) : ($carriesPrecision ? self::IMPLICIT_PRECISION : null),
            'scale' => $named ? $this->integerArgument(argument: $arguments[2], constants: $constants) : ($carriesPrecision ? self::IMPLICIT_SCALE : null),
            'implicit' => $carriesPrecision && !$named,
            'form' => 'blueprint',
        ];
    }

    /**
     * Whether a call spreads an array into its arguments, as `decimal('payment_amount', ...self::scale())` does.
     *
     * Such a call names a precision that only running the code would give, so it is reported as unread rather than as
     * the defaults of a call that named none: `BuildsPaymentRequestsTable` reads its scale out of the migration, and a
     * scan that took it for `decimal(8, 2)` would accuse the one fixture that already does this right.
     */
    private function spreadsItsArguments(array $arguments): bool
    {
        foreach ($arguments as $argument) {
            foreach ($argument as $token) {
                if (is_array($token) && $token[0] === T_ELLIPSIS) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The table, column, precision and scale of a raw `ALTER TABLE ... MODIFY COLUMN ... DECIMAL(p,s)`.
     *
     * @return ?array{table: string, column: string, type: string, precision: int, scale: int, implicit: bool, form: string}
     */
    private function alterStatement(string $literal): ?array
    {
        $found = preg_match(
            '/ALTER\s+TABLE\s+`?(\w+)`?\s+MODIFY\s+COLUMN\s+`?(\w+)`?\s+DECIMAL\s*\(\s*(\d+)\s*,\s*(\d+)\s*\)/i',
            $literal,
            $matches,
        );

        if ($found !== 1) {
            return null;
        }

        return [
            'table' => $matches[1],
            'column' => $matches[2],
            'type' => 'decimal',
            'precision' => (int) $matches[3],
            'scale' => (int) $matches[4],
            'implicit' => false,
            'form' => 'sql',
            // An ALTER that does not say NOT NULL leaves the column nullable, which is what MySQL does with a bare MODIFY.
            'nullable' => stripos($literal, 'NOT NULL') === false,
        ];
    }

    /**
     * Which parts of a declaration could not be read, named so that a caller can report them rather than drop them.
     *
     * A type that carries no precision is not unresolved for want of one: there was nothing there to read.
     */
    private function withUnresolvedParts(array $declaration): array
    {
        $parts = in_array($declaration['type'], self::TYPES_WITH_A_PRECISION, true)
            ? ['table', 'column', 'precision', 'scale']
            : ['table', 'column'];

        $unresolved = [];
        foreach ($parts as $part) {
            if ($declaration[$part] === null) {
                $unresolved[] = $part;
            }
        }

        $declaration['unresolved'] = $unresolved;

        return $declaration;
    }

    /**
     * The argument lists of a call, one list of tokens per argument, or null if the token at `$index` opens no call.
     *
     * @return ?list<list<array|string>>
     */
    private function argumentsAt(array $tokens, int $index): ?array
    {
        $open = $this->nextMeaningful(tokens: $tokens, index: $index);
        if ($open === null || $tokens[$open] !== '(') {
            return null;
        }

        $arguments = [];
        $current = [];
        $depth = 0;
        $count = count($tokens);

        for ($cursor = $open; $cursor < $count; $cursor++) {
            $token = $tokens[$cursor];

            if ($token === '(' || $token === '[') {
                $depth++;
                if ($depth === 1) {
                    continue;
                }
            }

            if ($token === ')' || $token === ']') {
                $depth--;
                if ($depth === 0) {
                    $arguments[] = $current;

                    return $arguments;
                }
            }

            if ($token === ',' && $depth === 1) {
                $arguments[] = $current;
                $current = [];
                continue;
            }

            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $current[] = $token;
        }

        return null;
    }

    /** The value of an argument that is one string literal, or one string constant of the same file; null otherwise. */
    private function stringArgument(?array $argument, array $constants): ?string
    {
        $token = $this->soleToken(argument: $argument);

        if ($token === null) {
            return null;
        }

        if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
            return $this->valueOf(text: $token[1]);
        }

        return $token[0] === T_STRING && is_string($constants[$token[1]] ?? null) ? $constants[$token[1]] : null;
    }

    /** The value of an argument that is one integer literal or one integer constant of the same file; null otherwise. */
    private function integerArgument(?array $argument, array $constants): ?int
    {
        $token = $this->soleToken(argument: $argument);

        if ($token === null) {
            return null;
        }

        if ($token[0] === T_LNUMBER) {
            return (int) $token[1];
        }

        return $token[0] === T_STRING && is_int($constants[$token[1]] ?? null) ? $constants[$token[1]] : null;
    }

    /**
     * The one token an argument amounts to, reading `self::DIGITS` as `DIGITS`; null when it is more than one value.
     *
     * @return ?array{0: int, 1: string, 2: int}
     */
    private function soleToken(?array $argument): ?array
    {
        $tokens = array_values(array_filter(
            array_filter((array) $argument, 'is_array'),
            fn (array $token) => $token[0] !== T_DOUBLE_COLON && !($token[0] === T_STRING && in_array(strtolower($token[1]), ['self', 'static'], true)),
        ));

        return count($tokens) === 1 ? $tokens[0] : null;
    }

    /** The name a named function declares, so that a declaration can say whether it is in `up()` or in `down()`. */
    private function methodNameAt(array $tokens, int $index): ?string
    {
        $name = $this->nextMeaningful(tokens: $tokens, index: $index + 1);
        if ($name === null) {
            return null;
        }

        if ($tokens[$name] === '&') {
            $name = $this->nextMeaningful(tokens: $tokens, index: $name + 1);
        }

        return $name === null ? null : $this->wordAt(tokens: $tokens, index: $name);
    }

    /**
     * The identifier this token spells, whatever token the tokenizer gave it.
     *
     * PHP 7 let a class name its methods after reserved words, and the harness's owner classes use that:
     * `ProviderFulfillmentsTable::declare()` is tokenized `T_DECLARE`, not `T_STRING`, so a reader that asks only for
     * `T_STRING` learns neither the method a column is declared in nor the method a `self::` call names. Both halves
     * of the owner pattern were invisible for that one reason.
     */
    private function wordAt(array $tokens, int $index): ?string
    {
        $token = $tokens[$index] ?? null;
        if (!is_array($token)) {
            return null;
        }

        return preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $token[1]) === 1 ? $token[1] : null;
    }

    /** The innermost scope — the table being built, or the function being declared — that is still open at this depth. */
    private function innermost(array $ofDepth, int $depth): ?string
    {
        for ($cursor = $depth; $cursor >= 0; $cursor--) {
            if (array_key_exists($cursor, $ofDepth)) {
                return $ofDepth[$cursor];
            }
        }

        return null;
    }

    private function nextMeaningful(array $tokens, int $index): ?int
    {
        $count = count($tokens);

        for ($cursor = $index; $cursor < $count; $cursor++) {
            if (!is_array($tokens[$cursor]) || !in_array($tokens[$cursor][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $cursor;
            }
        }

        return null;
    }

    private function previousMeaningful(array $tokens, int $index): ?int
    {
        for ($cursor = $index; $cursor >= 0; $cursor--) {
            if (!is_array($tokens[$cursor]) || !in_array($tokens[$cursor][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $cursor;
            }
        }

        return null;
    }

    /** The value a quoted string holds, without its quotes and without the escaping of the quote it was written with. */
    private function valueOf(string $text): string
    {
        $quote = $text[0] ?? '';
        if ($quote !== "'" && $quote !== '"') {
            return $text;
        }

        return str_replace('\\' . $quote, $quote, substr($text, 1, -1));
    }
}
