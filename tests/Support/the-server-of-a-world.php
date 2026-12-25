<?php

/**
 * What answers for a served world: the platform's own `server.php`, over an SQLite that knows the date and string functions MySQL has, which the first page of a
 * shop and its search ask for. Started by `scripts/ci/serve-a-world.sh` and by nothing else.
 */

use Illuminate\Database\Connection;
use Illuminate\Database\SQLiteConnection;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;

require_once __DIR__ . '/../../vendor/autoload.php';

Connection::resolverFor('sqlite', static fn (PDO|Closure $pdo, string $database, string $prefix, array $config): SQLiteConnection => new SQLiteConnection(
    static function () use ($pdo): PDO {
        $opened = $pdo instanceof Closure ? $pdo() : $pdo;
        TeachesSqliteTheDateFunctionsOfMysql::teachTheDateFunctionsOfMysqlTo($opened);
        TeachesSqliteTheStringFunctionsOfMysql::teachTheStringFunctionsOfMysqlTo($opened);

        return $opened;
    },
    $database,
    $prefix,
    $config,
));

// The uploads of a world stand in its own folder, where a real installation has a link to them under `public`.
$asked = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$uploads = realpath(getenv('LARAVEL_STORAGE_PATH') . '/app/public');
$upload = preg_match('#^/storage/(?:app/public/)?(.+)$#', $asked, $named) === 1 && $uploads !== false ? realpath($uploads . '/' . $named[1]) : false;
if ($upload !== false && is_file($upload) && str_starts_with($upload, $uploads . '/')) {
    header('Content-Type: ' . mime_content_type($upload));
    header('Cache-Control: public, max-age=3600');
    readfile($upload);

    return true;
}

return require __DIR__ . '/../../server.php';
