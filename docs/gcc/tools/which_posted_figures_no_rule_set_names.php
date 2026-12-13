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
 *   - a rule set BUILT from the request's own keys -- `Class::method(array_keys($request->all()))` -- whose field names are read out of the
 *     builder it names, because that is the only way a field name the form invented can be bounded at all
 *
 * and then every use of a posted value -- `$request->name`, `$request['name']`, `$request->input('name')`, `$request->get('name')` -- that
 * is used as a number, which is either of two shapes:
 *
 *   - it sits next to an arithmetic operator (`/ * + - %`) or a size comparison (`< > <= >= <=>`)
 *   - it is handed straight to a function whose parameter PHP itself declares `int|float`: abs(), round(), floor(), ceil(), sqrt(),
 *     intdiv(), fdiv(), number_format(). `abs('banana')` is a TypeError, which is the 500 this census exists to find, and no operator
 *     appears anywhere near it. Nine sites hid from this census for exactly that reason until 2026-12-12.
 *
 * A name used either way and named by none of the rule sets above is one line of output. Where the FIELD NAME is built at runtime --
 * `$request['price_' . str_replace('.', '_', $combination)]`, which is how a product form posts one figure per variant -- the line reports
 * the literal prefix and a `*`: `price_*`, a family rather than a field, which is what a reader can go and look for.
 *
 * ## What it cannot say
 *
 * Whether a hit is a defect, and three kinds of bound are invisible to it:
 *
 *  - A value carried through a local first (`$amount = $request->order_amount;` then `$amount / 100`) is not reported. This net is
 *    deliberately first-order: the indirect form needs flow analysis, and a census nobody can check by reading is worse than none.
 *  - A bound set outside the method -- by a service, a cast, a route-level middleware, a gateway's own refusal -- is not read.
 *  - A comparison can be perfectly safe on a value that is not a figure at all (`$request->sort_by > ...`).
 *  - A value handed to a function of this tree's own whose parameter is typed `float` is not reported either: only PHP's own numeric
 *    built-ins are read, because resolving an instance call's class is the flow analysis the first point rules out. Five clearance sites
 *    that hand a posted figure to `currencyConverter(float|null)` were found by hand and are recorded in the register.
 *  - A figure read through one of the request's own CASTING readers -- `$request->float('x') * 2`, `$request->integer('qty') + 1` -- is
 *    not reported, because only `input`, `get`, `post` and `query` name a field here and every other `$request->name(` is read as the
 *    method call it is. That is the right silence: the cast IS the bound, and `$request->float('banana')` is 0.0 and not a TypeError.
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

/**
 * Functions whose parameter at the position a posted figure is handed to is declared `int|float` by PHP itself, so handing a posted value
 * to one of these is using it as a number as surely as dividing by it. `abs('banana')` is a TypeError, not a 0.
 *
 * Measured on PHP 8.3.6: abs(), round(), floor(), ceil(), sqrt(), intdiv(), fdiv() and number_format() all declare `int|float $num`
 * (or `int $num` for intdiv) and throw for a non-numeric string. max() and min() are deliberately NOT here: they take mixed and compare.
 */
const NUMERIC_BUILT_INS = ['abs', 'round', 'floor', 'ceil', 'sqrt', 'intdiv', 'fdiv', 'number_format'];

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

/** name => the file that declares it, for every class in the tree. */
function classFilesIn(string $tree, array $roots): array
{
    static $classes = null;
    if ($classes !== null) {
        return $classes;
    }
    $classes = [];
    foreach (phpFilesIn($tree, $roots) as $file) {
        if (preg_match('/^\s*(?:final\s+)?(?:abstract\s+)?class\s+(\w+)/m', (string) file_get_contents($file), $found)) {
            $classes[$found[1]] ??= $file;
        }
    }

    return $classes;
}

/**
 * The field names a rule set built from the request's OWN KEYS can name, which is the only way a form's invented names can be bounded.
 *
 * `$request->validate(PostedProductFigures::variantRules(fields: array_keys($request->all())))` is the shape, and it is the answer to the
 * defect that made this pass necessary: a product form posts one `qty_<combination>` and one `price_<combination>` per variant, under names
 * it builds from the option values it was handed, so no rule set written in advance can spell them and no earlier census could see them.
 * A rule set built by READING the names the request carried can, and this reads what such a builder is able to name:
 *
 *   - the literal keys of the array the builder's own method returns (`current_stock`),
 *   - one `<prefix>*` per string in any `self::CONST` array the method consults, which is how a prefix builder decides (`qty_`, `price_`),
 *   - the same, one level down, for a `self::otherMethod()` the method delegates to.
 *
 * It reads only a STATIC call -- `Class::method(array_keys($request->all()))`. An instance builder would need the variable's type resolved,
 * and the tree has none. A const array whose strings are not prefixes would be read as names here; the register is the check on that.
 *
 * @return list<string>
 */
function namesOfARuleSetBuiltFromTheRequestsOwnKeys(string $body, string $tree, array $roots): array
{
    preg_match_all('/(\w+)\s*::\s*(\w+)\s*\(\s*(?:\w+\s*:\s*)?array_keys\s*\(\s*\$request\s*->\s*all\s*\(\s*\)\s*\)/', $body, $calls, PREG_SET_ORDER);
    $names = [];
    foreach ($calls as [, $class, $method]) {
        $seen = [];
        $names = [...$names, ...namesABuilderCanProduce($class, $method, $tree, $roots, $seen)];
    }

    return $names;
}

/** @return list<string> */
function namesABuilderCanProduce(string $class, string $method, string $tree, array $roots, array &$seen): array
{
    $files = classFilesIn($tree, $roots);
    if (!isset($files[$class]) || isset($seen[$class . '::' . $method])) {
        return [];
    }
    $seen[$class . '::' . $method] = true;
    $source = (string) file_get_contents($files[$class]);
    $tokens = token_get_all($source);
    [$bodyFrom, $bodyTo] = bodyOfTheMethod($tokens, $method);
    if ($bodyFrom === null || $bodyTo === null) {
        return [];
    }

    $names = [];
    for ($j = $bodyFrom; $j < $bodyTo; $j++) {
        $token = $tokens[$j];
        $text = is_array($token) ? $token[1] : $token;
        if ($text === '[') {
            // Every bracket, not only the first: `keysOfTheArrayAt` reports a `'literal' =>` pair and nothing else, so a subscript
            // (`$rules[$field]`) and an empty literal (`$rules = []`) both contribute nothing of their own.
            $names = [...$names, ...keysOfTheArrayAt($tokens, $j)];
        }
        if (!is_array($token) || $token[0] !== T_DOUBLE_COLON) {
            continue;
        }
        $after = $tokens[$j + 1] ?? null;
        $word = is_array($after) ? $after[1] : null;
        if ($word === null) {
            continue;
        }
        if (preg_match('/const\s+' . preg_quote($word, '/') . '\s*=\s*\[([^\]]*)\]/', $source, $constant) === 1) {
            foreach (preg_split('/\s*,\s*/', trim($constant[1])) ?: [] as $string) {
                if (preg_match('/^[\'"](.+)[\'"]$/', trim($string), $literal) === 1) {
                    $names[] = $literal[1] . '*';
                }
            }
            continue;
        }
        $names = [...$names, ...namesABuilderCanProduce($class, $word, $tree, $roots, $seen)];
    }

    return $names;
}

/** @return array{int|null, int|null} the first and last token of the named method's body */
function bodyOfTheMethod(array $tokens, string $method): array
{
    for ($i = 0, $last = count($tokens); $i < $last; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
            continue;
        }
        $named = null;
        for ($j = $i + 1; $j < $last; $j++) {
            $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
            if ($named === null && is_array($tokens[$j]) && preg_match('/^\w+$/', $text) === 1) {
                $named = $text;
                if ($named !== $method) {
                    break;
                }
            }
            if ($text === '{') {
                $depth = 0;
                for ($k = $j; $k < $last; $k++) {
                    $at = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                    if ($at === '{') {
                        $depth++;
                    } elseif ($at === '}' && --$depth === 0) {
                        return [$j, $k];
                    }
                }
                break;
            }
            if ($text === ';') {
                break;
            }
        }
    }

    return [null, null];
}

/** @return list<array{string, string, string, string}> path, method, field, operator */
function hitsIn(string $file, array $classes, string $tree, array $roots): array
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
        $named = [...$named, ...namesOfARuleSetBuiltFromTheRequestsOwnKeys($body, $tree, $roots)];

        foreach (postedFiguresUsedIn($tokens, $significant, $position, $bodyFrom, $bodyTo) as [$field, $operator, $line]) {
            if (isNamedBy($field, $named) || asksWhetherItIsANumber($body, $field)) {
                continue;
            }
            $hits[] = [$file, str_ends_with($name, 'closure') ? $name : $name . '()', $field, $operator, $line];
        }
    }

    return $hits;
}

/**
 * Whether one of the rule sets on this path names the field, reading a `<prefix>*` entry as the prefix it is.
 *
 * A rule set built from the request's own keys names a FAMILY of fields, not one field, which is the whole point of building it that way:
 * `price_*` is the answer to every `price_<combination>` a product form invents, and to a literal `price_S` written in the source too.
 */
function isNamedBy(string $field, array $named): bool
{
    foreach ($named as $name) {
        if ($name === $field || str_ends_with($name, '*') && str_starts_with($field, substr($name, 0, -1))) {
            return true;
        }
    }

    return false;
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

/**
 * The call a posted value sits directly inside, as the callee's name and the argument's position, or null when it sits in no call.
 *
 * First-order like the rest of this census: it walks left from the value over its own argument list only, so in
 * `abs(convert($request['price_' . $str]))` the call it reports is `convert`, which is the one handed the posted value. A named
 * argument (`number_format(num: $request['x'])`) reports the parameter's name in place of its position.
 *
 * @return array{string, int|string}|null
 */
function theCallAValueSitsIn(array $tokens, array $significant, int $at): ?array
{
    $textAt = static function (int $step) use ($tokens, $significant): ?string {
        if (!isset($significant[$step])) {
            return null;
        }
        $token = $tokens[$significant[$step]];

        return is_array($token) ? $token[1] : $token;
    };

    $argument = 0;
    $parameter = null;
    $depth = 0;
    for ($step = $at - 1; $step >= 0; $step--) {
        $text = $textAt($step);
        if ($text === null || in_array($text, [';', '{', '}'], true)) {
            return null;
        }
        if (in_array($text, [')', ']'], true)) {
            $depth++;
            continue;
        }
        if ($text === '[') {
            if ($depth === 0) {
                // An array literal, not an argument list. The value is an element, and nothing here says what reads it.
                return null;
            }
            $depth--;
            continue;
        }
        if ($text === '(') {
            if ($depth > 0) {
                $depth--;
                continue;
            }
            $callee = $textAt($step - 1);
            $reserved = ['function', 'fn', 'if', 'elseif', 'while', 'for', 'foreach', 'switch', 'match', 'return', 'echo', 'print', 'array', 'isset', 'empty', 'unset', 'list'];
            if ($callee === null || preg_match('/^\w+$/', $callee) !== 1 || in_array($callee, $reserved, true)) {
                return null;
            }

            return [$callee, $parameter ?? $argument];
        }
        if ($depth > 0) {
            continue;
        }
        if ($text === ',') {
            $argument++;
            continue;
        }
        if ($text === ':') {
            $name = $textAt($step - 1);
            if ($name === null || preg_match('/^\w+$/', $name) !== 1) {
                return null;
            }
            $parameter = $name;
            $step--;
        }
    }

    return null;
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
                    // A METHOD call, not a property: `$request->only('zip')`, `$request->has('x')`, `$request->ajax()`. The word after the
                    // arrow is the method's name and no field is named, so reading it as one invented a field called `only` -- whose
                    // `+` was an array union and not arithmetic at all. The four readers above are the only ones that name a field.
                    [, $t3] = $next($at + 3) ?? [null, null];
                    if ((is_array($t3) ? $t3[1] : $t3) === '(') {
                        continue;
                    }
                    $field = $t2[1];
                    $after = $at + 2;
                }
            }
        } elseif ($x1 === '[') {
            [, $t2] = $next($at + 2) ?? [null, null];
            if (is_array($t2) && $t2[0] === T_CONSTANT_ENCAPSED_STRING) {
                $field = trim($t2[1], "'\"");
                $after = $at + 3;
                // A field name the form invented: `$request['price_' . str_replace('.', '_', $str)]`. The name is not in the source and
                // no rule set can spell it, so the census reports the literal prefix with a `*`, which is what a reader can look for.
                // Nine sites hid from this census for exactly that reason, and the operator is past the closing bracket, not the dot.
                [, $t3] = $next($at + 3) ?? [null, null];
                if ((is_array($t3) ? $t3[1] : $t3) === '.') {
                    $field .= '*';
                    $after = $at + 2;
                    for ($depth = 0; ($peek = $next($after)) !== null; $after++) {
                        $text = is_array($peek[1]) ? $peek[1][1] : $peek[1];
                        if ($text === '[') {
                            $depth++;
                        } elseif ($text === ']') {
                            if ($depth === 0) {
                                break;
                            }
                            $depth--;
                        }
                    }
                }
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
        if ($operator === null) {
            // Handed to a function that declares its parameter `int|float`: using a posted value as a number without writing an operator.
            // This is how the nine variant-price sites hid. `abs($request['price_' . $combination])` has no operator anywhere near it, and
            // `abs('banana')` is the TypeError this census exists to find, so the call's own name is the operator worth reporting.
            $call = theCallAValueSitsIn($tokens, $significant, $at);
            if ($call !== null && in_array($call[0], NUMERIC_BUILT_INS, true)) {
                $operator = $call[0] . '()';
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
    foreach (hitsIn($file, $classes, $tree, $roots) as [$path, $method, $field, $operator, $line]) {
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
