<?php

/*
 * Turns the request log of a test server into the addresses a run went through.
 *
 *   php scripts/validation/reached.php <area> <log file> [<log file> …]
 *
 * A line is read when it holds a method, a path and an answer: `GET /admin/orders 200`, the log of `php -S` (`[200]: GET /admin/orders`) or
 * that of nginx and Apache (`"GET /admin/orders HTTP/1.1" 200`). Writes docs/final-validation/reached/<area>.jsonl afresh. Reached is
 * not PASSED: the dashboard says it beside the status and never as one.
 */

use Lavkoo\Validation\Addresses;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Results;

(require __DIR__ . '/boot.php')();

$area = Results::nameOf($argv[1] ?? '');
$hits = [];
$unknown = [];
foreach (array_slice($argv, 2) as $log) {
    $lines = fopen($log, 'r') ?: exit(2);
    while (($line = fgets($lines)) !== false) {
        if (!preg_match('/\[(?<before>\d{3})\]: (?<a>[A-Z]+) (?<b>\S+)|"?\b(?<c>GET|POST|PUT|PATCH|DELETE) (?<d>\/\S*)(?: HTTP\/[\d.]+")? (?<after>\d{3})/', $line, $found)) {
            continue;
        }
        [$method, $path, $status] = ($found['before'] ?? '') !== '' ? [$found['a'], $found['b'], $found['before']] : [$found['c'], $found['d'], $found['after']];
        $key = Addresses::keyOf(method: $method, address: $path);
        if ($key === null) {
            $unknown["$method " . strtok($path, '?')] = true;
            continue;
        }
        $hits[$key][$status] = ($hits[$key][$status] ?? 0) + 1;
    }
}
ksort($hits);
$written = '';
foreach ($hits as $key => $statuses) {
    ksort($statuses);
    $written .= json_encode(['feature' => Feature::id('route', $key), 'key' => $key, 'times' => array_sum($statuses), 'answers' => $statuses], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
}
$folder = dirname(__DIR__, 2) . '/' . Results::FOLDER . '/reached';
is_dir($folder) || mkdir($folder, 0777, true);
file_put_contents("$folder/$area.jsonl", $written);
echo count($hits) . ' addresses reached, ' . count($unknown) . " asked for and served by no route (files of the page, or a dead link):\n";
foreach (array_slice(array_keys(array_filter($unknown, static fn (string $asked): bool => !preg_match('/\.\w{2,5}$/', $asked), ARRAY_FILTER_USE_KEY)), 0, 50) as $asked) {
    echo "  $asked\n";
}
