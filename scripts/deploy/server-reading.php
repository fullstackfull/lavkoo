#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What a server runs, read and written down BEFORE anything on it is changed: the commit of its code, the database engine with its
 * version and SQL mode, the environment and mode of the application, and the PHP version. It changes nothing, and it writes one file,
 * which holds no password, no key, no host name and no row. `deploy.php apply --yes` asks for that file and keeps it with its backup.
 *
 *   php server-reading.php --app=/path/to/app --out=/dir/outside/the/app/reading.json [--deployments=/dir/of/the/deploy/backups] [--commit=REV]
 *
 * The commit is the `head` of the last package deploy.php applied and did not roll back, found under --deployments (the directory that
 * holds one directory per deployment; the default is the one deploy.php uses). Before the first deployment there is none: give
 * --commit, and the reading says that a person stated it. The PHP version is that of the command line; the web server's may differ.
 */

$options = getopt('', ['app:', 'out:', 'deployments:', 'commit:']);
$app = realpath((string) ($options['app'] ?? ''));
$out = (string) ($options['out'] ?? '');

if ($app === false || !is_file("{$app}/artisan") || !is_file("{$app}/.env") || $out === '' || file_exists($out)) {
    stop('need --app=<the application directory, with artisan and .env> and --out=<a file that does not exist yet>.', 2);
}
$directory = realpath(dirname($out));
if ($directory === false || str_starts_with($directory . '/', $app . '/')) {
    stop('--out must be in an existing directory outside the application, which may be served to the web.', 2);
}
if (isset($options['commit']) && preg_match('/^[0-9a-f]{7,40}$/', (string) $options['commit']) !== 1) {
    stop('--commit is a commit of the repository: 7 to 40 hexadecimal digits.', 2);
}

$earlier = dirname($app) . '/pharmacy-deploy-backups';
$kept = is_dir($earlier) ? $earlier : dirname($app) . '/shop-deploy-backups';
[$commit, $source] = commitOf($app, (string) ($options['deployments'] ?? $kept), $options['commit'] ?? null);

try {
    $database = databaseOf($app);
} catch (RuntimeException $unread) {
    stop($unread->getMessage(), 1);
}

$reading = ['format' => 1, 'read_at' => gmdate('c'), 'app' => $app, 'commit' => $commit, 'commit_from' => $source]
    + $database
    + applicationOf($app)
    + ['php' => PHP_VERSION];

$handle = fopen($out, 'xb');
if ($handle === false) {
    stop("could not create {$out}.", 2);
}
chmod($out, 0600);
fwrite($handle, json_encode($reading, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
fclose($handle);

foreach (array_diff_key($reading, ['format' => true]) as $name => $value) {
    echo "{$name}: {$value}\n";
}
echo "Written to {$out}\n";

/** @return array{0: string, 1: string} the commit, and where it is known from */
function commitOf(string $app, string $deployments, ?string $stated): array
{
    $last = null;
    foreach (glob(addcslashes(rtrim($deployments, '/'), '*?[\\') . '/*/applied.json') ?: [] as $file) {
        $applied = json_decode((string) @file_get_contents($file), true);
        if (!is_array($applied) || ($applied['app'] ?? null) !== $app || isset($applied['rolled_back_at'])) {
            continue;
        }
        if (($applied['complete'] ?? false) !== true) {
            stop("the deployment recorded in {$file} did not finish and was not rolled back, so no commit names what this server runs. Take it back first.", 1);
        }
        if ($last === null || [$applied['applied_at'] ?? '', $file] > [$last['applied_at'], $last['file']]) {
            $last = ['applied_at' => $applied['applied_at'] ?? '', 'file' => $file];
        }
    }
    if ($last === null) {
        return $stated === null
            ? stop('no finished deployment of this application was found, so this script cannot tell which commit it runs. Name the directory with --deployments, or the commit with --commit.', 1)
            : [$stated, 'stated by the person who ran this script'];
    }

    $head = json_decode((string) @file_get_contents(dirname($last['file']) . '/MANIFEST.json'), true)['head'] ?? null;
    if (!is_string($head)) {
        stop('the last deployment, ' . dirname($last['file']) . ', keeps no readable MANIFEST.json.', 1);
    }
    if ($stated !== null && !str_starts_with($head, $stated)) {
        stop("--commit says {$stated} and the last deployment installed {$head}. One of them is wrong.", 1);
    }

    return [$head, dirname($last['file']) . '/MANIFEST.json'];
}

/** @return array{engine: string, engine_version: string, sql_mode: string} */
function databaseOf(string $app): array
{
    $defaults = sys_get_temp_dir() . '/server-reading-' . bin2hex(random_bytes(8)) . '.cnf';
    try {
        execute([PHP_BINARY, __DIR__ . '/mysql-defaults.php', "--app={$app}", "--out={$defaults}"], 'the database settings could not be read');
        $line = execute(['mysql', "--defaults-extra-file={$defaults}", '-N', '-B', '-e', 'SELECT VERSION(), @@version_comment, @@GLOBAL.sql_mode'], 'the database did not answer');
    } finally {
        @unlink($defaults);
    }
    $answer = explode("\t", trim($line, "\n"));
    if (count($answer) !== 3 || $answer[0] === '') {
        stop('the database answered something this script cannot read.', 1);
    }

    return [
        'engine' => stripos($answer[0] . $answer[1], 'mariadb') === false ? 'MySQL' : 'MariaDB',
        'engine_version' => $answer[0],
        'sql_mode' => $answer[2],
    ];
}

/**
 * The environment and the mode the application is in: from its cached configuration when it has one, because that is what it runs with
 * and .env is then not read at all; else from .env, with the defaults of config/app.php.
 *
 * @return array{app_env: string, app_mode: string, configuration_from: string}
 */
function applicationOf(string $app): array
{
    $cache = "{$app}/bootstrap/cache/config.php";
    if (is_file($cache)) {
        $cached = (static fn (string $file): mixed => include $file)($cache);
        if (!is_array($cached) || !is_string($cached['app']['env'] ?? null) || !is_string($cached['app']['mode'] ?? null)) {
            stop('bootstrap/cache/config.php names no environment and mode this script can read.', 1);
        }

        return ['app_env' => $cached['app']['env'], 'app_mode' => $cached['app']['mode'], 'configuration_from' => 'bootstrap/cache/config.php'];
    }

    $env = (string) file_get_contents("{$app}/.env");

    return ['app_env' => valueIn($env, 'APP_ENV') ?? 'production', 'app_mode' => valueIn($env, 'APP_MODE') ?? 'live', 'configuration_from' => '.env'];
}

function valueIn(string $env, string $name): ?string
{
    return preg_match_all('/^\s*(?:export\s+)?' . $name . '\s*=\s*["\']?([A-Za-z0-9_.-]*)/m', $env, $matches) > 0 ? end($matches[1]) : null;
}

/** Throws where it fails, and never exits: the caller still has the file with the password to remove. @param list<string> $command */
function execute(array $command, string $otherwise): string
{
    $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    $output = is_resource($process) ? (string) stream_get_contents($pipes[1]) : '';
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException($otherwise . '.');
    }

    return $output;
}

function stop(string $why, int $status): never
{
    fwrite(STDERR, "server-reading: {$why}\n");
    exit($status);
}
