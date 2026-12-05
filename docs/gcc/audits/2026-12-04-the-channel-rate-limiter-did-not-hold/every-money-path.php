<?php
// Not "which money class does no test NAME" -- which money class does no test REACH, even through a caller, or a caller's caller.
$money = '/wallet|payment|refund|payout|coupon|tax|currency|commission|transaction|balance|ledger|money|settle|invoice|price|discount|credit|debit|fee|charge/i';
$roots = ['app', 'Modules'];

function phpFilesIn(array $roots): array
{
    $out = [];
    foreach ($roots as $root) {
        if (!is_dir($root)) { continue; }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() === 'php') { $out[$f->getPathname()] = file_get_contents($f->getPathname()); }
        }
    }
    return $out;
}

$source = phpFilesIn($roots);
$classOf = [];
foreach ($source as $path => $code) {
    if (preg_match('/\b(?:final\s+)?(?:abstract\s+)?class\s+(\w+)/', $code, $m)) { $classOf[$path] = $m[1]; }
}

$candidates = [];
foreach ($classOf as $path => $name) {
    if (str_starts_with($path, 'app/Services') || str_starts_with($path, 'app/Http/Middleware')) {
        if (preg_match($money, $name) || preg_match($money, $path)) { $candidates[$name] = $path; }
    }
}

$testText = implode("\n", phpFilesIn(['tests']));
$namedByATest = fn (string $class): bool => str_contains($testText, $class);

// Everything that mentions this class by name, anywhere in the application, blades included.
$mentions = [];
foreach ($source as $path => $code) { $mentions[$path] = $code; }
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('resources/views', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (str_ends_with($f->getFilename(), '.blade.php')) { $mentions[$f->getPathname()] = file_get_contents($f->getPathname()); }
}
// config/ and database/ too: a class registered as a `::class` string in a config file is wired up, and leaving config out of
// the scan is what made PaymentFeeContributor read as reached by nothing when `config/operational_costs.php` names it.
foreach (['routes', 'config', 'database', 'bootstrap'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() === 'php') { $mentions[$f->getPathname()] = file_get_contents($f->getPathname()); }
    }
}

/**
 * The command signatures and route strings by which a test reaches a class WITHOUT naming anything.
 *
 * This is the hole that made the first honest-looking run wrong. A feature test writes `Artisan::call('fulfillment:compatibility')`
 * or `$this->get(route('admin.exports.orders'))`, which names neither the command class, nor the controller, nor anything they
 * hold -- so a thoroughly driven class read as reached by nothing. Three classes surfaced that way and every one of them was
 * covered.
 *
 * @return list<string>
 */
function handlesOf(string $path, string $code, array $mentions): array
{
    $handles = [];

    if (preg_match('/\$(?:signature|name)\s*=\s*[\'"]([a-z0-9:_-]+)/i', $code, $m)) {
        $handles[] = $m[1];
    }

    // A route line that names this file's class carries, in its own quoted strings, the uri and the route name a test would use.
    $class = basename($path, '.php');
    foreach ($mentions as $other => $text) {
        if (!str_starts_with($other, 'routes/')) { continue; }
        foreach (explode("\n", $text) as $line) {
            if (!str_contains($line, $class)) { continue; }
            preg_match_all('/[\'"]([a-z0-9][a-z0-9._\/{}-]{3,})[\'"]/i', $line, $found);
            foreach ($found[1] as $candidate) { $handles[] = $candidate; }
        }
    }

    return array_values(array_unique($handles));
}

function callersOf(string $class, array $mentions, array $classOf): array
{
    $out = [];
    foreach ($mentions as $path => $code) {
        if (basename($path) === $class . '.php') { continue; }
        if (preg_match('/\b' . preg_quote($class, '/') . '\b/', $code)) { $out[$path] = $classOf[$path] ?? basename($path); }
    }
    return $out;
}

$verdict = [];
foreach ($candidates as $name => $path) {
    if ($namedByATest($name)) { $verdict[$name] = ['named', '']; continue; }

    $first = callersOf($name, $mentions, $classOf);
    foreach ($first as $cp => $cn) {
        if ($namedByATest($cn)) { $verdict[$name] = ['via a caller', $cn]; continue 2; }
    }
    foreach ($first as $cp => $cn) {
        foreach (handlesOf($cp, $mentions[$cp] ?? '', $mentions) as $handle) {
            if (str_contains($testText, $handle)) { $verdict[$name] = ['via a command or route', $cn . ' (' . $handle . ')']; continue 3; }
        }
    }
    foreach ($first as $cp => $cn) {
        foreach (callersOf($cn, $mentions, $classOf) as $gp => $gn) {
            if ($namedByATest($gn)) { $verdict[$name] = ["via a caller's caller", $cn . ' <- ' . $gn]; continue 3; }
            foreach (handlesOf($gp, $mentions[$gp] ?? '', $mentions) as $handle) {
                if (str_contains($testText, $handle)) { $verdict[$name] = ['via a command or route', $gn . ' (' . $handle . ')']; continue 4; }
            }
        }
    }
    $verdict[$name] = ['UNREACHED', implode(', ', array_values($first)) ?: 'nothing names it either'];
}

$counts = [];
foreach ($verdict as $v) { $counts[$v[0]] = ($counts[$v[0]] ?? 0) + 1; }
printf("money-path classes examined: %d\n", count($candidates));
foreach ($counts as $k => $n) { printf("  %-22s %d\n", $k, $n); }
echo "\nreached by no test, by any route of two hops:\n\n";
foreach ($verdict as $name => $v) {
    if ($v[0] !== 'UNREACHED') { continue; }
    printf("  %-40s %4d lines  callers: %s\n", $name, count(file($candidates[$name])), $v[1]);
}
