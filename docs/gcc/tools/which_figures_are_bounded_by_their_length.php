<?php

/**
 * Which posted FIGURES are bounded by how many characters they are, rather than by what they are worth.
 *
 * `'unit_price' => 'required|min:1'` reads as "a price of at least one". It is not. Laravel measures an attribute numerically
 * only when the rule set also names a numeric TYPE -- `numeric`, `integer`, `decimal`, `digits` -- and otherwise measures a
 * string by its length. Measured in this application's own validator:
 *
 *     min:1 given 'abc'    PASSES      (three characters)
 *     min:1 given '0.5'    PASSES      (three characters, and 0.5 is below the stated minimum)
 *     min:1 given '-7'     PASSES      (two characters, and -7 is below it)
 *     numeric|min:1 'abc'  refused
 *     numeric|gt:0 'abc'   refused
 *     gt:-1 given 'abc'    refused
 *
 * So `min:` and `max:` on an unTYPED figure refuse a one-character post and nothing else, while `gt:`, `gte:`, `lt:` and `lte:`
 * do refuse a word on their own, because a comparison against a numeric parameter requires a numeric value.
 *
 * This is the blind spot of `which_figures_are_asked_for_without_a_bound.php`, which counts `min:` and `max:` as bounds: a
 * figure can pass that census and still hold a word or a negative amount. The two together are the family.
 *
 * ## What it reads
 *
 * The same single-line rule sets as its sibling, with the same hole (a rule spread over several lines is not read), and reports
 * a figure-named field whose rules name a size bound (`min:`, `max:`, `between:`, `size:`) and NO numeric type rule. Each row
 * says whether a comparison rule is also present, because that at least refuses a word:
 *
 *     path<TAB>field<TAB>WORD-PASSES      nothing types the value: a word satisfies the bound by its length
 *     path<TAB>field<TAB>VALUE-UNBOUNDED  a word is refused, but the stated minimum or maximum still measures characters
 *
 * A field bounded by a word list (`in:`, `boolean`) is not reported: that family has its own census. Nor is one declared
 * `string` or `array`, where the size bound is a length or a row count and is meant to be one.
 *
 * ## What it cannot say
 *
 * Whether a hit is a defect. A `max:` on a NAME or a code is a length bound and is meant to be one, and this census cannot tell
 * a figure from a field whose name merely contains a money word (`tax_identification_number`, `refund_status`). Each hit is a
 * question to answer by reading, and the answers are the register in
 * `tests/Unit/Ci/EveryFigureBoundedByItsLengthIsAccountedForTest`.
 *
 * ## How to run it
 *
 *     php docs/gcc/tools/which_figures_are_bounded_by_their_length.php
 *     TREE=/some/sandbox ROOTS=app php docs/gcc/tools/which_figures_are_bounded_by_their_length.php
 */

const FIGURE_WORDS = [
    'amount', 'price', 'cost', 'charge', 'discount', 'fee', 'commission', 'balance', 'rate', 'percent', 'percentage',
    'limit', 'qty', 'quantity', 'stock', 'points', 'point', 'weight', 'tax', 'vat', 'total', 'minimum', 'maximum',
    'min_purchase', 'max_discount', 'credit', 'debit', 'payable', 'refund', 'shipping_cost', 'duration', 'days',
];

/** A bound that measures the attribute's SIZE, which for an untyped value is its character count. */
const SIZE_RULES = ['min:', 'max:', 'between:', 'size:'];

/** A rule that makes the attribute numeric, so a size bound measures its value. */
const TYPE_RULES = ['numeric', 'integer', 'int', 'decimal', 'digits', 'digits_between'];

/**
 * A rule that makes the size bound the stated intent.
 *
 * `string` with `max:60` is a length and is meant to be one; `array` with `max:50` counts rows. Neither is a figure measured
 * by mistake, whatever the field is called -- `tax_class` and `tax_number` are words, and `quantity_tiers` is a table.
 */
const SIZE_IS_THE_POINT = ['string', 'array'];

/** A comparison against a numeric parameter, which refuses a non-numeric value on its own. */
const COMPARISON_RULES = ['gt:', 'gte:', 'lt:', 'lte:'];

/** A word list: the field is not being measured at all. */
const WORD_LIST_RULES = ['in:', 'boolean', 'exists:', 'date', 'email', 'url', 'uuid', 'file', 'image', 'mimes'];

function looksLikeAFigure(string $field): bool
{
    $field = strtolower($field);
    foreach (FIGURE_WORDS as $word) {
        if ($field === $word || str_contains($field, '_' . $word) || str_starts_with($field, $word . '_') || str_ends_with($field, $word)) {
            return true;
        }
    }

    return false;
}

/**
 * The rules as written, as a list of single rules.
 *
 * Tokens, not a substring search: `min:1` CONTAINS `in:`, so a census that asks whether the rules mention `in:` answers yes
 * for every minimum in the application and reports none of them. That mistake hid this whole family on the first run.
 *
 * @return list<string>
 */
function tokensOf(string $rules): array
{
    $tokens = [];
    foreach (preg_split("/\\|/", str_replace(["',", "', ", '[', ']', '"'], ["|", '|', '', '', ''], $rules)) as $piece) {
        $piece = trim($piece, " '\"");
        if ($piece !== '') {
            $tokens[] = $piece;
        }
    }

    return $tokens;
}

/** Whether any rule written for the field is one of these, compared as whole rules. */
function namesOneOf(string $rules, array $needles): bool
{
    foreach (tokensOf($rules) as $token) {
        foreach ($needles as $needle) {
            if ($token === $needle || str_starts_with($token, rtrim($needle, ':') . ':')) {
                return true;
            }
        }
    }

    return false;
}

/** @return list<string> */
function phpFilesUnder(string $tree, array $roots): array
{
    $files = [];
    foreach ($roots as $root) {
        $path = $tree . '/' . $root;
        if (!is_dir($path)) {
            continue;
        }
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }
    sort($files);

    return $files;
}

/** @return array<string, string> */
function ruleLinesOf(string $path): array
{
    $rules = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (!preg_match("/^\s*'([a-z0-9_.*\[\]]+)'\s*=>\s*(.+?),?\s*$/i", $line, $match)) {
            continue;
        }
        [, $field, $written] = $match;
        $written = trim($written);
        $namedRuleSet = (bool) preg_match('/^[A-Za-z_\\\\]+::[A-Z0-9_]*RULES$/', $written);
        $looksLikeRules = str_contains($written, 'required') || str_contains($written, 'nullable') || str_contains($written, 'sometimes');
        $isRuleString = (bool) preg_match("/^'[^']*'$/", $written);
        $isRuleArray = str_starts_with($written, '[');
        if (!$namedRuleSet && (!$looksLikeRules || (!$isRuleString && !$isRuleArray))) {
            continue;
        }
        $rules[$field] = $written;
    }

    return $rules;
}

$tree = rtrim(getenv('TREE') ?: dirname(__DIR__, 3), '/');
$roots = preg_split('/\s+/', trim(getenv('ROOTS') ?: 'app Modules')) ?: ['app', 'Modules'];

$hits = [];

foreach (phpFilesUnder(tree: $tree, roots: $roots) as $path) {
    $relative = substr($path, strlen($tree) + 1);

    foreach (ruleLinesOf($path) as $field => $written) {
        if (!looksLikeAFigure($field)) {
            continue;
        }
        if (!namesOneOf($written, SIZE_RULES) || namesOneOf($written, TYPE_RULES)) {
            continue;
        }
        if (namesOneOf($written, WORD_LIST_RULES) || namesOneOf($written, SIZE_IS_THE_POINT)) {
            continue;
        }
        // A rule object or a named rule set can type the value, and this census cannot read inside one.
        if (str_contains($written, 'new ') || str_contains($written, 'Rule::') || str_contains($written, '_RULES')) {
            continue;
        }

        $verdict = namesOneOf($written, COMPARISON_RULES) ? 'VALUE-UNBOUNDED' : 'WORD-PASSES';
        $hits[$relative . "\t" . $field . "\t" . $verdict] = true;
    }
}

$lines = array_keys($hits);
sort($lines);

foreach ($lines as $line) {
    echo $line, "\n";
}

printf("%d posted figures are bounded by their length and not by their value.\n", count($lines));
