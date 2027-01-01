<?php

/*
 * The simulator of the tests behind a real address, for `lab.sh compare`: `php -S 127.0.0.1:8899 simulator.php`. Its state lies in the folder ODOO_LAB_SIMULATOR between
 * calls. It starts on the day the answers of the real servers were recorded.
 */

use Tests\Support\Odoo\FakeOdooLab;
use Tests\Support\Odoo\FakeOdooLostAnswer;
use Tests\Support\Odoo\FakeOdooServer;

require __DIR__ . '/../../vendor/autoload.php';

set_error_handler(static fn (int $level, string $message, string $file, int $line): never => throw new ErrorException($message, 0, $level, $file, $line));

$home = (string) getenv('ODOO_LAB_SIMULATOR');
$release = (string) getenv('ODOO_LAB_RELEASE');
$lock = fopen("{$home}/lock", 'c');
flock($lock, LOCK_EX);
if (is_file("{$home}/state")) {
    [$records, $where, $started] = unserialize((string) file_get_contents("{$home}/state"));
    $server = (new FakeOdooServer($release, $records))->knows($where);
} else {
    $server = FakeOdooLab::server($release);
    $where = array_diff_key($server->where(), ['release' => 1, 'base_url' => 1, 'database' => 1]);
    $started = microtime(true);
    file_put_contents("{$home}/keys.json", json_encode($where, JSON_THROW_ON_ERROR));
}
// The day the page was recorded: numbers of documents and the month of a late bill go by it.
$today = (string) (getenv('ODOO_LAB_TODAY') ?: '2026-12-31');
$elapsed = (int) ((microtime(true) - $started) * 1_000_000);
$server->clock(static fn (): DateTimeImmutable => (new DateTimeImmutable($today . ' 10:00:00.300000', new DateTimeZone('UTC')))->modify("+{$elapsed} microseconds"));
try {
    $answer = $server->answer($_SERVER['REQUEST_METHOD'], (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), getallheaders(), (string) file_get_contents('php://input'));
    http_response_code($answer->status);
    header("Content-Type: {$answer->type}");
    echo $answer->body;
} catch (FakeOdooLostAnswer) {
    http_response_code(504);
} catch (Throwable $unknown) {
    http_response_code(599);
    echo json_encode(['name' => $unknown::class, 'message' => "{$unknown->getMessage()} at " . basename($unknown->getFile()) . ":{$unknown->getLine()}"]);
}
file_put_contents("{$home}/state", serialize([$server->records, $where, $started]));
