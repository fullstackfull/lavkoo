<?php

/*
 * Shows that a setting is heard: a page of a test world is asked for twice, with two values of one setting, and has to answer differently.
 *
 *   php scripts/validation/two-values.php <answers.jsonl> [<setting> ...]
 *
 * The cases stand in two-values.json: the setting (`table` where it is not business_settings), the page and who asks for it, the two
 * values, what else has to be set for both (`with`; `no_theme`: no theme is published), and either what each value `shows` (null: nothing of its own) or what is to be
 * `read` out of the answer (a pattern) and compared. The row is put back as it was after each case. KEEP_ANSWERS names
 * a folder to keep the two answers in. It writes to a test world only: the database has to be the one the environment declares as
 * LAVKOO_TEST_WORLD.
 */

use App\Models\Admin;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

[, $answers] = $argv + [1 => ''];
$only = array_slice($argv, 2);
$database = (string) getenv('DB_DATABASE');
if ($answers === '' || !preg_match('/^lavkoo_[a-z0-9_]+$/', $database) || getenv('LAVKOO_TEST_WORLD') !== $database) {
    exit("usage: php scripts/validation/two-values.php <answers.jsonl> [<setting> ...], in the environment of a test world\n");
}
chdir(__DIR__ . '/../..');
require 'vendor/autoload.php';

$connect = static fn (): PDO => new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ";dbname=$database;charset=utf8mb4", getenv('DB_USERNAME'), getenv('DB_PASSWORD'));

/** Writes a setting, or takes it away, and tells what stood there. */
$write = static function (string $table, string $setting, mixed $value) use ($connect): mixed {
    [$column, $db] = [$table === 'business_settings' ? 'type' : 'key', $connect()];
    $row = $db->prepare("select value from $table where `$column` = ?");
    $row->execute([$setting]);
    $before = $row->fetchColumn();
    if ($value === false) {
        $db->prepare("delete from $table where `$column` = ?")->execute([$setting]);
    } elseif ($before === false) {
        $db->prepare("insert into $table (`$column`, value, created_at, updated_at) values (?, ?, now(), now())")->execute([$setting, $value]);
    } else {
        $db->prepare("update $table set value = ? where `$column` = ?")->execute([$value, $setting]);
    }

    return $before;
};

$ask = static function (string $actor, string $address): array {
    [$here, $there] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    if (pcntl_fork() === 0) {
        fclose($here);
        $_SERVER['REQUEST_URI'] = $address;
        $app = require 'bootstrap/app.php';
        if (getenv('WORLD_STORAGE')) {
            $app->useStoragePath(getenv('WORLD_STORAGE'));
        }
        $app->booted(static function () use ($actor): void {
            match ($actor) {
                'admin' => auth('admin')->setUser(Admin::find(1)),
                'vendor' => auth('seller')->setUser(Seller::find(1)),
                'customer' => auth('customer')->setUser(User::find(1)),
                default => null,
            };
        });
        $answer = $app->make(Kernel::class)->handle(Request::create(uri: $address, server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => '127.0.0.1:8420', 'SERVER_PORT' => 8420, 'HTTP_USER_AGENT' => 'Mozilla/5.0 two-values'] + (str_starts_with($address, '/api/') ? ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_STOREFRONT' => 'SA'] : [])));
        fwrite($there, serialize([$answer->getStatusCode(), str_replace('\/', '/', (string) $answer->getContent()), $answer->exception?->getMessage()]));
        fclose($there);
        posix_kill(posix_getpid(), SIGKILL);
    }
    fclose($there);
    $said = stream_get_contents($here);
    pcntl_wait($status);

    return @unserialize($said) ?: [0, '', 'no answer'];
};

$heard = $deaf = 0;
$out = fopen($answers, 'a');
foreach (json_decode((string) file_get_contents(__DIR__ . '/two-values.json'), true, flags: JSON_THROW_ON_ERROR) as $case) {
    if ($only !== [] && !in_array($case['setting'], $only, true)) {
        continue;
    }
    $table = $case['table'] ?? 'business_settings';
    $before = [];
    $text = static fn (mixed $value): string|false => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : ($value === null ? false : (string) $value);
    $worn = empty($case['no_theme']) ? [] : $connect()->query('select id from themes where is_active = 1')->fetchAll(PDO::FETCH_COLUMN);
    try {
        if ($worn !== []) {
            $connect()->exec('update themes set is_active = 0');
        }
        foreach ($case['with'] ?? [] as $setting => $value) {
            $before[] = ['business_settings', $setting, $write('business_settings', $setting, $text($value))];
        }
        $was = $write($table, $case['setting'], $text($case['values'][0]));
        $before[] = [$table, $case['setting'], $was];
        $first = $ask(...$case['page']);
        $write($table, $case['setting'], $text($case['values'][1]));
        $second = $ask(...$case['page']);
    } finally {
        foreach (array_reverse($before) as [$ofTable, $setting, $value]) {
            $write($ofTable, $setting, $value);
        }
        if ($worn !== []) {
            $connect()->exec('update themes set is_active = 1 where id in (' . implode(',', array_map(intval(...), $worn)) . ')');
        }
    }
    if (getenv('KEEP_ANSWERS')) {
        file_put_contents(getenv('KEEP_ANSWERS') . "/{$case['setting']}.1", $first[1]);
        file_put_contents(getenv('KEEP_ANSWERS') . "/{$case['setting']}.2", $second[1]);
    }
    $faults = array_keys(array_filter(['the first answer failed: ' . $first[0] . ' ' . $first[2] => $first[0] !== 200, 'the second answer failed: ' . $second[0] . ' ' . $second[2] => $second[0] !== 200]));
    if (isset($case['read'])) {
        $read = static function (string $answer) use ($case): string {
            preg_match_all($case['read'], $answer, $found);

            return implode(' | ', array_slice(array_map('trim', $found[1]), 0, 8));
        };
        [$one, $two] = [$read($first[1]), $read($second[1])];
        if ($one === $two || ($one === '' && $two === '')) {
            $faults[] = 'both answers read the same';
        }
    } else {
        [$one, $two] = array_map(static fn (?string $shown): string => $shown ?? 'nothing of it', $case['shows']);
        foreach ([[0, $first[1], $second[1]], [1, $second[1], $first[1]]] as [$which, $own, $other]) {
            if ($case['shows'][$which] !== null && (!str_contains($own, $case['shows'][$which]) || str_contains($other, $case['shows'][$which]))) {
                $faults[] = 'value ' . ($which + 1) . ': "' . $case['shows'][$which] . '" is ' . (str_contains($own, $case['shows'][$which]) ? 'shown under both values' : 'not shown');
            }
        }
    }
    $faults === [] ? $heard++ : $deaf++;
    fwrite($out, json_encode(['setting' => $case['setting'], 'page' => $case['page'], 'heard' => $faults === [], 'first' => $one, 'second' => $two, 'faults' => $faults], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
    echo ($faults === [] ? 'heard   ' : 'NOT     ') . $case['setting'] . ($faults === [] ? '' : ': ' . mb_substr(implode('; ', $faults), 0, 300)) . "\n";
}
echo "$heard heard, $deaf not\n";
exit($deaf === 0 ? 0 : 1);
