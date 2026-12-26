<?php

/*
 * The inventory of every function of LAVKOO.
 *
 *   php scripts/validation/inventory.php build [--customer=<checkout of lavkooapp>] [--seller=<checkout of lavkooappseller>]
 *   php scripts/validation/inventory.php check [--customer=…] [--seller=…]     fails when the tree has something the inventory lacks
 *   php scripts/validation/inventory.php count
 *   php scripts/validation/inventory.php find <words>                          the ids whose name, key or source holds every word
 */

use Lavkoo\Validation\Inventory;

(require __DIR__ . '/boot.php')();

$inventory = new Inventory(dirname(__DIR__, 2));
$checkouts = [];
$words = [];
foreach (array_slice($argv, 2) as $argument) {
    match (true) {
        str_starts_with($argument, '--customer=') => $checkouts['customer-app'] = substr($argument, strlen('--customer=')),
        str_starts_with($argument, '--seller=') => $checkouts['seller-app'] = substr($argument, strlen('--seller=')),
        default => $words[] = $argument,
    };
}

switch ($argv[1] ?? '') {
    case 'build':
        $inventory->write($checkouts);
        // no break: what was written is counted
    case 'count':
        $counts = [];
        foreach ($inventory->read() as $feature) {
            $counts[$feature['kind']][$feature['surface']] = ($counts[$feature['kind']][$feature['surface']] ?? 0) + 1;
        }
        foreach ($counts as $kind => $surfaces) {
            printf("%-18s %6d   %s\n", $kind, array_sum($surfaces), implode(', ', array_map(static fn (string $surface, int $count): string => "$surface $count", array_keys($surfaces), $surfaces)));
        }
        printf("%-18s %6d\n", 'all', array_sum(array_map('array_sum', $counts)));
        exit(0);
    case 'check':
        $differences = $inventory->differences($checkouts);
        foreach ($differences['missing'] as $line) {
            echo "not in the inventory: $line\n";
        }
        foreach ($differences['gone'] as $line) {
            echo "written down and gone: $line\n";
        }
        echo count($differences['missing']) . ' missing, ' . count($differences['gone']) . " gone\n";
        exit($differences['missing'] === [] && $differences['gone'] === [] ? 0 : 1);
    case 'find':
        foreach ($inventory->read() as $feature) {
            $text = mb_strtolower($feature['name'] . ' ' . $feature['key'] . ' ' . $feature['source'] . ' ' . $feature['kind']);
            if (array_filter($words, static fn (string $word): bool => !str_contains($text, mb_strtolower($word))) === []) {
                echo "{$feature['id']}  {$feature['kind']}  {$feature['surface']}  {$feature['name']}  [{$feature['key']}]\n";
            }
        }
        exit(0);
    default:
        fwrite(STDERR, "build, check, count or find\n");
        exit(2);
}
