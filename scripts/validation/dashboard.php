<?php

/*
 * Writes docs/final-validation/README.md and dashboard.html from the inventory, the results, the defects, baseline.json and ci.json.
 *
 *   php scripts/validation/dashboard.php
 */

use Lavkoo\Validation\Dashboard;
use Lavkoo\Validation\Inventory;
use Lavkoo\Validation\Report;
use Lavkoo\Validation\Results;

require __DIR__ . '/boot.php';

$root = dirname(__DIR__, 2);
$folder = $root . '/' . Results::FOLDER;
$results = new Results($root);
$read = static fn (string $file): array => is_file("$folder/$file") ? json_decode((string) file_get_contents("$folder/$file"), true, 512, JSON_THROW_ON_ERROR) : [];

$code = [];
foreach (glob($root . '/docs/gcc/tracker/axis-*.md') as $file) {
    preg_match('/axis-([a-z]+)-/', $file, $axis);
    preg_match_all('/^\s+- \[(MET|CODED|MISSING|BLOCKED)/m', (string) file_get_contents($file), $criteria);
    $code[strtoupper($axis[1])] = array_count_values($criteria[1]);
}

$report = new Report((new Inventory($root))->read(), $results->all(), $results->defects(), $results->reached());
$dashboard = new Dashboard(report: $report, baseline: $read('baseline.json'), ci: $read('ci.json'), code: $code);
file_put_contents("$folder/README.md", $dashboard->markdown());
file_put_contents("$folder/dashboard.html", $dashboard->html());

foreach ($report->totals() as $name => $count) {
    printf("%-32s %6d\n", $name, $count);
}
echo $report->unknown === [] ? '' : 'Results name features the inventory does not hold: ' . implode(', ', $report->unknown) . "\n";
