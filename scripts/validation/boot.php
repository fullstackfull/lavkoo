<?php

/*
 * What every tool of scripts/validation starts with: the application as the test suite boots it (no database but SQLite in memory), and
 * the classes beside this file. Nothing here reads or writes a shop.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $file = __DIR__ . '/src/' . str_replace(['Lavkoo\\Validation\\', '\\'], ['', '/'], $class) . '.php';
    if (str_starts_with($class, 'Lavkoo\\Validation\\') && is_file($file)) {
        require $file;
    }
});

return static function (): void {
    if (function_exists('app') && app()->bound('config')) {
        return;
    }
    foreach (simplexml_load_file(__DIR__ . '/../../phpunit.xml')->php->server as $setting) {
        $_SERVER[(string) $setting['name']] = $_ENV[(string) $setting['name']] = (string) $setting['value'];
        putenv((string) $setting['name'] . '=' . $setting['value']);
    }
    (new class {
        use Tests\CreatesApplication;
    })->createApplication();
};
