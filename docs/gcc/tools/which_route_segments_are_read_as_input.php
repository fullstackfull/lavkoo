<?php

/**
 * Which ROUTE SEGMENTS a controller reads as though they were posted input.
 *
 * `Route::get('status/{id}/{status}', 'updateStatus')` puts two values in the PATH. A method reads them by taking them as parameters, or by
 * asking `$request->route('status')`, or -- by an accident of a different mechanism -- through `$request['status']`, whose `Request::__get`
 * falls back to `$this->route($key)` (Request.php:794, 839). What does NOT read them is `$request->get('status')`: that is Symfony's
 * `Request::get()` (http-foundation/Request.php:752), which reads the attributes bag, then the query, then the body, and Laravel's
 * `Router::substituteBindings` writes route parameters into none of the three -- it sets only a route RESOLVER on the request
 * (Router.php:795). `$request->input()` and `$request->query()` are the same: both read `all()`, which is query plus body plus files.
 *
 * So a method that declares `{status}` and reads `$request->get('status', 0)` silently uses the DEFAULT for every request that does not also
 * carry `?status=`. That was commit dfcd0daf's defect, in `Admin\Promotion\CouponController::updateStatus`: `GET admin/coupon/status/7/1`
 * disabled coupon 7 while its own URL said enable. It survived because the screen that sends it is a GET form which puts the new status in
 * the path AND submits a checkbox carrying 1 only when the coupon is being turned on, so for every real click the two agreed and the right
 * value was written -- by the query. Only a hand-typed or copied URL showed it, and nothing in the tree asked whether any other controller
 * made the same mistake.
 *
 * ## What it reads
 *
 * Every route declaration carrying a `{segment}`, in every route file under `routes/` and every `Modules/* /Routes/`, resolved to the
 * CONTROLLER FILE that handles it -- through `Route::controller(X::class)->group(...)`, also where `controller()` comes later in the chain
 * (`Route::prefix('x')->controller(X::class)->group(...)`), through `[X::class, 'method']`, through
 * `'Controller@method'` and through a single-action `X::class` whose method is `__invoke` -- and then, in that file, every
 *
 *     $request->get|input|query|post('K')     request()->get|input|query|post('K')     request('K')     $request->all()['K']
 *
 * whose `K` is a segment name THAT METHOD'S OWN route declares.
 *
 * Resolving the controller is the whole of the tool's precision. A first run that mapped the handler METHOD NAME to segments without it
 * reported 31 rows for this repository, 29 of them other controllers' `updateStatus()` and `index()` reading a `status` their own routes do
 * not carry -- `updateStatus` alone is declared on twenty routes here, and unioning their segments makes every one of them a false hit.
 *
 * ## What it cannot say
 *
 * Whether a hit is a defect. A method may read the segment positionally AND the query as a fallback, which is the correct shape for a pair of
 * routes where only one carries the segment; both of this repository's remaining hits are exactly that. The register in
 * `tests/Unit/Ci/EveryRouteSegmentReadAsInputIsAccountedForTest` is where each hit is answered by reading.
 *
 * It also cannot see a request parameter named anything but `$request`, a key built at runtime (`$request->get($field)`), or a read that
 * reaches the segment through a helper the method calls. Those are blind spots, not silence.
 *
 * And it reads a route's first two arguments by SCANNING them, quote by quote, rather than by a pattern. A pattern whose URI group may cross
 * a newline runs past a closure route's own arguments and takes a string literal from inside the closure BODY as the handler: that is how
 * `auction-time/{auction_id}` first reported itself as a controller method called `date`.
 *
 * ## How to run it
 *
 *     php docs/gcc/tools/which_route_segments_are_read_as_input.php
 *     TREE=/some/sandbox ROOTS=app php docs/gcc/tools/which_route_segments_are_read_as_input.php
 *
 * `TREE` is the repository to read (default: this repository). `ROOTS` is a space-separated list of controller directories inside it
 * (default: `app Modules`). Output is one tab-separated line per row, sorted, then a count line with no tab in it:
 *
 *     read<TAB>controller file<TAB>method<TAB>segment<TAB>the call as written
 *     closure<TAB>route file<TAB>VERB and the URI       -- a parameter-carrying route handled by a closure: no controller to read
 *     unresolved<TAB>route file<TAB>VERB and the handler -- the parser could not name the controller: a BLIND SPOT, not a clean row
 *
 * The counts on the last line are counted from the rows printed above it, not from what was collected: a format that cannot tell two rows
 * apart would otherwise report more than it shows, and the verb is in the closure rows because two of this repository's are the GET and the
 * POST of one URI and were identical without it.
 *
 * An `unresolved` row is the one output that means the tool is wrong rather than the code. Two resolver defects each shrank this census in
 * silence before the guard pinned the count: an import written `use X\Y\ChatController as VendorChatController;` was missed by an import
 * pattern that required the statement to end right after the class name, which blinded it to eight of `routes/rest_api/v2/api.php`'s
 * parameter-carrying routes; and a fully qualified `\App\Http\...::class` written inline, with no import at all, needs the class name used as
 * its own fallback.
 */

/** The ways a method reads what was POSTED or queried -- none of which reach a route segment. */
const INPUT_READS = '/(?:\$request|request\(\))->(get|input|query|post)\(\s*\'(\w+)\''
    . '|(?<![>$\w])request\(\s*\'(\w+)\''
    . '|\$request->all\(\)\s*\[\s*\'(\w+)\'/';

/** @return list<string> every route file: everything under routes/, and every Modules/<name>/Routes/ */
function routeFilesIn(string $tree): array
{
    $files = [];

    foreach (array_merge([$tree . '/routes'], glob($tree . '/Modules/*/Routes') ?: []) as $directory) {
        if (!is_dir($directory)) {
            continue;
        }

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }

    sort($files);

    return $files;
}

/** @return list<string> every PHP file under the given roots */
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

/** The offset just past the `}` that closes the `{` at $start. Route URIs hold `{id}`, which is balanced and so cancels out. */
function endOfBlock(string $text, int $start): int
{
    $depth = 0;
    $length = strlen($text);

    for ($i = $start; $i < $length; $i++) {
        if ($text[$i] === '{') {
            $depth++;
        } elseif ($text[$i] === '}') {
            if (--$depth === 0) {
                return $i + 1;
            }
        }
    }

    return $length;
}

/**
 * The first two arguments of the call whose `(` is at $open, as written, or null where the call does not have two.
 *
 * Read by scanning rather than by a pattern, because a pattern cannot be trusted here: a non-greedy `uri` that may cross a newline runs
 * past a closure route's own arguments and takes a string literal from INSIDE the closure body as the handler, which is how
 * `routes/admin/routes.php`'s `auction-time/{auction_id}` first reported itself as a controller method called `date`.
 *
 * @return array{0: string, 1: string}|null
 */
function firstTwoArgumentsAt(string $text, int $open): ?array
{
    $arguments = [''];
    $depth = 0;
    $quote = null;
    $length = strlen($text);

    for ($i = $open; $i < $length; $i++) {
        $character = $text[$i];

        if ($quote !== null) {
            $arguments[count($arguments) - 1] .= $character;

            if ($character === '\\') {
                $arguments[count($arguments) - 1] .= $text[++$i] ?? '';
            } elseif ($character === $quote) {
                $quote = null;
            }

            continue;
        }

        if ($character === '\'' || $character === '"') {
            $quote = $character;
            $arguments[count($arguments) - 1] .= $character;

            continue;
        }

        if ($character === '(' || $character === '[' || $character === '{') {
            if (++$depth === 1) {
                continue;
            }
        } elseif ($character === ')' || $character === ']' || $character === '}') {
            if (--$depth === 0) {
                break;
            }
        } elseif ($character === ',' && $depth === 1) {
            if (count($arguments) === 2) {
                break;
            }

            $arguments[] = '';

            continue;
        }

        $arguments[count($arguments) - 1] .= $character;
    }

    return count($arguments) === 2 ? [trim($arguments[0]), trim($arguments[1])] : null;
}

/**
 * Short name => fully qualified name, for a route file. `use A\B\C;` and `use A\B\C as D;` both count: missing the second blinded the
 * census to every route in two chat groups.
 *
 * @return array<string, string>
 */
function importsOf(string $text): array
{
    preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?\s*;/m', $text, $matches, PREG_SET_ORDER);

    $imports = [];

    foreach ($matches as $match) {
        $alias = $match[2] ?? '';
        $imports[$alias !== '' ? $alias : substr(strrchr('\\' . $match[1], '\\') ?: '', 1)] = $match[1];
    }

    return $imports;
}

/** The file a class name lives in, or null if it is outside the trees this tool reads. */
function fileOfClass(string $name, string $tree): ?string
{
    $name = ltrim($name, '\\');

    foreach (['App\\' => 'app/', 'Modules\\' => 'Modules/'] as $prefix => $directory) {
        if (str_starts_with($name, $prefix)) {
            $path = $directory . str_replace('\\', '/', substr($name, strlen($prefix))) . '.php';

            return is_file($tree . '/' . $path) ? $path : null;
        }
    }

    return null;
}

/** The controller itself or, when two panels share the method, the trait of it that holds the method. */
function fileThatDeclares(string $method, string $file, string $tree): ?string
{
    $text = (string) file_get_contents($tree . '/' . $file);

    if (preg_match('/function\s+' . preg_quote($method, '/') . '\s*\(/', $text) === 1) {
        return $file;
    }

    $imports = importsOf($text);
    preg_match_all('/^[ \t]+use\s+([\w\\\\]+(?:\s*,\s*[\w\\\\]+)*)\s*[;{]/m', $text, $used);

    foreach (array_merge([], ...array_map(static fn (string $names): array => preg_split('/\s*,\s*/', $names), $used[1])) as $trait) {
        $shared = fileOfClass(name: $imports[$trait] ?? $trait, tree: $tree);
        $declaring = $shared === null ? null : fileThatDeclares(method: $method, file: $shared, tree: $tree);

        if ($declaring !== null) {
            return $declaring;
        }
    }

    return null;
}

/**
 * @return array{0: array<string, array<string, true>>, 1: list<string>}
 *     the segments of each (controller file, method), and one row per parameter-carrying route with no controller to read
 */
function routeSegmentsOf(string $tree): array
{
    $segments = [];
    $unreadable = [];

    foreach (routeFilesIn($tree) as $path) {
        $text = (string) file_get_contents($path);
        $relative = substr($path, strlen($tree) + 1);
        $imports = importsOf($text);

        $groups = [];
        preg_match_all('/(?:Route::|->)controller\(\s*([\w\\\\]+)::class\s*\)/', $text, $declared, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($declared as $group) {
            $after = substr($text, $group[0][1] + strlen($group[0][0]));

            if (!preg_match('/group\(\s*(?:static\s+)?function\s*\([^)]*\)\s*(?:use\s*\([^)]*\)\s*)?(?::\s*\w+\s*)?\{/', $after, $opening, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $brace = $group[0][1] + strlen($group[0][0]) + $opening[0][1] + strlen($opening[0][0]) - 1;
            $groups[] = [$brace, endOfBlock($text, $brace), $group[1][0]];
        }

        preg_match_all('/Route::(get|post|put|patch|delete|any|match)\s*\(/', $text, $calls, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        foreach ($calls as $declaration) {
            $call = $declaration[0];
            $verb = strtoupper($declaration[1][0]);
            $arguments = firstTwoArgumentsAt($text, $call[1] + strlen($call[0]) - 1);

            if ($arguments === null || !preg_match_all('/\{(\w+)\??\}/', $arguments[0], $names)) {
                continue;
            }

            [$uri, $handler] = $arguments;
            $method = null;
            $class = null;

            if (str_starts_with($handler, '[')) {
                if (preg_match('/\[\s*([\w\\\\]+)::class\s*,\s*\'(\w+)\'\s*\]/', $handler, $pair)) {
                    [, $class, $method] = $pair;
                }
            } elseif (str_starts_with($handler, '\'') || str_starts_with($handler, '"')) {
                $written = trim($handler, '\'"');

                if (str_contains($written, '@')) {
                    [$class, $method] = explode('@', $written, 2);
                } else {
                    $method = $written;
                    $enclosing = array_filter($groups, static fn (array $g): bool => $g[0] < $call[1] && $call[1] < $g[1]);
                    $class = $enclosing === [] ? null : end($enclosing)[2];
                }
            } elseif (preg_match('/^[\w\\\\]+::class$/', $handler)) {
                // A single-action controller: the class IS the handler and `__invoke` is the method.
                $class = substr($handler, 0, -strlen('::class'));
                $method = '__invoke';
            } elseif (preg_match('/^(?:static\s+)?(?:function|fn)\s*\(/', $handler)) {
                // A closure route has no controller to read, so it is its own kind of row rather than a blind spot.
                $unreadable[] = "closure\t" . $relative . "\t" . $verb . ' ' . trim($uri, '\'"');

                continue;
            }

            if ($class === null || $method === null) {
                $unreadable[] = "unresolved\t" . $relative . "\t" . $verb . ' ' . $handler;

                continue;
            }

            $file = fileOfClass(name: $imports[ltrim(strrchr('\\' . $class, '\\') ?: '', '\\')] ?? $class, tree: $tree);
            $file = $file === null ? null : fileThatDeclares(method: $method, file: $file, tree: $tree);

            if ($file === null) {
                $unreadable[] = "unresolved\t" . $relative . "\t" . $verb . ' ' . $handler;

                continue;
            }

            foreach ($names[1] as $name) {
                $segments[$file . "\t" . $method][$name] = true;
            }
        }
    }

    sort($unreadable);

    return [$segments, $unreadable];
}

$tree = rtrim(getenv('TREE') ?: dirname(__DIR__, 3), '/');
$roots = preg_split('/\s+/', trim(getenv('ROOTS') ?: 'app Modules')) ?: ['app', 'Modules'];

[$segments, $unreadable] = routeSegmentsOf($tree);

$rows = $unreadable;

foreach (phpFilesUnder(tree: $tree, roots: $roots) as $path) {
    $text = (string) file_get_contents($path);

    if (!preg_match(INPUT_READS, $text)) {
        continue;
    }

    $relative = substr($path, strlen($tree) + 1);

    preg_match_all('/function\s+(\w+)\s*\(/', $text, $declared, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
    preg_match_all(INPUT_READS, $text, $reads, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

    foreach ($reads as $read) {
        $key = '';

        // One pattern, four alternatives: the capture group that holds the key is whichever one matched.
        foreach ([2, 3, 4] as $group) {
            if (($read[$group][0] ?? '') !== '') {
                $key = $read[$group][0];

                break;
            }
        }

        $method = null;

        foreach ($declared as $function) {
            if ($function[0][1] > $read[0][1]) {
                break;
            }

            $method = $function[1][0];
        }

        if ($method === null || !isset($segments[$relative . "\t" . $method][$key])) {
            continue;
        }

        $rows[] = "read\t" . $relative . "\t" . $method . "\t" . $key . "\t" . trim($read[0][0]) . ')';
    }
}

$rows = array_values(array_unique($rows));
sort($rows);

foreach ($rows as $row) {
    echo $row, "\n";
}

printf(
    "%d route files, %d (controller, method) pairs carry a route segment, %d read one as input, %d handled by a closure, %d unresolved.\n",
    count(routeFilesIn($tree)),
    count($segments),
    count(array_filter($rows, static fn (string $row): bool => str_starts_with($row, 'read'))),
    count(array_filter($rows, static fn (string $row): bool => str_starts_with($row, 'closure'))),
    count(array_filter($rows, static fn (string $row): bool => str_starts_with($row, 'unresolved'))),
);
