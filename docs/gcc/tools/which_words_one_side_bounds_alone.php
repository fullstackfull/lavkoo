<?php

/**
 * Fields that one validator holds to a list of words and another takes any string for.
 *
 * A rule line names a field and what is asked of it. Where one place in the tree asks `in:a,b,c` or `Rule::in(...)` for a field and
 * another asks only `required` (or `required|string`, or `nullable|string`), the second place writes into the same column without the
 * vocabulary -- which is the shape of the refund-status defect: both panels asked `in:pending,approved,rejected,refunded` and the two
 * routes the seller app takes asked `required`.
 *
 * Each hit is a question, not a verdict: the same field name is reused for unrelated things, and a narrower list is sometimes a role
 * rule rather than a vocabulary. Read the pair before calling it a defect.
 */

$tree = getenv('TREE') ?: dirname(__DIR__, 3);
$roots = preg_split('/\s+/', trim(getenv('ROOTS') ?: 'app Modules'));

/**
 * With `--lines`, print one `path<TAB>field` per open hit and nothing else, for a guard to compare against a register.
 *
 * No line number on purpose: a rule moves whenever anything above it is edited, and a register keyed on a line number would fail for
 * every unrelated change to the file. The pair of file and field is what the reader needs to find it again.
 */
$machineReadable = in_array('--lines', array_slice($argv, 1), true);

/** @var array<string, array{bounded: array<string, string>, open: array<string, string>}> */
$fields = [];

/**
 * Which files bound a field somewhere. A FormRequest's `rules()` often asks `required` and its `after()` validator then asks the list
 * -- `Admin\SMSModuleUpdateRequest` does exactly that -- so a file that bounds a field anywhere is not reported as open on it.
 *
 * @var array<string, array<string, true>>
 */
$boundedIn = [];

foreach ($roots as $root) {
    $directory = $tree . '/' . $root;
    if (!is_dir($directory)) {
        continue;
    }

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $relative = substr($file->getPathname(), strlen($tree) + 1);
        $lines = file($file->getPathname());

        foreach ($lines as $number => $line) {
            if (!preg_match("/^\s*'([a-z0-9_.*]+)'\s*=>\s*(.+?),?\s*$/i", $line, $matched)) {
                continue;
            }

            [, $field, $written] = $matched;

            $saysRequired = (bool) preg_match('/\b(required|nullable|sometimes)\b/', $written);
            if (!$saysRequired) {
                continue;
            }

            $bounded = (bool) preg_match('/\bin:|Rule::in\(|Rule::enum\(/', $written);
            $onlyAString = (bool) preg_match("/^['\[]\s*'?(required|nullable|sometimes)'?(\s*[|,]\s*'?(string|max:\d+|min:\d+)'?)*\s*['\]],?$/", trim($written));

            if ($bounded) {
                $fields[$field]['bounded'][$relative . ':' . ($number + 1)] = trim($written);
                $boundedIn[$field][$relative] = true;
            } elseif ($onlyAString) {
                $fields[$field]['open'][$relative . ':' . ($number + 1)] = trim($written);
            }
        }
    }
}

ksort($fields);
$hits = 0;

foreach ($fields as $field => $sides) {
    foreach (array_keys($sides['open'] ?? []) as $where) {
        if (isset($boundedIn[$field][substr($where, 0, strrpos($where, ':'))])) {
            unset($sides['open'][$where]);
        }
    }

    if (empty($sides['bounded']) || empty($sides['open'])) {
        continue;
    }

    $hits++;

    if ($machineReadable) {
        foreach (array_keys($sides['open']) as $where) {
            echo substr($where, 0, strrpos($where, ':')), "\t", $field, "\n";
        }

        continue;
    }

    echo $field, "\n";
    foreach ($sides['bounded'] as $where => $written) {
        echo "  bounded  ", $where, "  ", $written, "\n";
    }
    foreach ($sides['open'] as $where => $written) {
        echo "  open     ", $where, "  ", $written, "\n";
    }
    echo "\n";
}

if ($machineReadable) {
    exit(0);
}

echo $hits, " field(s) one side bounds alone\n";
