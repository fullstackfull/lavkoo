<?php

/*
 * Writes on every control of the templates which function of the inventory it is (`data-feature`), so that a browser can tell what it presses.
 *
 *   php scripts/validation/mark.php <the copy of the code a test world runs>
 *
 * It changes the templates of the folder it is given, and refuses one that is under version control. The copy also learns to say in the headers
 * of every answer what the request wrote and which records it showed (`world/ShowsWhatItDid.php`), which `press.js` reads.
 */

use Lavkoo\Validation\Readers\Pages;
use Lavkoo\Validation\Tree;

(require __DIR__ . '/boot.php')();

$release = rtrim((string) ($argv[1] ?? ''), '/');
if (!is_file("$release/artisan") || file_exists("$release/.git")) {
    fwrite(STDERR, "mark.php <the copy of the code a test world runs>\n");
    exit(2);
}
$controls = 0;
foreach ((new Pages(new Tree(dirname(__DIR__, 2))))->marked() as $file => $text) {
    file_put_contents("$release/$file", $text);
    $controls += substr_count($text, ' data-feature="');
}
copy(__DIR__ . '/world/ShowsWhatItDid.php', "$release/app/Providers/ShowsWhatItDid.php");
$providers = file_get_contents("$release/bootstrap/providers.php");
if (!str_contains($providers, 'ShowsWhatItDid')) {
    file_put_contents("$release/bootstrap/providers.php", str_replace("return [\n", "return [\n    App\\Providers\\ShowsWhatItDid::class,\n", $providers));
}
echo "$controls controls marked\n";
