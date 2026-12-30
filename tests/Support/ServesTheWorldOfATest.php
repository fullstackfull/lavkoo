<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\After;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Gives the world a test has built to a real server on this machine, so that an app talks to the platform and not to answers written by hand.
 *
 * The world is built in memory as every test builds it, and is copied from there into a file of its own folder: no other database is ever opened. The server
 * answers on 127.0.0.1 alone, and what it is told -- the switches an operator would turn on -- is written into the folder beside the database, so that
 * `scripts/ci/serve-a-world.sh` can start the same one for the apps' tests. The folder also takes the server's caches, sessions, logs and uploads.
 */
trait ServesTheWorldOfATest
{
    /** Set by the script that serves a world for the apps: the empty folder to leave the world in. Unset, a test uses one of its own and deletes it. */
    public const FOLDER = 'SERVED_WORLD_FOLDER';

    private ?Process $server = null;

    private ?string $folderOfItsOwn = null;

    /** Asked before the world is built: on a database server its tables would stay behind for the tests that follow. */
    protected function onlyWhereAWorldCanBeServed(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('A world is served from the file SQLite writes; on a database server the same questions are asked by the tests of each route.');
        }
    }

    /** @param array<string, string> $switches the environment an operator would give this installation */
    protected function keepThisWorld(array $switches): string
    {
        $connection = DB::connection();
        if ($connection->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Only a world built in memory is copied and served.');
        }

        $folder = (string) (getenv(self::FOLDER) ?: ($this->folderOfItsOwn = sys_get_temp_dir() . '/served-world-' . bin2hex(random_bytes(6))));
        foreach (['', '/storage/app/public', '/storage/framework/cache/data', '/storage/framework/sessions', '/storage/framework/views', '/storage/logs'] as $part) {
            is_dir($folder . $part) || mkdir($folder . $part, 0700, true);
        }

        $connection->statement('VACUUM INTO ?', [$folder . '/world.sqlite']);
        file_put_contents($folder . '/server.env', implode('', array_map(
            static fn (string $name, string $value): string => $name . '=' . $value . "\n",
            array_keys($this->environmentOf($folder, $switches)),
            $this->environmentOf($folder, $switches),
        )));

        return $folder;
    }

    /** Starts the server the script starts and answers its address once it answers. */
    protected function serveTheWorldIn(string $folder): string
    {
        $port = $this->aFreePort();
        $this->server = new Process(['bash', base_path('scripts/ci/serve-a-world.sh'), $folder, (string) $port], base_path());
        $this->server->setTimeout(null);
        $this->server->start();

        $deadline = microtime(true) + 30;
        while (microtime(true) < $deadline && $this->server->isRunning()) {
            if (($socket = @fsockopen('127.0.0.1', $port, $code, $message, 0.2)) !== false) {
                fclose($socket);

                return "http://127.0.0.1:{$port}";
            }
            usleep(100_000);
        }

        throw new RuntimeException('The world was not served: ' . $this->server->getErrorOutput() . $this->server->getOutput());
    }

    /**
     * One request to the served world, as an app sends it.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>|null  $body
     * @return array{status: int, body: mixed}
     */
    protected function askTheServedWorld(string $address, array $headers = [], ?array $body = null): array
    {
        $request = curl_init($address);
        curl_setopt_array($request, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => array_map(static fn (string $name, string $value): string => "{$name}: {$value}", array_keys($headers), $headers)
                + [99 => 'Accept: application/json', 100 => 'Content-Type: application/json'],
        ] + ($body === null ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body)]));
        $answer = curl_exec($request);
        if ($answer === false) {
            throw new RuntimeException('The served world gave no answer to ' . $address . ': ' . curl_error($request) . "\n" . $this->server?->getErrorOutput());
        }
        $status = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        curl_close($request);

        return ['status' => $status, 'body' => json_decode($answer, true) ?? $answer];
    }

    #[After]
    protected function stopServingTheWorld(): void
    {
        $this->server?->stop(5, SIGTERM);
        $this->server = null;

        if ($this->folderOfItsOwn !== null && is_dir($this->folderOfItsOwn)) {
            (new Process(['rm', '-rf', '--', $this->folderOfItsOwn]))->run();
            $this->folderOfItsOwn = null;
        }
    }

    /**
     * @param  array<string, string>  $switches
     * @return array<string, string>
     */
    private function environmentOf(string $folder, array $switches): array
    {
        return $switches + [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => (string) config('app.key'), 'APP_MODE' => 'live',
            // The country the world was built in: a shop of another country would serve it as its own, where neither the markets nor the pages of it exist.
            'STORE_HOME_COUNTRY' => (string) config('home.country'),
            // The same for the rules of its money, which phpunit.xml empties for the tests: a shop whose own rules are on would read tables this world does not have.
            'STORE_MONEY_RULES' => implode(',', (array) config('home.money_rules')),
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $folder . '/world.sqlite', 'LARAVEL_STORAGE_PATH' => $folder . '/storage',
            'CACHE_DRIVER' => 'file', 'CACHE_LIMITER_DRIVER' => 'file', 'SESSION_DRIVER' => 'file', 'QUEUE_CONNECTION' => 'sync', 'MAIL_DRIVER' => 'array',
            'LOG_CHANNEL' => 'single',
        ];
    }

    protected function aFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }
}
