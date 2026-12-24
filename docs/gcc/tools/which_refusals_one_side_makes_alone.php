<?php

/**
 * Which refusal does one of two sibling controller trees make, and the other not -- the net that found two of round 19's findings.
 *
 * The admin panel and the vendor panel hold the same actions twice, and so do the seller API's versions. Where one of a pair refuses
 * something and its twin does not, either the difference is a role (a vendor must own the order; an admin need not) or it is a check
 * somebody added to one copy and nobody carried to the other. The second is a defect, and it is invisible to a suite in which both
 * halves pass about themselves.
 *
 * Run for the first time on 2026-12-09 over `Admin` against `Vendor`, it reported 35 actions whose refusals differ, of which two were
 * real and the rest were roles or wording:
 *
 *  - `Order/OrderController::updateStatus` -- the vendor panel refused a delivery whose digital file is not uploaded only when the
 *    caller asked for JSON, so a plain POST delivered the order and the download the customer had paid for was never uploaded.
 *  - the same action -- the admin panel, the live seller app and the courier's app each marked a PREPAID order the gateway never
 *    captured as delivered, which also writes `payment_status = 'paid'` and settles the books; the vendor panel refused it. That became
 *    `WhenADeliveryNeedsItsMoneyFirst` and section 10 of `OPEN-FINANCIAL-DECISIONS.md`.
 *
 * The same run over `RestAPI/v2/seller` against `RestAPI/v3/seller` showed v3 strictly stricter than v2 everywhere but that one money
 * rule, and over `Web` against `RestAPI/v1` showed two differences that are both a refusal living one layer down (`CartManager` answers
 * `Product_is_unavailable` for a missing id, where the API validates the id up front). Both of those are real negative results.
 *
 * It reads the translate() keys of each method body, which is how a refusal is written in this codebase, so a difference in WORDING
 * shows up as a difference too -- `product_not_found` against `invalid_product` is listed and is nothing. Read the pairs; the question
 * to ask of each is whether the side that does not refuse can be reached by somebody the side that refuses was protecting against.
 *
 * Usage, from the repository root:
 *
 *     php docs/gcc/tools/which_refusals_one_side_makes_alone.php
 *     LEFT=app/Http/Controllers/RestAPI/v2/seller RIGHT=app/Http/Controllers/RestAPI/v3/seller php docs/gcc/tools/which_refusals_one_side_makes_alone.php
 *
 * A pair is a file of the same relative path in both trees, or -- when there is no such file -- one of the same CLASS NAME, provided
 * that name is unique in both trees. The second rule was added after the first was measured: the two trees do not file the same class at
 * the same depth, so `Admin/Deliveryman/DeliveryManController.php` and `Vendor/DeliveryMan/DeliveryManController.php` (one capital M
 * apart) were not a pair, nor were eight others, and the sixteen differing actions behind them had never been printed by this tool.
 * Two were a check one side never got. A class name that is not unique in either tree is left unpaired rather than guessed.
 *
 * An action is a function of the same name in both files. It is a suggestion and never a gate: it exits 0 whatever it finds.
 */

$left = getenv('LEFT') ?: 'app/Http/Controllers/Admin';
$right = getenv('RIGHT') ?: 'app/Http/Controllers/Vendor';

/**
 * The body of every function the file declares, by name.
 *
 * @return array<string, string>
 */
function methodsOf(string $file): array
{
    $source = file_get_contents($file);
    if (!preg_match_all('/function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $source, $matches, PREG_OFFSET_CAPTURE)) {
        return [];
    }

    $methods = [];
    $length = strlen($source);

    foreach ($matches[1] as $index => [$name, $_]) {
        $open = strpos($source, '{', $matches[0][$index][1]);
        if ($open === false) {
            continue;
        }

        $depth = 0;
        for ($position = $open; $position < $length; $position++) {
            if ($source[$position] === '{') {
                $depth++;
            } elseif ($source[$position] === '}') {
                $depth--;

                if ($depth === 0) {
                    $methods[$name] = substr($source, $open, $position - $open + 1);
                    break;
                }
            }
        }
    }

    return $methods;
}

/**
 * The words this method can answer with: every `translate('...')` or `translate("...")` key in its body, which is how a refusal is written here.
 *
 * Both quote styles, because the tree uses both: reading only the single-quoted ones made `Deliveryman/DeliveryManController::updateStatus`,
 * whose one sentence is `translate("status_updated_successfully")`, read as a method that says nothing at all. Measured when the second style
 * was added: two rows, not the flood across every pair that this note used to predict.
 *
 * @return list<string>
 */
function wordsOf(string $body): array
{
    preg_match_all('/translate\(\s*([\'"])([^\'"]+)\1/', $body, $matches);

    return array_values(array_unique($matches[2]));
}

/**
 * Where a tree files each of its classes, by file name, for the names it holds exactly once.
 *
 * A name the tree holds twice is left out rather than guessed: `Admin/ReportController.php` and `Admin/Report/ReportController.php` are
 * two different classes, and pairing either of them against one file of the other tree would be an invention. Nothing is lost by that
 * today -- the vendor tree holds no name twice -- but it is what keeps the rule honest the day one of them does.
 *
 * @return array<string, string>
 */
function classesOf(string $root): array
{
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $found[$file->getBasename()][] = $file->getPathname();
        }
    }

    return array_map(
        static fn (array $paths): string => $paths[0],
        array_filter($found, static fn (array $paths): bool => count($paths) === 1)
    );
}

$leftClasses = classesOf($left);
$rightClasses = classesOf($right);

$pairedByPath = 0;
$pairedByClass = 0;
$pairs = 0;
$differing = 0;

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($left, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $relative = substr($file->getPathname(), strlen($left) + 1);
    $twin = $right . '/' . $relative;

    if (is_file($twin)) {
        $pairedByPath++;
    } else {
        $name = $file->getBasename();
        if (!isset($leftClasses[$name], $rightClasses[$name])) {
            continue;
        }

        $twin = $rightClasses[$name];
        $pairedByClass++;
    }

    $pairs++;
    $here = methodsOf($file->getPathname());
    $there = methodsOf($twin);

    foreach (array_intersect(array_keys($here), array_keys($there)) as $action) {
        $onlyHere = array_diff(wordsOf($here[$action]), wordsOf($there[$action]));
        $onlyThere = array_diff(wordsOf($there[$action]), wordsOf($here[$action]));

        if (!$onlyHere && !$onlyThere) {
            continue;
        }

        $differing++;
        echo "\n=== {$relative}::{$action}\n";
        foreach ($onlyHere as $word) {
            echo "  left  only: {$word}\n";
        }
        foreach ($onlyThere as $word) {
            echo "  right only: {$word}\n";
        }
    }
}

echo "\n{$pairs} files paired between {$left} and {$right} ({$pairedByPath} by path, {$pairedByClass} by class name); {$differing} actions whose words differ\n";
echo "A difference is a role, a wording, or a check one side never got. Read each and say which.\n";
