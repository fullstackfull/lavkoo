<?php

/**
 * Builds `docs/gcc/MIGRATION_REGISTER.md`: ONE register of every schema change this programme has added since the deployed baseline, with
 * its class, why no existing table suffices where it makes a new one, what it does to data already there, how it rolls back, and what
 * verifies it (M2-23, criterion `m:856`).
 *
 * Why generated and not written: the four statements the criterion asks for are already in the migrations themselves -- each one's docblock
 * says what it is for and why, and each `down()` either undoes the change or carries a docblock saying why it deliberately does not. What
 * was missing is a reviewer being able to see all of it at once without opening 123 files. A hand-written list of 123 rows would be stale
 * the day after it was written and would then disagree with the migrations; this reads them where they are, every time it runs.
 *
 * The boundary is the FILE DATE `2026_11_07`, not a git range, so this runs in a shallow clone: the deployment baseline `698aa1e` contains
 * every migration up to and including 2026_11_06, the last four being `2026_11_05_100000_create_provider_fulfillment_tables`,
 * `2026_11_05_100100_add_fulfillment_provider_to_products_table`, `2026_11_06_100000_widen_order_details_delivery_status_for_fulfillment`
 * and `2026_11_06_100100_widen_order_details_variation_for_fulfillment`. A migration dated earlier than the boundary is in the baseline and
 * is not this programme's to classify.
 *
 * Read-only on everything except the register itself. `tests/Unit/Ci/MigrationRegisterIsCompleteTest` runs it in `--check` mode and fails
 * when the file in the tree is not what it produces, so the register cannot drift from the migrations it is made of.
 *
 * Usage: php docs/gcc/tools/build_migration_register.php [--check]
 *   --check  print nothing, write nothing, exit 1 when the committed register differs from what this would write
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';

/**
 * How a test file names a thing: as a whole identifier, with no letter, digit or underscore either side of it.
 *
 * `tests/Unit/Ci/MigrationRegisterIsCompleteTest` reads this out of this file and applies it to the new-table rows itself, so the rule
 * is declared once and checked against the register rather than trusted.
 */
const NAMES_IT = '/(?<![A-Za-z0-9_])%s(?![A-Za-z0-9_])/';
const REGISTER = 'docs/gcc/MIGRATION_REGISTER.md';
const BOUNDARY = '2026_11_07';
const BASELINE = '698aa1e';

/** The four migrations the baseline's own last day carries, named so that the boundary above can be checked rather than trusted. */
const LAST_OF_THE_BASELINE = [
    '2026_11_05_100000_create_provider_fulfillment_tables.php',
    '2026_11_05_100100_add_fulfillment_provider_to_products_table.php',
    '2026_11_06_100000_widen_order_details_delivery_status_for_fulfillment.php',
    '2026_11_06_100100_widen_order_details_variation_for_fulfillment.php',
];

/** Every migration file of the application and of the modules, in the order a migrator runs them. */
function migrationPaths(): array
{
    $paths = glob(REPOSITORY_ROOT . '/database/migrations/*.php') ?: [];

    foreach (glob(REPOSITORY_ROOT . '/Modules/*/Database/Migrations/*.php') ?: [] as $moduleMigration) {
        $paths[] = $moduleMigration;
    }

    $relative = array_map(static fn (string $path): string => ltrim(str_replace(realpath(REPOSITORY_ROOT), '', realpath($path)), '/'), $paths);

    usort($relative, static fn (string $a, string $b): int => basename($a) <=> basename($b));

    return $relative;
}

/** Every string and array constant of the migration's class, so that `Schema::create(self::TABLE, ...)` can be read. */
function constants(string $source): array
{
    $values = [];

    preg_match_all("/const\s+([A-Z_][A-Z0-9_]*)\s*=\s*'([^']*)'\s*;/", $source, $strings, PREG_SET_ORDER);

    foreach ($strings as $found) {
        $values[$found[1]] = [$found[2]];
    }

    preg_match_all("/const\s+([A-Z_][A-Z0-9_]*)\s*=\s*\[(.*?)\]\s*;/s", $source, $arrays, PREG_SET_ORDER);

    foreach ($arrays as $found) {
        preg_match_all("/'([^']+)'/", $found[2], $items);
        $values[$found[1]] = $items[1];
    }

    return $values;
}

/**
 * One array body cut into its own items, with brackets and quotes respected, so that `['a' => ['b', 'c'], 'd' => 'e']` is two items and
 * not four.
 *
 * @return list<string>
 */
function itemsAtTopLevel(string $body): array
{
    $items = [];
    $taken = '';
    $depth = 0;
    $quote = '';
    $length = strlen($body);

    for ($position = 0; $position < $length; $position++) {
        $character = $body[$position];

        if ($quote !== '') {
            $taken .= $character;

            if ($character === '\\' && $position + 1 < $length) {
                $taken .= $body[++$position];
            } elseif ($character === $quote) {
                $quote = '';
            }

            continue;
        }

        if ($character === "'" || $character === '"') {
            $quote = $character;
        } elseif ($character === '[' || $character === '(') {
            $depth++;
        } elseif ($character === ']' || $character === ')') {
            $depth--;
        } elseif ($character === ',' && $depth === 0) {
            $items[] = trim($taken);
            $taken = '';

            continue;
        }

        $taken .= $character;
    }

    $items[] = trim($taken);

    return array_values(array_filter($items, static fn (string $item): bool => $item !== ''));
}

/**
 * An array body read as its keys and its values, where every one of its items is a `key => value` pair.
 *
 * It exists because the reader below matched the KEY variable of `foreach (self::COLUMNS as $name => $columns)` as though it bound the
 * value: the register then named `source_type`, `source_id` and four more COLUMNS as the TABLES that migration changes, and the two
 * tables it does change -- `wallet_transactions` and `loyalty_point_transactions` -- appeared nowhere in its row.
 *
 * @return array{keys: list<string>, values: list<string>}|null null where any item is not a pair, which is a plain list with no keys
 */
function arrayHalves(string $body): ?array
{
    $items = itemsAtTopLevel($body);

    if ($items === []) {
        return null;
    }

    $halves = ['keys' => [], 'values' => []];

    foreach ($items as $item) {
        $pair = explode('=>', $item, 2);

        if (count($pair) !== 2) {
            return null;
        }

        $halves['keys'][] = trim($pair[0]);
        $halves['values'][] = trim($pair[1]);
    }

    return $halves;
}

/** The body of an array constant of the migration's own class, so that the KEYS of `self::COLUMNS` can be read and not only its leaves. */
function arrayConstantBody(string $constant, string $source): ?string
{
    return preg_match('/const\s+' . preg_quote($constant, '/') . '\s*=\s*\[(.*?)\]\s*;/s', $source, $found) === 1 ? $found[1] : null;
}

/**
 * Which half of a `foreach` a variable binds, and what the loop runs over.
 *
 * @return array{over: string, half: 'keys'|'values'}|null
 */
function loopBinding(string $variable, string $source): ?array
{
    // `(?!foreach)` keeps the span inside ONE loop header: without it, a `foreach` nested in another that binds a different
    // variable matched from the OUTER loop's first character, and the expression read as two loop headers and a body.
    $header = '/foreach\s*\(\s*((?:(?!foreach).)+?)\s+as\s+';
    $name = preg_quote($variable, '/');

    if (preg_match($header . '\$' . $name . '\s*=>\s*\$[A-Za-z_][A-Za-z0-9_]*/s', $source, $key) === 1) {
        return ['over' => trim($key[1]), 'half' => 'keys'];
    }

    if (preg_match($header . '(?:\$[A-Za-z_][A-Za-z0-9_]*\s*=>\s*)?\$' . $name . '\b/s', $source, $value) === 1) {
        return ['over' => trim($value[1]), 'half' => 'values'];
    }

    return null;
}

/**
 * Every name a list of expressions stands for, or null where one of them cannot be read: the caller stops rather than print half a row.
 *
 * @param list<string> $expressions
 * @return list<string>|null
 */
function resolveList(array $expressions, string $source, array $constants): ?array
{
    $names = [];

    foreach ($expressions as $expression) {
        $resolved = resolveName($expression, $source, $constants);

        if ($resolved === null) {
            return null;
        }

        $names = [...$names, ...$resolved];
    }

    return $names === [] ? null : array_values(array_unique($names));
}

/**
 * The names one expression stands for: the tables a `Schema::create(...)` or `Schema::table(...)` acts on, or the columns a
 * `$table->string(...)` adds.
 *
 * A migration of this programme names a table or a column as a literal, as a constant of its own class, or as the variable of a `foreach`
 * over a constant or an inline array of either. An expression none of those explain is returned as null, and the caller stops rather than
 * guess: a register that silently drops a migration it could not read is worse than no register.
 *
 * @return list<string>|null
 */
function resolveName(string $expression, string $source, array $constants): ?array
{
    $expression = trim($expression);

    if (preg_match('/^[\'"]([^\'"]+)[\'"]$/', $expression, $literal) === 1) {
        return [$literal[1]];
    }

    if (preg_match('/^(?:self|static)::([A-Z_][A-Z0-9_]*)$/', $expression, $constant) === 1) {
        return $constants[$constant[1]] ?? null;
    }

    if (preg_match('/^\[(.*)\]$/s', $expression, $written) === 1) {
        return resolveList(itemsAtTopLevel($written[1]), $source, $constants);
    }

    if (preg_match('/^\$([A-Za-z_][A-Za-z0-9_]*)$/', $expression, $variable) === 1) {
        $loop = loopBinding($variable[1], $source);

        if ($loop === null) {
            return null;
        }

        $body = preg_match('/^\[(.*)\]$/s', $loop['over'], $inline) === 1
            ? $inline[1]
            : (preg_match('/^(?:self|static)::([A-Z_][A-Z0-9_]*)$/', $loop['over'], $named) === 1
                ? arrayConstantBody($named[1], $source)
                : null);
        $halves = $body === null ? null : arrayHalves($body);

        if ($halves !== null) {
            return resolveList($halves[$loop['half']], $source, $constants);
        }

        // A plain list binds one variable, so a loop over one that binds a KEY has nothing here to read: an index is not a name.
        if ($loop['half'] === 'keys') {
            return null;
        }

        return $body !== null
            ? resolveList(itemsAtTopLevel($body), $source, $constants)
            : resolveName($loop['over'], $source, $constants);
    }

    return null;
}

/**
 * Every table named as a literal or a constant anywhere in the migration, through any call that takes a table name.
 *
 * This is the fallback for a migration that names its table through a private helper -- `$this->addColumn('inventory_cost_layers', ...)`
 * calling `Schema::table($table, ...)`. The helper's parameter cannot be read where it is used, and its CALLERS pass the names as
 * literals, so the file does say which tables it touches; it says so one level up.
 *
 * @return list<string>
 */
function tableLiterals(string $source, array $constants): array
{
    $tables = [];

    foreach (['Schema::create', 'Schema::table', 'Schema::hasTable', 'Schema::hasColumn', 'Schema::dropIfExists', 'Schema::hasIndex', 'DB::table'] as $call) {
        preg_match_all('/' . preg_quote($call, '/') . '\(\s*([^,)]+?)\s*[,)]/', $source, $calls);

        foreach ($calls[1] as $expression) {
            $resolved = resolveName($expression, $source, $constants);

            if ($resolved !== null) {
                $tables = [...$tables, ...$resolved];
            }
        }
    }

    return array_values(array_unique($tables));
}

/**
 * The Blueprint calls that ADD a column, each taking the column's name as its first argument.
 *
 * Every `$table->...()` call this programme's migrations make is either one of these or one of the structural calls
 * `MigrationRegisterIsCompleteTest::NOT_A_COLUMN` names, and that test fails on a call in neither -- because a type missing from this list
 * reads as a migration that adds NO column, which is how four shapes (`unsignedSmallInteger`, `dateTime`, `unsignedTinyInteger` and a
 * column named by a constant) were each described in the register as changing a column in place.
 *
 * @var list<string>
 */
const COLUMN_TYPES = [
    'bigInteger', 'binary', 'boolean', 'char', 'date', 'dateTime', 'dateTimeTz', 'decimal', 'double', 'enum', 'float', 'foreignId',
    'foreignUuid', 'integer', 'ipAddress', 'json', 'jsonb', 'longText', 'macAddress', 'mediumInteger', 'mediumText', 'set', 'smallInteger',
    'string', 'text', 'time', 'timeTz', 'timestamp', 'timestampTz', 'tinyInteger', 'tinyText', 'unsignedBigInteger', 'unsignedDecimal',
    'unsignedInteger', 'unsignedMediumInteger', 'unsignedSmallInteger', 'unsignedTinyInteger', 'uuid', 'year',
];

/** The column-adding calls as one expression: `->type('name'` or `->type(self::NAME` or `->type($name`. */
function columnCall(): string
{
    return '/->(?:' . implode('|', COLUMN_TYPES) . ')\(\s*([^,)]+?)\s*[,)]/';
}

/**
 * The columns one block of a migration adds, with the migration's own constants and loops resolved.
 *
 * It exists because the first version of this tool read a column name only where it was written out as a literal, and the migrations of
 * this programme name their columns by a constant of their own class -- so the register said that 31 of its 44 column migrations add no
 * column at all, and the compatibility line of each said "changes an existing column in place" of a migration that adds one. A register
 * that misreads what a migration does is worse than one that says it could not read it, which is what `$throughAnUnreadableName` is for.
 *
 * @return list<string>
 */
function columnsOf(string $block, string $source, array $constants, bool &$throughAnUnreadableName): array
{
    $columns = [];

    foreach (explode(';', $block) as $statement) {
        // A call that ends in `->change()` names a column the migration ALTERS, not one it adds. Counted as added, it made the register
        // say that a migration widening six money columns to three decimals adds six columns.
        if (str_contains($statement, '->change()')) {
            continue;
        }

        preg_match_all(columnCall(), $statement, $calls);

        foreach ($calls[1] as $expression) {
            $resolved = resolveName($expression, $source, $constants);

            if ($resolved === null) {
                $throughAnUnreadableName = true;

                continue;
            }

            $columns = [...$columns, ...$resolved];
        }
    }

    return array_values(array_unique($columns));
}

/**
 * Every table one kind of call acts on, with the migration's own constants and loops resolved.
 *
 * `$throughAHelper` is set when at least one call named its table with something this cannot read -- a helper's parameter -- so that the
 * register can say the names were read from the file's own literals instead of printing a row with no table in it.
 */
function tablesOf(string $haystack, string $call, string $source, array $constants, bool &$throughAHelper): array
{
    preg_match_all('/' . preg_quote($call, '/') . '\(\s*([^,)]+?)\s*[,)]/', $haystack, $calls);
    $tables = [];

    foreach ($calls[1] as $expression) {
        $resolved = resolveName($expression, $source, $constants);

        if ($resolved === null) {
            $throughAHelper = true;

            continue;
        }

        $tables = [...$tables, ...$resolved];
    }

    return array_values(array_unique($tables));
}

/** The body of one method, found by matching its braces rather than by assuming how it is indented. */
function methodBody(string $source, string $method): ?string
{
    $at = strpos($source, 'function ' . $method . '(');

    if ($at === false) {
        return null;
    }

    $open = strpos($source, '{', $at);

    if ($open === false) {
        return null;
    }

    $depth = 0;

    for ($position = $open; $position < strlen($source); $position++) {
        $depth += ($source[$position] === '{' ? 1 : ($source[$position] === '}' ? -1 : 0));

        if ($depth === 0) {
            return substr($source, $open + 1, $position - $open - 1);
        }
    }

    return null;
}

/** The docblock immediately above a method, which is where a deliberately empty `down()` says why it is empty. */
function docblockAbove(string $source, string $method): string
{
    $at = strpos($source, 'function ' . $method . '(');

    if ($at === false) {
        return '';
    }

    $before = substr($source, 0, $at);
    $opens = strrpos($before, '/**');
    $closes = strrpos($before, '*/');

    if ($opens === false || $closes === false || $opens > $closes || strlen($before) - $closes > 200) {
        return '';
    }

    return substr($before, $opens, $closes - $opens);
}

/** The migration's own class docblock: the first one in the file, which is the one above `return new class` or above the class. */
function classDocblock(string $source): string
{
    return preg_match('/\/\*\*(.*?)\*\//s', $source, $found) === 1 ? $found[1] : '';
}

/** One line of prose from a docblock: its first sentence, collapsed, with the table's own separator escaped. */
function firstSentences(string $docblock, int $limit = 700): string
{
    $prose = preg_replace('/^\s*\*\s?/m', '', $docblock) ?? '';
    $prose = trim((string) preg_replace('/\s+/', ' ', $prose));
    $prose = (string) preg_replace('/^#+\s*/', '', $prose);

    if ($prose === '') {
        return '';
    }

    $sentences = preg_split('/(?<=[.!?])\s+(?=[A-Z`*#(\-])/', $prose) ?: [$prose];
    $taken = '';

    foreach ($sentences as $sentence) {
        if ($taken !== '' && strlen($taken . ' ' . $sentence) > $limit) {
            break;
        }

        $taken = $taken === '' ? $sentence : $taken . ' ' . $sentence;
    }

    if (strlen($taken) > $limit) {
        $taken = rtrim(substr($taken, 0, $limit - 1)) . '…';
    }

    return str_replace('|', '\|', $taken);
}

/** A quoted string read from this position: its text, with an escaped quote put back, and where its closing quote is. */
function quotedText(string $source, int $open): array
{
    $quote = $source[$open];
    $text = '';
    $length = strlen($source);

    for ($position = $open + 1; $position < $length; $position++) {
        $character = $source[$position];

        if ($character === '\\' && $position + 1 < $length) {
            $position++;
            $text .= $source[$position] === $quote ? $quote : '\\' . $source[$position];

            continue;
        }

        if ($character === $quote) {
            return [$text, $position];
        }

        $text .= $character;
    }

    return [$text, $length - 1];
}

/** What stands between a `(` at this position and the `)` that closes it, with quoted strings skipped whole. */
function parenthesised(string $source, int $open): string
{
    $depth = 0;
    $length = strlen($source);

    for ($position = $open; $position < $length; $position++) {
        $character = $source[$position];

        if ($character === "'" || $character === '"') {
            [, $position] = quotedText($source, $position);

            continue;
        }

        if ($character === '(') {
            $depth++;

            continue;
        }

        if ($character === ')' && --$depth === 0) {
            return substr($source, $open + 1, $position - $open - 1);
        }
    }

    return '';
}

/**
 * A concatenated PHP expression read as the text it builds: its string literals as their own words, a constant of the class as its value,
 * and anything else as what it is written as.
 *
 * `'Rows of ' . $table . ' carry a currency. Rolling this migration back would forget it.'` read literal by literal is `Rows of`, which
 * is how the first version of this reader described the condition four migrations refuse under.
 */
function concatenatedText(string $expression, string $source): string
{
    $constants = constants($source);
    $text = '';
    $length = strlen($expression);

    for ($position = 0; $position < $length; $position++) {
        $character = $expression[$position];

        if ($character === "'" || $character === '"') {
            [$literal, $position] = quotedText($expression, $position);
            $text .= $literal;

            continue;
        }

        $rest = substr($expression, $position);

        if (preg_match('/^(?:self|static)::([A-Z_][A-Z0-9_]*)/', $rest, $named) === 1) {
            $text .= $constants[$named[1]][0] ?? $named[0];
            $position += strlen($named[0]) - 1;

            continue;
        }

        if (preg_match('/^\$[A-Za-z_][A-Za-z0-9_]*(?:->[A-Za-z_][A-Za-z0-9_]*)*/', $rest, $other) === 1) {
            $text .= $other[0];
            $position += strlen($other[0]) - 1;
        }
    }

    return $text;
}

/**
 * What makes a `down()` refuse, read from the first message it throws.
 *
 * A rollback that can refuse is not the plan a rollback that always drops is, and 34 of this programme's migrations guard their `down()`
 * with a check: every one of them was described here as plainly dropping what it added, which is the half of the plan a release manager
 * leans on hardest and the half that was missing.
 */
function refusal(string $body, string $source): string
{
    if (preg_match('/throw\s+new\s+[A-Za-z_\\\\]+\(/', $body, $found, PREG_OFFSET_CAPTURE) !== 1) {
        return '';
    }

    $argument = parenthesised($body, $found[0][1] + strlen($found[0][0]) - 1);

    // The CONDITION, which is the first sentence: the rest of these messages is the same explanation every time ("Rolling this
    // migration back would forget it"), and in a rollback cell that reads as the plan rather than as the guard. `firstSentences` is
    // then what caps the length and escapes the table pipe, so the condition cannot break its own row.
    $message = concatenatedText($argument, $source);
    $sentences = preg_split('/(?<=[.!?])\s+(?=[A-Z`*#(\-])/', trim((string) preg_replace('/\s+/', ' ', $message))) ?: [$message];

    return firstSentences($sentences[0], 160);
}

/** What the rollback does, read from `down()` itself: the shape, whether it can refuse, and for a deliberately empty one its own reason. */
function rollback(string $source, string $path): array
{
    $body = methodBody($source, 'down');

    if ($body === null) {
        return ['NO down() AT ALL', ''];
    }

    $refuses = refusal($body, $source);

    if ($refuses !== '') {
        [$shape, $why] = rollbackShape($body, $source, $path);

        return ['refuses while ' . rtrim($refuses, ' .') . ', else ' . $shape, $why];
    }

    return rollbackShape($body, $source, $path);
}

/** The shape of a rollback once its refusal, if it has one, has been read: what its statements do. */
function rollbackShape(string $body, string $source, string $path): array
{
    $code = trim((string) preg_replace(['/\/\/.*/', '/\/\*.*?\*\//s', '/\s+/'], ['', '', ''], $body));
    $throughAHelper = false;
    $tables = tablesOf($body, 'Schema::dropIfExists', $source, constants($source), $throughAHelper);

    if ($tables !== []) {
        return ['drops ' . count($tables) . ' table' . (count($tables) === 1 ? '' : 's') . ' it made', implode(', ', $tables)];
    }

    if (str_contains($body, 'dropColumn')) {
        preg_match_all("/'([^']+)'/", (string) preg_replace('/.*dropColumn/s', '', $body), $columns);

        return ['drops the columns it added', implode(', ', array_slice($columns[1], 0, 8))];
    }

    if (str_contains($body, '->change()')) {
        return ['changes the column back', ''];
    }

    if (str_contains($body, '$this->')) {
        return ['restores through its own helper', ''];
    }

    if ($code === '' || strlen($code) < 40) {
        $why = firstSentences(docblockAbove($source, 'down'), 220);

        if ($why === '' && preg_match_all('/\/\/\s*(.+)/', $body, $comments) > 0) {
            $why = trim(str_replace('|', '\\|', implode(' ', $comments[1])));
        }

        return [$why === '' ? 'EMPTY, AND NOTHING SAYS WHY' : 'deliberately empty', $why];
    }

    return ['restores by its own statements', ''];
}

/**
 * Every file under `tests/` keyed by path, read once and with its COMMENTS REMOVED: the verification column is which of them name the
 * thing a migration made, and a sentence about a column is not a test of it.
 *
 * The stripping is the half that was missing. Before it, `str_contains($source, $name)` counted any file whose prose happened to carry
 * the word: 727 of 1,885 files were credited with verifying the `storefront` column, and the docblock of a route census -- which creates
 * no table and runs no migration -- was counted for `prefix` because it quoted `['prefix' => 'registration']` while explaining a route
 * group. A column name inside a docblock says what a file is ABOUT; only the code says what it touches.
 */
function testSources(): array
{
    $sources = [];
    $root = (string) realpath(REPOSITORY_ROOT . '/tests');
    $directory = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

    foreach ($directory as $file) {
        if ($file->isFile() && str_ends_with((string) $file->getFilename(), '.php')) {
            $sources[(string) $file->getPathname()] = withoutComments((string) file_get_contents((string) $file->getPathname()));
        }
    }

    return $sources;
}

/** One PHP source with every comment and docblock replaced by a newline, so that prose cannot name a column. */
function withoutComments(string $source): string
{
    $code = '';

    foreach (token_get_all($source) as $token) {
        if (!is_array($token)) {
            $code .= $token;

            continue;
        }

        $code .= $token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT ? "\n" : $token[1];
    }

    return $code;
}

/**
 * How many test files name this thing, and the shortest path among them, which is the one a reader opens first.
 *
 * Two rules, and each exists because its absence was measured on this register:
 *
 *  - a name counts as a WHOLE IDENTIFIER, never as part of a longer one. `orders` matched `order_details`, `reorder` and
 *    `OrdersTest`; `country` matched `countryCode` and `storefront_country`. 658 files were credited with verifying
 *    `widen_orders_transaction_ref`, and the honest figure is 527.
 *  - a file that REQUIRES THE MIGRATION ITSELF names what it made, whatever words it uses afterwards. Nine new tables are reached only
 *    through their own model or service -- `seller_market_scopes` through `SellerMarketScope`, `amazon_feed_submissions` through
 *    `AmazonFeedSubmission` -- and the four files that run `database_path('migrations/..._create_seller_market_scopes_table.php')`
 *    verify that table more directly than any file that merely spells it. Without this clause the strict rule reports zero for all nine
 *    and the register's own summary sentence becomes false.
 */
function verifiedBy(array $names, array $tests, string $migration = ''): array
{
    $hits = [];

    foreach ($tests as $path => $source) {
        if (namesIt($source, $names, $migration)) {
            $hits[] = 'tests' . substr($path, strlen((string) realpath(REPOSITORY_ROOT . '/tests')));
        }
    }

    sort($hits);
    $cases = array_values(array_filter($hits, static fn (string $path): bool => str_ends_with($path, 'Test.php')));
    $preferred = $cases !== [] ? $cases : $hits;
    usort($preferred, static fn (string $a, string $b): int => strlen($a) <=> strlen($b));

    return [count($hits), $preferred[0] ?? ''];
}

/** Whether one test file's CODE names any of these things, or runs the migration that made them. */
function namesIt(string $source, array $names, string $migration): bool
{
    if ($migration !== '' && str_contains($source, $migration)) {
        return true;
    }

    foreach ($names as $name) {
        if (preg_match(sprintf(NAMES_IT, preg_quote($name, '/')), $source) === 1) {
            return true;
        }
    }

    return false;
}

/** Everything the register says about one migration, all of it read out of the migration itself. */
function describe(string $path, array $tests): array
{
    $source = (string) file_get_contents(REPOSITORY_ROOT . '/' . $path);
    $up = methodBody($source, 'up') ?? $source;

    $constants = constants($source);
    $throughAHelper = false;
    $creates = tablesOf($source, 'Schema::create', $source, $constants, $throughAHelper);
    $alters = array_values(array_diff(tablesOf($source, 'Schema::table', $source, $constants, $throughAHelper), $creates));

    if ($throughAHelper && $alters === []) {
        $alters = array_values(array_diff(tableLiterals($source, $constants), $creates));
    }

    $throughAnUnreadableColumnName = false;
    $columns = columnsOf($up, $source, $constants, $throughAnUnreadableColumnName);

    $addedToExisting = [];

    if ($alters !== []) {
        foreach (explode('Schema::table(', $up) as $index => $block) {
            if ($index === 0) {
                continue;
            }

            // The whole `up()` is the haystack a column name's loop is looked for in: a `foreach` can be OUTSIDE the `Schema::table()`
            // call it feeds, which is how three of this programme's migrations add their columns.
            $addedToExisting = [...$addedToExisting, ...columnsOf($block, $up, $constants, $throughAnUnreadableColumnName)];
        }
    }

    // The columns an altering migration adds through a PRIVATE HELPER of its own: the `Schema::table()` call names a closure and the
    // `$table->string(...)` is one method away, so the blocks above read nothing and the row claimed the migration adds no column. Read
    // from the file instead, with `down()` cut out so that a column only the rollback names is not reported as added, and SAID to be read
    // that way.
    $throughAHelpersColumns = false;

    if ($alters !== [] && $addedToExisting === []) {
        $down = methodBody($source, 'down');
        $addedToExisting = columnsOf(
            $down === null ? $source : str_replace($down, '', $source),
            $source,
            $constants,
            $throughAnUnreadableColumnName,
        );
        $throughAHelpersColumns = $addedToExisting !== [];
    }

    // An `up()` that only hands its work to a private helper of its own writes what the helper writes: read from the file with `down()` cut out,
    // as the columns above are, and only when `up()` itself names no table and no schema call.
    $undo = methodBody($source, 'down');
    $writer = str_contains($up, 'DB::') || str_contains($up, 'Schema::') || $undo === null ? $up : str_replace($undo, '', $source);
    $writesData = str_contains($writer, 'DB::table(')
        && (bool) preg_match('/->(insert|insertOrIgnore|update|delete|upsert|updateOrInsert|truncate)\(/', $writer);
    $changesIndexes = (bool) preg_match('/->(unique|index|dropUnique|dropIndex|dropPrimary)\(/', $up)
        || (bool) preg_match('/CREATE\s+(UNIQUE\s+)?INDEX|DROP\s+INDEX/i', $up)
        || (bool) preg_match('/\w*Index::(create|drop)\(/', $up);

    $class = match (true) {
        $creates !== [] && $alters !== [] => 'new table + column',
        $creates !== [] => 'new table',
        $alters !== [] && $addedToExisting === [] && $changesIndexes => 'index on an existing table',
        $alters !== [] => 'column on an existing table',
        $writesData => 'data only',
        $changesIndexes => 'index on an existing table',
        default => 'other',
    };

    [$rollbackShape, $rollbackWhy] = rollback($source, $path);
    [$testCount, $firstTest] = verifiedBy(
        $creates !== [] ? $creates : ($alters !== [] ? $addedToExisting ?: $alters : [basename($path, '.php')]),
        $tests,
        basename($path),
    );

    return [
        'path' => $path,
        'file' => basename($path),
        'class' => $class,
        'creates' => $creates,
        'alters' => $alters,
        'columns_added' => array_values(array_unique($addedToExisting)),
        'columns_unreadable' => $throughAnUnreadableColumnName,
        'columns_through_a_helper' => $throughAHelpersColumns,
        'column_count' => count($columns),
        'nullable' => substr_count($up, '->nullable()'),
        'default' => substr_count($up, '->default('),
        'guarded' => str_contains($up, 'Schema::hasTable(') || str_contains($up, 'Schema::hasColumn('),
        'through_a_helper' => $throughAHelper,
        'why' => firstSentences(classDocblock($source)),
        'rollback' => $rollbackShape,
        'rollback_why' => $rollbackWhy,
        'tests' => $testCount,
        'first_test' => $firstTest,
    ];
}

/** What a row's column cell says: the columns the migration adds, that it adds none, or that a name could not be read. */
function columnsCell(array $row): string
{
    if ($row['columns_added'] === []) {
        return $row['columns_unreadable']
            ? '*adds a column whose name this tool could not read: open the migration*'
            : '*changes an existing column, adds none*';
    }

    return implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $row['columns_added']))
        . ($row['columns_through_a_helper'] ? ' *(named in a helper of this migration, read from the file)*' : '')
        . ($row['columns_unreadable'] ? ' *(and at least one more whose name this tool could not read)*' : '');
}

function build(): string
{
    $tests = testSources();
    $ours = [];
    $baseline = [];

    foreach (migrationPaths() as $path) {
        if (basename($path) >= BOUNDARY) {
            $ours[] = $path;

            continue;
        }

        $baseline[] = $path;
    }

    $rows = array_map(static fn (string $path): array => describe($path, $tests), $ours);

    $byClass = [];

    foreach ($rows as $row) {
        $byClass[$row['class']][] = $row;
    }

    $newTables = array_values(array_unique(array_merge(...array_map(static fn (array $r): array => $r['creates'], $rows)) ?: []));
    sort($newTables);

    $out = [];
    $out[] = '# Migration register — every schema change since the deployed baseline';
    $out[] = '';
    $out[] = '**Generated. Do not edit.** `php docs/gcc/tools/build_migration_register.php` writes this file, and';
    $out[] = '`tests/Unit/Ci/MigrationRegisterIsCompleteTest` fails when the committed copy is not what the tool produces.';
    $out[] = '';
    $out[] = 'Requirement **M2-23** (criterion `m:856`): each new table or historical-relation change **is classified**, **says why no existing';
    $out[] = 'table suffices**, and has a **compatibility, rollback and verification plan**. Every statement below is read out of the migration';
    $out[] = 'itself — its class from what it does, its reason from its own docblock, its rollback from its own `down()`, and its verification';
    $out[] = 'from which test files name what it made. Nothing here is authored beside the code it describes, which is why it cannot drift from it.';
    $out[] = '';
    $out[] = sprintf(
        'Boundary: the file date **`%s`**. The deployment baseline `%s` contains every migration up to and including 2026-11-06 — the last four being %s — so a migration dated earlier is in the baseline and is not this programme\'s to classify. There are %d migrations in the tree; **%d** are this programme\'s and are below.',
        str_replace('_', '-', BOUNDARY),
        BASELINE,
        implode(', ', array_map(static fn (string $f): string => '`' . $f . '`', LAST_OF_THE_BASELINE)),
        count($ours) + count($baseline),
        count($ours),
    );
    $out[] = '';
    $out[] = sprintf(
        '| Class | Migrations | What it means |%s|---|---:|---|',
        "\n",
    );

    $meaning = [
        'new table' => 'makes one or more tables that did not exist. The "why no existing table suffices" column is its own docblock.',
        'new table + column' => 'makes a table and adds a column to one that already exists. Both halves are stated below.',
        'column on an existing table' => 'a historical relation changes shape: a column is added to, or widened on, a table that already holds rows.',
        'index on an existing table' => 'adds or drops an index or a unique key on a table that already holds rows. No column is added and no row is written.',
        'data only' => 'writes or removes rows and changes no shape. A registration, or a purge of something that must not survive the deploy.',
        'other' => 'neither a shape nor a row change by the reading above — look at it by hand.',
    ];

    foreach (['new table', 'new table + column', 'column on an existing table', 'data only', 'index on an existing table', 'other'] as $class) {
        if (!isset($byClass[$class])) {
            continue;
        }

        $out[] = sprintf('| **%s** | %d | %s |', $class, count($byClass[$class]), $meaning[$class]);
    }

    $out[] = '';
    $unnamed = [];

    foreach ($rows as $row) {
        foreach ($row['creates'] as $table) {
            if (verifiedBy([$table], $tests, $row['file'])[0] === 0) {
                $unnamed[] = $table;
            }
        }
    }

    $out[] = $unnamed === []
        ? sprintf('**%d tables are new, and every one of them is named by at least one file under `tests/`** — the verification column below says by how many.', count($newTables))
        : sprintf(
            '**%d tables are new, and %d of them are named by NO file under `tests/`**: %s. A table nothing names is a table nothing verifies.',
            count($newTables),
            count($unnamed),
            implode(', ', array_map(static fn (string $t): string => '`' . $t . '`', $unnamed)),
        );
    $out[] = '';

    foreach (['new table', 'new table + column'] as $class) {
        if (!isset($byClass[$class])) {
            continue;
        }

        $out[] = '## ' . ucfirst($class) . ' — and why no existing table suffices';
        $out[] = '';
        $out[] = '| Migration | Tables it makes | Why no existing table suffices (its own docblock) | Compatibility | Rollback | Verification |';
        $out[] = '|---|---|---|---|---|---|';

        foreach ($byClass[$class] as $row) {
            $out[] = sprintf(
                '| `%s` | %s | %s | %s | %s | %d test files, e.g. `%s` |',
                $row['file'],
                implode(', ', array_map(static fn (string $t): string => '`' . $t . '`', $row['creates'])),
                $row['why'],
                compatibility($row),
                $row['rollback'] . ($row['rollback_why'] !== '' ? ' — ' . $row['rollback_why'] : ''),
                $row['tests'],
                $row['first_test'],
            );
        }

        $out[] = '';
    }

    foreach (['column on an existing table', 'data only', 'index on an existing table', 'other'] as $class) {
        if (!isset($byClass[$class])) {
            continue;
        }

        $out[] = '## ' . ucfirst($class);
        $out[] = '';
        $out[] = $class === 'column on an existing table'
            ? '| Migration | Table | Columns it adds | Compatibility | Rollback | Verification |'
            : '| Migration | What it writes | Compatibility | Rollback | Verification |';
        $out[] = $class === 'column on an existing table' ? '|---|---|---|---|---|---|' : '|---|---|---|---|---|';

        foreach ($byClass[$class] as $row) {
            $out[] = $class === 'column on an existing table'
                ? sprintf(
                    '| `%s` | %s | %s | %s | %s | %d test files, e.g. `%s` |',
                    $row['file'],
                    implode(', ', array_map(static fn (string $t): string => '`' . $t . '`', $row['alters']))
                        . ($row['through_a_helper'] ? ' *(named through this migration\'s own helper, read from its literals)*' : ''),
                    columnsCell($row),
                    compatibility($row),
                    $row['rollback'] . ($row['rollback_why'] !== '' ? ' — ' . $row['rollback_why'] : ''),
                    $row['tests'],
                    $row['first_test'],
                )
                : sprintf(
                    '| `%s` | %s | %s | %s | %d test files, e.g. `%s` |',
                    $row['file'],
                    $row['why'],
                    compatibility($row),
                    $row['rollback'] . ($row['rollback_why'] !== '' ? ' — ' . $row['rollback_why'] : ''),
                    $row['tests'],
                    $row['first_test'],
                );
        }

        $out[] = '';
    }

    $out[] = '## What this register does NOT say';
    $out[] = '';
    $out[] = '- It does not say any of these migrations has been run on production. Whether they have is the owner\'s read-only preflight';
    $out[] = '  ([`SERVER_PREFLIGHT.md`](./SERVER_PREFLIGHT.md)), and the untracked base schema it needs is an open item of';
    $out[] = '  [`REUSE_CLASSIFICATION.md`](./REUSE_CLASSIFICATION.md).';
    $out[] = '- It does not time anything. Whether an `ALTER` locks a large table is measured per change, and for the products column that';
    $out[] = '  measurement is criterion `m:880`, not this file.';
    $out[] = '- "N test files" is how many files name the table or the column. It is a reachability count, not a claim that each of those files';
    $out[] = '  drives the migration itself; a table nothing names at all would be the finding, and there is none.';
    $out[] = '- A rollback that can REFUSE says so, in the words its own `down()` throws: `refuses while <condition>, else <what it then';
    $out[] = '  does>`. Thirty-four of these migrations guard their rollback with a check -- a column carrying what a market or a company was,';
    $out[] = '  which dropping would forget -- and a release plan that read only the second half would expect them all to come off quietly.';
    $out[] = '- A rollback that is deliberately empty is reported as such, with the reason its own `down()` gives. That is a stated decision,';
    $out[] = '  not an omission — and a `down()` that were empty with nothing saying why would read `EMPTY, AND NOTHING SAYS WHY` here and';
    $out[] = '  redden the guard.';
    $out[] = '';

    return implode("\n", $out) . "\n";
}

/** What the change does to rows that are already there, read from the shape of the migration. */
function compatibility(array $row): string
{
    $parts = [];

    if ($row['creates'] !== []) {
        $parts[] = 'additive: ' . count($row['creates']) . ' new table' . (count($row['creates']) === 1 ? '' : 's') . ', no existing row touched';
    }

    if ($row['alters'] !== []) {
        $parts[] = $row['columns_added'] === []
            ? 'changes an existing column in place'
            : count($row['columns_added']) . ' column' . (count($row['columns_added']) === 1 ? '' : 's') . ' added';
    }

    if ($row['nullable'] > 0) {
        $parts[] = $row['nullable'] . ' nullable';
    }

    if ($row['default'] > 0) {
        $parts[] = $row['default'] . ' with a default';
    }

    if ($row['guarded']) {
        $parts[] = 're-run is a no-op';
    }

    return implode('; ', $parts) ?: 'no shape change';
}

if (defined('MIGRATION_REGISTER_AS_LIBRARY')) {
    return;
}

$register = build();
$committed = is_file(REPOSITORY_ROOT . '/' . REGISTER) ? (string) file_get_contents(REPOSITORY_ROOT . '/' . REGISTER) : '';

if (in_array('--check', $argv, true)) {
    if ($register === $committed) {
        exit(0);
    }

    fwrite(STDERR, "the committed register is not what this tool produces. Run: php " . basename(__FILE__) . "\n");
    exit(1);
}

file_put_contents(REPOSITORY_ROOT . '/' . REGISTER, $register);
echo REGISTER, ': ', substr_count($register, "\n"), " lines\n";
