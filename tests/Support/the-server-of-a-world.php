<?php

/**
 * What answers for a served world: the platform's own `server.php`, over an SQLite that knows the date functions MySQL has, which the first page of a shop
 * asks for. Started by `scripts/ci/serve-a-world.sh` and by nothing else.
 */

use Illuminate\Database\Connection;
use Illuminate\Database\SQLiteConnection;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;

require_once __DIR__ . '/../../vendor/autoload.php';

Connection::resolverFor('sqlite', static fn (PDO|Closure $pdo, string $database, string $prefix, array $config): SQLiteConnection => new SQLiteConnection(
    static function () use ($pdo): PDO {
        $opened = $pdo instanceof Closure ? $pdo() : $pdo;
        TeachesSqliteTheDateFunctionsOfMysql::teachTheDateFunctionsOfMysqlTo($opened);

        return $opened;
    },
    $database,
    $prefix,
    $config,
));

return require __DIR__ . '/../../server.php';
