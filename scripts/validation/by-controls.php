<?php

/*
 * What a proven control proves beside itself, read from the evidence it was accepted on.
 *
 *   php scripts/validation/by-controls.php
 *
 * An address passes when a control that was accepted sent its work there and it answered without a refusal: every address that was written
 * to, and an address that was read when it brought what the control was accepted for. What every page asks for by itself is left out: an
 * address that more than FEW controls went by proves nothing about any of them.
 *
 * A screen, and the address that opens it, pass when they opened without an error and a control that is drawn on that very screen did its
 * work there. A screen on which nothing was proven stays «opened». Writes docs/final-validation/results/by-controls.jsonl afresh.
 */

use Lavkoo\Validation\Addresses;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Results;

(require __DIR__ . '/boot.php')();

const FEW = 6;

$root = dirname(__DIR__, 2) . '/' . Results::FOLDER;
$rowsOf = static function (string $file): Generator {
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        yield json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }
};
$features = [];
foreach (glob("$root/inventory/*.json") as $file) {
    $features += array_column(json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['features'], null, 'id');
}
$screens = array_column(array_filter($features, static fn (array $feature): bool => $feature['kind'] === 'screen'), 'id', 'key');
$proven = $failed = [];
foreach (glob("$root/results/*.jsonl") as $file) {
    foreach (basename($file) === 'by-controls.jsonl' ? [] : $rowsOf($file) as $row) {
        foreach ($row['features'] as $id) {
            if ($row['status'] === 'PASSED' && ($row['depth'] ?? '') !== 'opens') {
                $proven[$id] = true;
            }
        }
    }
}

$facts = [];
$askedBy = [];
$evidence = new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/evidence/controls")), '/\.jsonl$/');
foreach ($evidence as $file) {
    // A form that was rightly refused proves the refusal, not the work of the address behind it.
    if (str_contains((string) $file, '/refusals/')) {
        continue;
    }
    foreach ($rowsOf((string) $file) as $fact) {
        if (!isset($proven[$fact['id'] ?? '']) || !isset($features[$fact['id']]) || !empty($fact['errors'])) {
            continue;
        }
        $fact['in'] = 'docs/final-validation' . substr((string) $file, strlen($root));
        $facts[] = $fact;
        foreach ($fact['requests'] ?? [] as $request) {
            $askedBy[implode(' ', array_slice(explode(' ', strtok($request, '?')), 1))][$fact['id']] = true;
        }
    }
}

$passed = [];
$pass = static function (?string $id, array $fact, string $what) use (&$passed, $features): void {
    if ($id === null || !isset($features[$id]) || isset($passed[$id])) {
        return;
    }
    $passed[$id] = ['features' => [$id], 'scenario' => $what, 'status' => 'PASSED', 'at' => gmdate('Y-m-d\TH:i:s\Z'), 'role' => $features[$id]['role'] ?? '-', 'browser' => 'chromium', 'device' => 'desktop 1440', 'market' => 'SA', 'expected' => 'The work of the control is done', 'actual' => "{$fact['id']} ({$features[$fact['id']]['name']}) was proven on it: " . mb_substr(implode(' | ', $fact['wrote'] ?? []) ?: ($fact['kept'] ?? $fact['appeared'] ?? $fact['said'] ?? '') ?: implode(' | ', $fact['did'] ?? $fact['requests'] ?? []), 0, 300), 'evidence' => $fact['in']];
};
foreach ($facts as $fact) {
    $page = (string) strtok($fact['page'] ?? '', '?');
    foreach ($fact['requests'] ?? [] as $request) {
        [$status, $method, $address] = explode(' ', $request, 3) + [1 => 'GET', 2 => ''];
        $path = (string) strtok($address, '?');
        $isWrite = $method !== 'GET';
        if ((int) $status >= 400 || (!$isWrite && ($path === $page || count($askedBy["$method $path"] ?? []) > FEW))) {
            continue;
        }
        $pass(Addresses::idOf(method: $method, address: $path), $fact, 'What a proven control asks this address to do is done');
    }
    $view = strtok($features[$fact['id']]['key'], ' ');
    $screen = $screens[$view] ?? null;
    if ($screen !== null && $page !== '') {
        $pass($screen, $fact, 'The screen opens without an error and a control of its own does its work on it');
        $pass(Addresses::idOf(method: 'GET', address: $page), $fact, 'The address opens its screen, and a control of that screen does its work on it');
    }
}
ksort($passed);
file_put_contents("$root/results/by-controls.jsonl", implode('', array_map(static fn (array $row): string => json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n", $passed)));
echo count($facts) . ' accepted facts, ' . count($passed) . ' addresses and screens proven by them, ' . count(array_diff_key($passed, $proven)) . " of them not proven before\n";
