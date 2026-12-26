<?php

/*
 * Writes docs/theme-v2/FEATURE_PRESERVATION.md from the committed baseline:
 *
 *     php tests/Support/write-feature-preservation.php
 *
 * With `baseline` it first reads the baseline anew from the tree in hand. That is only right after `main` itself moved, in a commit of
 * its own that says from which commit: a baseline read after a control was lost says that it never existed.
 */

use Tests\Support\FeaturePreservation;
use Tests\Support\PageInventory;
use Tests\Support\RouteInventory;

require __DIR__ . '/../../vendor/autoload.php';

foreach (simplexml_load_file(__DIR__ . '/../../phpunit.xml')->php->server as $setting) {
    $_SERVER[(string) $setting['name']] = $_ENV[(string) $setting['name']] = (string) $setting['value'];
}

(new class {
    use Tests\CreatesApplication;
})->createApplication();

if (in_array('baseline', $argv, true)) {
    file_put_contents(base_path(FeaturePreservation::PAGES), FeaturePreservation::encode(PageInventory::of(base_path())));
    file_put_contents(base_path(FeaturePreservation::ROUTES), implode("\n", RouteInventory::lines()) . "\n");
}

file_put_contents(base_path(FeaturePreservation::MATRIX), FeaturePreservation::matrix(FeaturePreservation::pagesBefore()));
