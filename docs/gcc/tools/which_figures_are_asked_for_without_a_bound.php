<?php

/**
 * Which posted FIGURES a validator asks for without saying what they may hold.
 *
 * `'field' => 'required'` says the field must BE there and nothing at all about what it may be. Four defects of round 19 were that
 * sentence and nothing else:
 *
 *  - `orders.deliveryman_charge` (ea202ece): a courier's delivery charge, where a negative figure debited the rider's wallet with no
 *    ledger row behind it.
 *  - a coupon's four figures (0829e2ab): a word was a 500 on the panels and a coupon nobody could use on the seller app.
 *  - what a customer pays for delivery, at ten screens (0ca9d75c): `currencyConverter()` takes `float|null`, so a word was a TypeError --
 *    an `Error` and not an `Exception`, so no `catch (Exception)` saw it -- and a figure below zero was `cost * quantity` off the bill.
 *  - a wallet bonus cap: a negative cap took money off what a customer topped up, and the row recorded the bonus as a debit.
 *
 * Every one was found by hand before this net existed, which is the reason it exists: the sentence is cheap to write and the family is
 * wide, so the only thing that keeps it closed is a mechanical answer that can be compared with a register.
 *
 * ## What it reads
 *
 * Every single-line validator rule it can find in the trees it is given -- a FormRequest `rules()` body, the second argument of
 * `$request->validate()`, the second of `Validator::make()` -- and it reports a field whose NAME is money- or count-shaped and whose
 * RULES name no bound: no `numeric`, `integer`, `decimal`, `digits`, `boolean`, `in:`, `min:`, `max:`, `between:`, `gt:`, `gte:`, `lt:`,
 * `lte:`, `size:`, and no rule object or `*_RULES` constant.
 *
 * A field posted as an array is bounded by its ELEMENT rule, so `cost` is not reported when the same rule set bounds `cost.*`: that is how
 * the delivery pass bounded four of its ten writers, and reporting the container as unbounded would be reporting the fix.
 *
 * ## What it cannot say
 *
 * Whether a hit is a defect. A figure can be bounded somewhere this net cannot see -- by a cast, by the service behind the controller, by
 * the gateway it is sent to -- and a field whose name merely CONTAINS a money word (`discount_type`, `refund_status`,
 * `tax_identification_number`) is not a figure at all. Each hit is a question to answer by reading, and the answers are the register in
 * `tests/Unit/Ci/EveryUnboundedFigureIsAccountedForTest`, which is what holds this family closed.
 *
 * ## How to run it
 *
 *     php docs/gcc/tools/which_figures_are_asked_for_without_a_bound.php
 *     TREE=/some/sandbox ROOTS=app php docs/gcc/tools/which_figures_are_asked_for_without_a_bound.php
 *
 * `TREE` is the repository to read (default: this repository). `ROOTS` is a space-separated list of directories inside it (default:
 * `app Modules`). Output is one `path<TAB>field` line per hit, sorted, each field once per file, and a count on the last line.
 */

/** The field names this census is about: money an operator types, and counts. */
const FIGURE_WORDS = [
    'amount', 'price', 'cost', 'charge', 'discount', 'fee', 'commission', 'balance', 'rate', 'percent', 'percentage',
    'limit', 'qty', 'quantity', 'stock', 'points', 'point', 'weight', 'tax', 'vat', 'total', 'minimum', 'maximum',
    'min_purchase', 'max_discount', 'credit', 'debit', 'payable', 'refund', 'shipping_cost', 'duration', 'days',
];

/** A rule that says what the figure may hold. */
const BOUNDING_RULES = [
    'numeric', 'integer', 'int', 'decimal', 'digits', 'digits_between', 'min:', 'max:', 'between:', 'gt:', 'gte:',
    'lt:', 'lte:', 'size:', 'in:', 'boolean',
];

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

function namesABound(string $rules): bool
{
    if (str_contains($rules, 'new ') || str_contains($rules, 'Rule::') || str_contains($rules, '_RULES')) {
        return true;
    }

    foreach (BOUNDING_RULES as $bound) {
        if (str_contains($rules, $bound)) {
            return true;
        }
    }

    return false;
}

/** @return list<string> every .php file under the given roots of the given tree, sorted */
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

/**
 * The rule lines of one file: field against the rules written for it.
 *
 * One line at a time, which is what a rule set is written as in this application. A rule spread over several lines is not read, and that
 * is a known hole rather than a silent one: `app/` has none at the time of writing.
 *
 * @return array<string, string>
 */
function ruleLinesOf(string $path): array
{
    $rules = [];

    foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (!preg_match("/^\s*'([a-z0-9_.*\[\]]+)'\s*=>\s*(.+?),?\s*$/i", $line, $match)) {
            continue;
        }

        [, $field, $written] = $match;
        $written = trim($written);

        // A rule VALUE and not an assignment of data: a quoted pipe-separated string, an array of them, or a rule set named by a
        // constant -- which is what this family's fixes are written as, and reading one as data would report the fix as the defect.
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
    $rules = ruleLinesOf($path);
    $relative = substr($path, strlen($tree) + 1);

    foreach ($rules as $field => $written) {
        if (!looksLikeAFigure($field) || namesABound($written)) {
            continue;
        }

        // A field posted as an array is bounded by its element rule, and the container saying `array` is the check working, not missing.
        $element = $field . '.*';
        if (isset($rules[$element]) && namesABound($rules[$element])) {
            continue;
        }

        // An element rule whose own container is what was found is reported under the element's name, so `cost.*` reads as `cost.*`.
        $hits[$relative . "\t" . $field] = true;
    }
}

$lines = array_keys($hits);
sort($lines);

foreach ($lines as $line) {
    echo $line, "\n";
}

printf("%d posted figures are asked for with no bound on what they may hold.\n", count($lines));
