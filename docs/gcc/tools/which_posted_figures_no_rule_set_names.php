<?php

/**
 * Which posted values a method USES as a number while no rule set on that method's own path names them.
 *
 * Its sibling, `which_figures_are_asked_for_without_a_bound.php`, reads RULE SETS: it finds a field a validator names with no bound on
 * what it may hold. That net cannot see the defect of commit 120d8fe6 at all. `RestAPI/v3/seller/CouponController::check_coupon` had NO
 * validator, no FormRequest and no rules anywhere, so it contributed nothing to the rule-set census -- and neither did `order_amount`, the
 * figure it compared against a minimum purchase and divided by a hundred. A posted word cleared the minimum (PHP 8 compares a non-numeric
 * string with a numeric one as text, and `'a'` sorts after `'5'`) and was then divided, which is a TypeError and a 500 on the route the
 * seller app's till calls for every coupon a cashier types.
 *
 * So this net reads the OTHER side: not what a rule set says, but what the code does with a value nobody asked about.
 *
 * ## What it reads
 *
 * Every function body in the trees it is given. For each body it collects, first, the field names any rule set on that path names:
 *
 *   - an inline `Validator::make($request->all(), [...])` or `Validator::make($request->only(...), [...])` in the body
 *   - `$request->validate([...])` or `$this->validate($request, [...])` in the body
 *   - the `rules()` keys of every FormRequest named in the signature (resolved through `app/Http/Requests`, `Modules/<module>/Http/Requests`)
 *
 * and then every use of a posted value -- `$request->name`, `$request['name']`, `$request->input('name')`, `$request->get('name')` -- that
 * sits next to an arithmetic operator (`/ * + - %`) or a size comparison (`< > <= >= <=>`). A name used that way and named by none of the
 * rule sets above is one line of output.
 *
 * ## What it cannot say
 *
 * Whether a hit is a defect, and three kinds of bound are invisible to it:
 *
 *  - A value carried through a local first (`$amount = $request->order_amount;` then `$amount / 100`) is not reported. This net is
 *    deliberately first-order: the indirect form needs flow analysis, and a census nobody can check by reading is worse than none.
 *  - A bound set outside the method -- by a service, a cast, a route-level middleware, a gateway's own refusal -- is not read.
 *  - A comparison can be perfectly safe on a value that is not a figure at all (`$request->sort_by > ...`).
 *
 * Each hit is a question to answer by reading, and the answers live in `tests/Unit/Ci/EveryPostedFigureNoRuleSetNamesIsAccountedForTest`,
 * which pins both the count and each line's reason, the same way the unbounded-figure register pins its own family.
 *
 * ## How to run it
 *
 *     php docs/gcc/tools/which_posted_figures_no_rule_set_names.php
 *     TREE=/some/sandbox ROOTS=app php docs/gcc/tools/which_posted_figures_no_rule_set_names.php
 *
 * Output is one `path<TAB>method<TAB>field<TAB>operator` line per hit, sorted, each triple once, and a count on the last line.
 */

$tree = rtrim(getenv('TREE') ?: dirname(__DIR__, 3), '/');
$roots = preg_split('/\s+/', trim(getenv('ROOTS') ?: 'app Modules')) ?: ['app'];

/** The operators that make a posted value a number. */
const ARITHMETIC = ['/', '*', '+', '-', '%'];
const COMPARISONS = ['<', '>', T_IS_SMALLER_OR_EQUAL, T_IS_GREATER_OR_EQUAL, T_SPACESHIP];

/** @return list<string> */
function phpFilesIn(string $tree, array $roots): array
{
    $files = [];
    foreach ($roots as $root) {
        $path = $tree . '/' . trim($root, '/');
        if (!is_dir($path)) {
            continue;
        }
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $file) {
            if ($file->isFile() && $file->getExtension() === 'php' && !str_contains($file->getPathname(), '/vendor/')) {
                $files[] = $file->getPathname();
            }
        }
    }
    sort($files);

    return $files;
}

/** The keys of every `'name' => ...` pair at the top level of the array that starts at $from. */
function keysOfTheArrayAt(array $tokens, int $from): array
{
    $depth = 0;
    $keys = [];
    for ($i = $from, $last = count($tokens); $i < $last; $i++) {
        $token = $tokens[$i];
        $text = is_array($token) ? $token[1] : $token;
        if ($text === '[' || $text === '(') {
            $depth++;
            continue;
        }
        if ($text === ']' || $text === ')') {
            $depth--;
            if ($depth <= 0) {
                break;
            }
            continue;
        }
        if ($depth !== 1 || !is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            continue;
        }
        for ($j = $i + 1; $j < $last; $j++) {
            $next = $tokens[$j];
            if (is_array($next) && in_array($next[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            if (is_array($next) && $next[0] === T_DOUBLE_ARROW) {
                $keys[] = trim($token[1], "'\"");
            }
            break;
        }
    }

    return $keys;
}

/** name => the file that declares it, for every FormRequest in the tree. */
function requestClassesIn(string $tree, array $roots): array
{
    $classes = [];
    foreach (phpFilesIn($tree, $roots) as $file) {
        if (!str_contains($file, '/Requests/')) {
            continue;
        }
        if (preg_match('/^\s*(?:final\s+)?(?:abstract\s+)?class\s+(\w+)/m', (string) file_get_contents($file), $found)) {
            $classes[$found[1]] = $file;
        }
    }

    return $classes;
}

/** The field names a FormRequest's own rules() names, plus its parent's where it has one in the same tree. */
function rulesNamedBy(string $class, array $classes, array &$seen = []): array
{
    if (!isset($classes[$class]) || isset($seen[$class])) {
        return [];
    }
    $seen[$class] = true;
    $source = (string) file_get_contents($classes[$class]);
    $tokens = token_get_all($source);
    $names = [];
    foreach ($tokens as $index => $token) {
        if (is_array($token) && $token[0] === T_STRING && in_array($token[1], ['rules', 'figureRules', 'sharedRules'], true)) {
            for ($j = $index; $j < count($tokens); $j++) {
                $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                if ($text === '[') {
                    $names = [...$names, ...keysOfTheArrayAt($tokens, $j)];
                    break;
                }
                if ($text === ';') {
                    break;
                }
            }
        }
    }
    if (preg_match('/class\s+\w+\s+extends\s+(\w+)/', $source, $parent)) {
        $names = [...$names, ...rulesNamedBy($parent[1], $classes, $seen)];
    }

    return $names;
}

/** @return list<array{string, string, string, string}> path, method, field, operator */
function hitsIn(string $file, array $classes): array
{
    $tokens = token_get_all((string) file_get_contents($file));
    $significant = [];
    foreach ($tokens as $index => $token) {
        if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $significant[] = $index;
    }
    $position = array_flip($significant);

    $hits = [];
    $enclosing = '';
    for ($i = 0, $last = count($tokens); $i < $last; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
            continue;
        }
        $name = '';
        $signature = '';
        $depth = 0;
        $bodyFrom = null;
        $bodyTo = null;
        for ($j = $i + 1; $j < $last; $j++) {
            $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
            if ($name === '' && $text === '(') {
                // An anonymous function: a closure's figure belongs to the method that declares it, which is the name worth reporting.
                $name = ($enclosing !== '' ? $enclosing : '?') . '() closure';
            }
            // `list`, `print`, `unset` and the other reserved words are legal method names and are NOT T_STRING, so the name is any
            // word-shaped token before the parameter list: between `function` and `(` there is nothing else but `&`.
            if ($name === '' && is_array($tokens[$j]) && preg_match('/^\w+$/', $text) === 1) {
                $name = $text;
                $enclosing = $text;
            }
            if ($bodyFrom === null) {
                $signature .= $text;
            }
            if ($text === '{') {
                $bodyFrom ??= $j;
                $depth++;
            } elseif ($text === '}') {
                $depth--;
                if ($depth === 0) {
                    $bodyTo = $j;
                    break;
                }
            } elseif ($text === ';' && $bodyFrom === null) {
                break;
            }
        }
        if ($bodyFrom === null || $bodyTo === null) {
            continue;
        }

        $named = [];
        foreach (array_unique(preg_match_all('/\b([A-Z]\w*(?:Request|Req))\b/', $signature, $found) ? $found[1] : []) as $class) {
            $seen = [];
            $named = [...$named, ...rulesNamedBy($class, $classes, $seen)];
        }
        for ($j = $bodyFrom; $j < $bodyTo; $j++) {
            if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING || !in_array($tokens[$j][1], ['make', 'validate'], true)) {
                continue;
            }
            for ($k = $j; $k < $bodyTo; $k++) {
                $text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                if ($text === '[') {
                    $named = [...$named, ...keysOfTheArrayAt($tokens, $k)];
                    break;
                }
                if ($text === ';') {
                    break;
                }
            }
        }
        $named = array_map(static fn (string $key): string => strtok($key, '.'), $named);

        $body = '';
        for ($j = $bodyFrom; $j <= $bodyTo; $j++) {
            $body .= is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
        }

        if (!theRequestVariableIsTheHttpRequest($signature, $classes)) {
            continue;
        }

        foreach (postedFiguresUsedIn($tokens, $significant, $position, $bodyFrom, $bodyTo) as [$field, $operator, $line]) {
            if (in_array($field, $named, true) || asksWhetherItIsANumber($body, $field)) {
                continue;
            }
            $hits[] = [$file, str_ends_with($name, 'closure') ? $name : $name . '()', $field, $operator, $line];
        }
    }

    return $hits;
}

/**
 * Whether the body itself asks whether the field is a number, which bounds it as surely as a rule does.
 *
 * `CurrencyController::update()` is the reason this exists: a panel screen that refuses with its own toast and `back()` has no rule set to
 * read, and the guard it refuses by -- `!is_numeric($request['exchange_rate'])` -- is the bound. The same goes for a method that hands the
 * figure to something whose own first act is `is_numeric()`, which this cannot see and the register records by hand.
 */
function asksWhetherItIsANumber(string $body, string $field): bool
{
    $quoted = preg_quote($field, '/');

    return preg_match('/is_numeric\s*\(\s*\$request\s*(?:->\s*' . $quoted . '\b|\[\s*[\'"]' . $quoted . '[\'"]\s*\])/', $body) === 1;
}

/**
 * Whether `$request` inside this unit is the HTTP request, or a local variable that happens to share the name.
 *
 * Three sites in the tree are called `$request` and are not posted input at all. `PayoutService::openApprovalIfLarge`
 * takes a `VendorPayoutRequest` MODEL row. `GatewayRefundLink::refundRequestOf` names its arrow function's database
 * row `$request`. `PaymentsPanel::amountMismatch` iterates ledger rows into `$request`. Reading `$request->amount`
 * there as a figure a caller posted produced three register lines that NO validator could ever have bounded, because
 * nothing is posted: the figure is a column. So the name alone is not enough. The unit's own signature must introduce
 * `$request`, and where it gives it a CONCRETE class, that class must be an HTTP request -- `Request`, or a FormRequest
 * this tree declares. A closure passes on `use ($request)`, which is how a controller's transaction closure keeps the
 * real one, and so does a weak type: `CouponService::checkConditions(object $request)` and three more services are
 * handed the real request as `object` or `object|array`, so a type that says nothing must not silence their figures.
 */
function theRequestVariableIsTheHttpRequest(string $signature, array $classes): bool
{
    if (!str_contains($signature, '$request')) {
        return false;
    }
    if (preg_match('/(?:[(,]|^)\s*(\??[\\\\\w|]+)\s+(?:&\s*)?\$request\b/', $signature, $typed) !== 1) {
        // No type word before it: a `use ($request)` capture, or an untyped parameter. Both are the real request.
        return true;
    }
    // A weak type says nothing about what the value is, and four sites in the tree hand the REAL request down to a
    // service as `object $request` or `object|array $request`. Only a concrete class that is demonstrably not an HTTP
    // request disqualifies the variable; anything unknown keeps it, because this census errs loud.
    $saysNothing = ['object', 'array', 'mixed', 'iterable', 'callable', 'string', 'int', 'float', 'bool', 'null', 'self', 'static', 'parent'];
    foreach (explode('|', ltrim($typed[1], '?')) as $part) {
        $name = substr((string) strrchr('\\' . $part, '\\'), 1);
        if ($name === 'Request' || isset($classes[$name]) || in_array(strtolower($name), $saysNothing, true)) {
            return true;
        }
    }

    return false;
}

/** @return list<array{string, string, int}> field, operator, line */
function postedFiguresUsedIn(array $tokens, array $significant, array $position, int $from, int $to): array
{
    $found = [];
    for ($j = $from; $j < $to; $j++) {
        if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_VARIABLE || $tokens[$j][1] !== '$request') {
            continue;
        }
        $at = $position[$j] ?? null;
        if ($at === null) {
            continue;
        }
        $field = null;
        $after = $at;
        $next = static fn (int $step): ?array => isset($significant[$step]) ? [$significant[$step], $tokens[$significant[$step]]] : null;

        [$i1, $t1] = $next($at + 1) ?? [null, null];
        $x1 = is_array($t1) ? $t1[1] : $t1;
        if ($x1 === '->') {
            [$i2, $t2] = $next($at + 2) ?? [null, null];
            if (is_array($t2) && $t2[0] === T_STRING) {
                if (in_array($t2[1], ['input', 'get', 'post', 'query'], true)) {
                    [, $t4] = $next($at + 4) ?? [null, null];
                    if (is_array($t4) && $t4[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $field = trim($t4[1], "'\"");
                        $after = $at + 5;
                        while (($peek = $next($after)) && (is_array($peek[1]) ? $peek[1][1] : $peek[1]) !== ')') {
                            $after++;
                        }
                        $after++;
                    }
                } else {
                    $field = $t2[1];
                    $after = $at + 2;
                }
            }
        } elseif ($x1 === '[') {
            [, $t2] = $next($at + 2) ?? [null, null];
            if (is_array($t2) && $t2[0] === T_CONSTANT_ENCAPSED_STRING) {
                $field = trim($t2[1], "'\"");
                $after = $at + 3;
            }
        }
        if ($field === null) {
            continue;
        }

        $operator = null;
        foreach ([$next($after + 1), $next($at - 1)] as $index => $neighbour) {
            if ($neighbour === null || $operator !== null) {
                continue;
            }
            [, $token] = $neighbour;
            $text = is_array($token) ? $token[1] : $token;
            $code = is_array($token) ? $token[0] : $text;
            if ($text === '->' || $text === '-' && $index === 1 && false) {
                continue;
            }
            if (in_array($text, ARITHMETIC, true) || in_array($code, COMPARISONS, true) || in_array($text, ['<', '>'], true)) {
                $operator = is_array($token) ? trim($token[1]) : $token;
            }
        }
        if ($operator !== null) {
            $found[] = [$field, $operator, is_array($tokens[$j]) ? $tokens[$j][2] : 0];
        }
    }

    return $found;
}

$classes = requestClassesIn($tree, $roots);
$lines = [];
foreach (phpFilesIn($tree, $roots) as $file) {
    if (!str_contains((string) file_get_contents($file), '$request')) {
        continue;
    }
    foreach (hitsIn($file, $classes) as [$path, $method, $field, $operator, $line]) {
        $relative = ltrim(substr($path, strlen($tree)), '/');
        $lines[$relative . "\t" . $method . "\t" . $field . "\t" . $operator] = true;
    }
}

$lines = array_keys($lines);
sort($lines);
foreach ($lines as $line) {
    echo $line, PHP_EOL;
}
printf("%d posted values are used as a number where no rule set on the method's own path names them.%s", count($lines), PHP_EOL);
