<?php

/*
 * Writes one result, or one defect, from a shell.
 *
 *   php scripts/validation/record.php <area> '{"features":["route:GET admin/products/list/{type}"],"scenario":"…","market":"SA","status":"PASSED","actual":"…","evidence":"…"}'
 *   php scripts/validation/record.php defect '{"id":"DEF-ADMIN-07","class":"P2","title":"…","reproduced":"…","cause":"file:line …","markets":["SA"],"surfaces":["admin"]}'
 *
 * The fields are described in docs/final-validation/RESULTS.md.
 */

use Lavkoo\Validation\Results;

require __DIR__ . '/boot.php';

[, $area, $line] = $argv + [1 => '', 2 => ''];
$written = json_decode($line, true);
if ($area === '' || !is_array($written)) {
    fwrite(STDERR, "record.php <area|defect> '<json>'\n");
    exit(2);
}
$results = new Results(dirname(__DIR__, 2));
$area === 'defect' ? $results->defect($written) : $results->add($area, $written);
