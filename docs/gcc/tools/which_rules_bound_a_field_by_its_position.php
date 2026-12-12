<?php

/**
 * Every rule a rules array attaches to a field named by its POSITION rather than by a field name.
 *
 * A rules array is a map of field name => rules. An entry written without `=>` takes the array's next integer key, so its rules land on an
 * attribute called `0`, `1`, ... -- and no request carries a field of that name, so the validator has nothing to apply them to and refuses
 * nothing. In the file the rule sits directly under the field it was meant for and reads as if it bounds it. It bounds nothing, and
 * neither PHP nor Laravel says a word: the array is valid, the rule set is valid, and the attribute simply never arrives.
 *
 * That makes this shape invisible to reading, which is why it is netted rather than looked for. `PaymentMethodUpdateRequest` carried a
 * 36-name `Rule::in(...)` of payment gateways this way for the whole life of the file.
 *
 * A rules LIST is a different thing and is not a defect: `PasswordPolicy::rules()` returns `['required', 'string', 'min:8', ...]` for ONE
 * field, to be spread by a caller as `'password' => app(PasswordPolicy::class)->rules()`. Positional keys are the whole point there. The
 * net reports it; the register that reads this net is where the two are told apart, with a reason.
 *
 * What counts as a rules array here: a `return [` inside `function rules()` or `function getAdditionalDataRules()`, a `$rules = [`, a
 * `->validate([` and a `Validator::make($data, [`. A line is reported only at the TOP level of that array -- depth is tracked by counting
 * brackets with quoted strings removed first -- so the elements of a nested per-field list (`'name' => ['required', 'string']` spread over
 * lines) are never reported, which is what they should be.
 *
 * Usage: `php docs/gcc/tools/which_rules_bound_a_field_by_its_position.php`, from anywhere.
 * `TREE` overrides the repository root, `ROOTS` the space-separated directories to read (default `app Modules`).
 * It prints one `path<TAB>line<TAB>rule` per hit, sorted, then a count.
 */

$tree = getenv('TREE') ?: dirname(__DIR__, 3);
$roots = explode(' ', getenv('ROOTS') ?: 'app Modules');

$withoutStrings = static function (string $line): string {
    $line = preg_replace("/'(\\\\.|[^'\\\\])*'/", "''", $line);

    return preg_replace('/"(\\\\.|[^"\\\\])*"/', '""', $line);
};

$looksLikeARule = '/^\s*(Rule::(in|enum|exists|unique|notIn|dimensions|requiredIf|excludeIf|imageFile|file|array|date)\(|\'(required|nullable|sometimes|prohibited|integer|numeric|string|in:|not_in:|min:|max:|boolean|array|date|digits|regex:|same:|different:|confirmed|email|url|file|image|mimes:|between:|size:|gt:|gte:|lt:|lte:|after|before|exists:|unique:|accepted|alpha|declined|json|timezone|uuid)[^\']*\')/';
$opensANestedList = '/=>\s*\[\s*$/';

$hits = [];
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
        $insideARulesArray = false;
        $depth = 0;

        foreach ($lines as $index => $raw) {
            $line = $withoutStrings($raw);

            if (!$insideARulesArray) {
                if (preg_match('/(\$\w*[Rr]ules\w*\s*=\s*\[|->validate\(\s*\[|Validator::make\([^,]*,\s*\[)\s*$/', $line)) {
                    $insideARulesArray = true;
                    $depth = 1;
                } elseif (preg_match('/return\s*\[\s*$/', $line)) {
                    $preceding = '';
                    for ($back = max(0, $index - 12); $back < $index; $back++) {
                        $preceding .= $lines[$back];
                    }
                    if (preg_match('/function\s+(rules|getAdditionalDataRules)\s*\(/', $preceding)) {
                        $insideARulesArray = true;
                        $depth = 1;
                    }
                }
                continue;
            }

            if ($depth === 1 && preg_match($looksLikeARule, $raw) && !str_contains($raw, '=>')) {
                $hits[] = $relative . "\t" . ($index + 1) . "\t" . trim($raw);
            }

            $depth += substr_count($line, '[') - substr_count($line, ']');
            if ($depth <= 0) {
                $insideARulesArray = false;
            }
        }
    }
}

sort($hits);
foreach ($hits as $hit) {
    echo $hit, "\n";
}
echo count($hits), " rule(s) bound to a field named by its position\n";
