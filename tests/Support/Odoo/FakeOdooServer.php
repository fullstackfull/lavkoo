<?php

namespace Tests\Support\Odoo;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;

/**
 * An Odoo that stands in for the real one in tests: it keeps what it is told, does what 17.0, 18.0 or 19.0 was seen to do with it, and answers over HTTP as JSON-2 and XML-RPC do.
 *
 *     $odoo = FakeOdooServer::lab('19.0')->listen('https://books.example.test');
 *     $odoo->where()['products']['lipstick_variants'][0];   // ids by name, as `lab.sh where` gives them for the real one
 *     $odoo->loseTheAnswer('sale.order.create');             // the order is there, and the caller never hears of it
 *     $odoo->rows('sale.order', ['client_order_ref' => 'S-1']);
 *
 * Where the real one does more than is built here, `FakeOdooDoesNotKnow` is thrown, and the test stops with the name of what is missing. Nothing is made up in silence.
 * How near it is to the real one: docs/odoo/lab/simulator.md.
 */
final class FakeOdooServer
{
    /** Models that exist and that the integration user may not touch, whatever is asked of them. */
    private const CLOSED = ['ir.config_parameter' => 'System Parameter', 'ir.cron' => 'Scheduled Actions', 'ir.model' => 'Models', 'ir.model.data' => 'Model Data', 'ir.rule' => 'Record Rule'];

    public readonly FakeOdooRecords $records;

    /** @var list<FakeOdooCall> every call that reached the methods, refused ones among them */
    public array $calls = [];

    /** @var array<string, string> key => login */
    private array $keys = [];

    /** @var array<string, string> what a connection calls itself => the user of the lab it is */
    private array $logins = [];

    /** @var list<array{on: string, times: int, do: Closure, before: bool}> */
    private array $orders = [];

    /** @var array<string, mixed> */
    private array $where = [];

    private ?Closure $clock = null;

    private ?string $lastSecond = null;

    /** More records than this are never given at once, whatever was asked. */
    public ?int $pageAtMost = null;

    public string $database;

    public string $host = 'https://books.example.test';

    public function __construct(public readonly string $release, ?FakeOdooRecords $records = null)
    {
        $this->records = $records ?? new FakeOdooRecords($release);
        $this->database = 'lab' . (int) $release;
    }

    /** The invented companies, goods and people of `scripts/odoo-lab/seed.py`. */
    public static function lab(string $release = '19.0'): self
    {
        return FakeOdooLab::server($release);
    }

    /** @return array<string, mixed> */
    public function where(): array
    {
        return ['release' => $this->release, 'base_url' => $this->host, 'database' => $this->database, ...$this->where];
    }

    public function key(string $login = 'shop'): string
    {
        return array_search($login, $this->keys, true) ?: throw new FakeOdooDoesNotKnow("Nobody called {$login} has a key.");
    }

    /** @param array<string, mixed> $where */
    public function knows(array $where): self
    {
        $this->where = $where;
        foreach ($where['users'] ?? [] as $user) {
            $this->keys[$user['key']] = $user['login'];
        }

        return $this;
    }

    /** Answers at the address of this connection, in its database, to its login and key, as the user `$as` of the lab. */
    public function serve(SalesChannelAccount $account, string $as = 'shop'): self
    {
        $store = app(ChannelCredentialStore::class);
        $this->keys[(string) $store->get($account)->secret('api_key')] = $as;
        $this->logins[(string) $account->setting('login')] = $as;
        if ($store->get($account)->secret('transport') === OdooTransport::XmlRpc->value) {
            $store->putRuntime($account, 'uid', (string) $this->userOf($as));
        }

        return $this->listen((string) $account->setting('base_url'), (string) $account->setting('database'));
    }

    /** Answers every call of Laravel's HTTP client to this address. Several may listen, each at its own. */
    public function listen(?string $host = null, ?string $database = null): self
    {
        $this->host = rtrim($host ?? $this->host, '/');
        $this->database = $database ?? $this->database;
        foreach ($this->records->ids('res.company') as $company) {
            // When a company was made is how one database is told from another where its own number may not be read.
            $this->records->set('res.company', $company, ['create_date' => gmdate('Y-m-d H:i:s', 1_500_000_000 + crc32("{$this->host} {$this->database}") % 250_000_000 + $company)]);
        }
        Http::fake(function (Request $request) {
            if (!str_starts_with($request->url(), $this->host . '/')) {
                return null;
            }
            try {
                $answer = $this->answer($request->method(), (string) parse_url($request->url(), PHP_URL_PATH), array_map(static fn (array $values): string => implode(', ', $values), $request->headers()), $request->body());
            } catch (FakeOdooLostAnswer $lost) {
                return Create::rejectionFor(new ConnectionException($lost->getMessage()));
            }

            return Http::response($answer->body, $answer->status, ['Content-Type' => $answer->type]);
        });

        return $this;
    }

    // ---- what goes wrong, to order ---------------------------------------------------------------------------------
    //
    // `$on` is `model.method`, `*.method`, `model.*` or `*`. An order holds for as many calls as it says and is then gone.

    /** The work is done and kept, and the caller hears nothing. */
    public function loseTheAnswer(string $on = '*', int $times = 1): self
    {
        return $this->order($on, $times, false, static fn () => throw new FakeOdooLostAnswer('cURL error 28: Operation timed out after 30000 milliseconds with 0 bytes received'));
    }

    /** The call never arrives. */
    public function loseTheCall(string $on = '*', int $times = 1): self
    {
        return $this->order($on, $times, true, static fn () => throw new FakeOdooLostAnswer('cURL error 7: Failed to connect: Connection refused'));
    }

    /** Something in front of Odoo answers, before Odoo saw the call or after it did the work. */
    public function breakWith(int $status = 502, string $on = '*', int $times = 1, bool $afterTheWork = false): self
    {
        return $this->order($on, $times, !$afterTheWork, static fn (): FakeOdooAnswer => FakeOdooAnswer::page($status, [500 => 'Internal Server Error', 502 => 'Bad Gateway', 503 => 'Service Unavailable', 504 => 'Gateway Timeout'][$status] ?? 'Error', 'The server could not complete the request.'));
    }

    public function tooManyCalls(string $on = '*', int $times = 1): self
    {
        return $this->order($on, $times, true, static fn (): FakeOdooAnswer => FakeOdooAnswer::page(429, 'Too Many Requests', 'This user has exceeded an allotted request count. Try again later.'));
    }

    /** The answer begins and stops in the middle, with status 200. */
    public function cutTheAnswer(string $on = '*', int $times = 1): self
    {
        return $this->order($on, $times, false, static fn (FakeOdooAnswer $answer): FakeOdooAnswer => new FakeOdooAnswer($answer->status, $answer->type, substr($answer->body, 0, intdiv(strlen($answer->body), 2))));
    }

    /** A well-formed answer with half of the records that were found: the page is short and nothing says so. */
    public function halfAPage(string $on = '*.search_read', int $times = 1): self
    {
        return $this->order($on, $times, false, static function (FakeOdooAnswer $answer, FakeOdooCall $call, mixed $value): FakeOdooAnswer {
            $half = is_array($value) ? array_slice($value, 0, intdiv(count($value), 2)) : $value;

            return $call->way === 'json2' ? FakeOdooAnswer::json($half) : FakeOdooAnswer::xml(FakeOdooXml::answer($half));
        });
    }

    /** Odoo itself refuses, with words of the test. */
    public function refuse(string $on, string $message, int $times = 1): self
    {
        return $this->order($on, $times, true, static fn () => throw FakeOdooRefusal::rule($message));
    }

    /** Somebody else does something in Odoo in the moment before (or after) this call. */
    public function meanwhile(string $on, Closure $work, int $times = 1, bool $afterTheWork = false): self
    {
        return $this->order($on, $times, !$afterTheWork, static function () use ($work): null {
            $work();

            return null;
        });
    }

    private function order(string $on, int $times, bool $isBefore, Closure $do): self
    {
        $this->orders[] = ['on' => $on, 'times' => $times, 'do' => $do, 'before' => $isBefore];

        return $this;
    }

    /** Orders nobody came for: a test that expected a fault to happen asks for an empty list. @return list<string> */
    public function ordersLeft(): array
    {
        return array_values(array_map(static fn (array $order): string => $order['on'], $this->orders));
    }

    /** @param string $letters of c, r, w, d */
    public function withdrawRight(string $model, string $letters = 'crwd', string $login = 'shop'): self
    {
        $this->records->rights[$login][$model] = str_replace(str_split($letters), '', $this->records->rights[$login][$model] ?? '');

        return $this;
    }

    public function giveRight(string $model, string $letters = 'crwd', string $login = 'shop'): self
    {
        $this->records->rights[$login][$model] = implode('', array_unique(str_split(($this->records->rights[$login][$model] ?? '') . $letters)));

        return $this;
    }

    public function withdrawKey(string $login = 'shop'): self
    {
        $this->keys = array_filter($this->keys, static fn (string $of): bool => $of !== $login);

        return $this;
    }

    /** The user is taken out of a company, and from then on naming it is refused. */
    public function withdrawCompany(int $company, string $login = 'shop'): self
    {
        $user = $this->userOf($login);
        $left = array_values(array_diff($this->records->value('res.users', $user, 'company_ids'), [$company]));
        $this->records->set('res.users', $user, ['company_ids' => $left, 'company_id' => in_array($this->records->value('res.users', $user, 'company_id'), $left, true) ? $this->records->value('res.users', $user, 'company_id') : ($left[0] ?? false)]);

        return $this;
    }

    /**
     * Two or more orders confirmed at the same moment: each sees the shelf as it was before the first. The real one then holds the last piece twice.
     *
     * @param list<int> $orders
     */
    public function confirmTogether(array $orders, string $login = 'shop'): void
    {
        $this->atTheSameMoment(function () use ($orders, $login): void {
            foreach ($orders as $order) {
                $this->as($login)->call('sale.order', 'action_confirm', [$order]);
            }
        });
    }

    /** Whatever holds goods in here sees the shelf as it was when the work began. */
    public function atTheSameMoment(Closure $work): void
    {
        $this->records->remove('fake.overlap', 1);
        $mark = $this->records->add('fake.overlap', []);
        if ($mark !== 1) {
            throw new FakeOdooDoesNotKnow('Two such moments in one test are not simulated.');
        }
        $work();
        $this->records->remove('fake.overlap', 1);
    }

    // ---- looking and doing from the test ---------------------------------------------------------------------------

    /** Acts in Odoo as a person of that login would, past HTTP and past the log of calls. */
    public function as(string $login, ?int $company = null): FakeOdooHand
    {
        return new FakeOdooHand($this, $login, $company);
    }

    /** What is kept, as it is kept: nothing is asked of rights. @param array<string, mixed>|callable(array<string, mixed>): bool $where @return list<array<string, mixed>> */
    public function rows(string $model, array|callable $where = []): array
    {
        return array_map(fn (int $id): array => $this->records->row($model, $id), $this->records->ids($model, $where));
    }

    /** One value, worked out where Odoo works it out. */
    public function value(string $model, int $id, string $field, ?int $company = null): mixed
    {
        return $this->records->get($this->records->rootEnv($company), $model, $id, $field);
    }

    /** @return list<FakeOdooCall> */
    public function writes(): array
    {
        return array_values(array_filter($this->calls, static fn (FakeOdooCall $call): bool => $call->isWrite()));
    }

    public function countCalls(string $on): int
    {
        return count(array_filter($this->calls, static fn (FakeOdooCall $call): bool => self::fits($on, $call)));
    }

    public function assertNothingWritten(string $message = ''): void
    {
        Assert::assertSame([], array_map(static fn (FakeOdooCall $call): string => $call->name(), $this->writes()), $message);
    }

    public function assertNobodyCalled(): void
    {
        Assert::assertSame([], array_map(static fn (FakeOdooCall $call): string => $call->name(), $this->calls));
    }

    /** The clock of Odoo. Without one of its own it goes by Laravel's, `travelTo` included. */
    public function clock(?Closure $clock): self
    {
        $this->clock = $clock;

        return $this;
    }

    public function tick(): void
    {
        $now = $this->clock === null ? CarbonImmutable::now('UTC') : ($this->clock)();
        $now = new DateTimeImmutable($now->format('Y-m-d H:i:s.u'));
        // A clock that a test has stopped still has one call after another.
        $this->records->now = $this->lastSecond === $now->format('U.u') ? $this->records->now->modify('+1 microsecond') : $now;
        $this->lastSecond = $now->format('U.u');
    }

    public function userOf(string $login): int
    {
        return $this->records->first('res.users', ['login' => $login]) ?? throw new FakeOdooDoesNotKnow("There is no user {$login}.");
    }

    // ---- the way in ------------------------------------------------------------------------------------------------

    /** @param array<string, string> $headers */
    public function answer(string $verb, string $path, array $headers, string $body): FakeOdooAnswer
    {
        $headers = array_change_key_case($headers);
        if ($path === '/web/version' && $verb === 'GET' && $this->records->shape->major() >= 19) {
            return FakeOdooAnswer::json(['version_info' => [(int) $this->release, 0, 0, 'final', 0, ''], 'version' => $this->release]);
        }
        if ($verb === 'POST' && $path === '/xmlrpc/2/common') {
            return $this->common($body);
        }
        if ($verb === 'POST' && $path === '/xmlrpc/2/object') {
            return $this->object($body);
        }
        if ($this->records->shape->major() >= 19 && preg_match('~^/json/2/([^/]+)/([^/]+)$~', $path, $named) === 1 && $verb === 'POST') {
            return $this->json2($named[1], $named[2], $headers, $body);
        }

        return FakeOdooAnswer::page(404, 'Not Found', 'The requested URL was not found on the server. If you entered the URL manually please check your spelling and try again.');
    }

    /** @param array<string, string> $headers */
    private function json2(string $model, string $method, array $headers, string $body): FakeOdooAnswer
    {
        if (isset($headers['x-odoo-database']) && $headers['x-odoo-database'] !== $this->database) {
            return FakeOdooAnswer::page(404, 'Not Found', 'No database is selected and the requested URL was not found in the server-wide controllers.');
        }
        if (!str_starts_with(strtolower($headers['content-type'] ?? ''), 'application/json')) {
            return FakeOdooAnswer::page(415, 'Unsupported Media Type', 'Request inferred type is compatible with \'http\' but is type=\'json2\'.');
        }
        try {
            $login = $this->whoHolds(preg_match('/^bearer\s+(.+)$/i', $headers['authorization'] ?? '', $found) === 1 ? trim($found[1]) : null);
            $given = json_decode($body === '' ? '{}' : $body, true);
            if (!is_array($given) || ($given !== [] && array_is_list($given))) {
                return FakeOdooAnswer::page(400, 'Bad Request', 'could not parse the body as JSON.');
            }

            return $this->carryOut(
                fn (): FakeOdooCall => $this->named($login, $model, $method, $given),
                static fn (mixed $value): FakeOdooAnswer => FakeOdooAnswer::json($value),
            );
        } catch (FakeOdooRefusal $no) {
            return FakeOdooAnswer::json(['name' => $no->name, 'message' => $no->getMessage(), 'arguments' => str_starts_with($no->name, 'werkzeug') ? [$no->getMessage(), $no->status] : [$no->getMessage()], 'context' => (object) [], 'debug' => "Traceback (most recent call last):\n{$no->name}: {$no->getMessage()}\n"], $no->status);
        }
    }

    private function whoHolds(?string $key): string
    {
        if ($key === null) {
            throw FakeOdooRefusal::key('User not authenticated, use an API Key with a Bearer Authorization header.');
        }

        return $this->keys[$key] ?? throw FakeOdooRefusal::key();
    }

    private function common(string $body): FakeOdooAnswer
    {
        [$method, $given] = FakeOdooXml::call($body);

        return FakeOdooAnswer::xml(match ($method) {
            'version' => FakeOdooXml::answer(['server_version' => $this->release, 'server_version_info' => [(int) $this->release, 0, 0, 'final', 0, ''], 'server_serie' => $this->release, 'protocol_version' => 1]),
            'authenticate', 'login' => match (true) {
                ($given[0] ?? null) !== $this->database => $this->noDatabase((string) ($given[0] ?? '')),
                ($this->keys[$given[2] ?? ''] ?? false) === ($this->logins[$given[1]] ?? $given[1]) => FakeOdooXml::answer($this->userOf($this->keys[$given[2]])),
                default => FakeOdooXml::answer(false),
            },
            default => FakeOdooXml::fault(1, "AttributeError: module 'odoo.service.common' has no attribute 'exp_{$method}'"),
        });
    }

    private function noDatabase(string $name): string
    {
        return FakeOdooXml::fault(1, "Traceback (most recent call last):\npsycopg2.OperationalError: connection to server on socket \"/var/run/postgresql/.s.PGSQL.5432\" failed: FATAL:  database \"{$name}\" does not exist\n");
    }

    private function object(string $body): FakeOdooAnswer
    {
        try {
            [$function, $given] = FakeOdooXml::call($body);
        } catch (InvalidArgumentException $unread) {
            return FakeOdooAnswer::xml(FakeOdooXml::fault(1, $unread->getMessage()));
        }
        if (!in_array($function, ['execute_kw', 'execute'], true)) {
            return FakeOdooAnswer::xml(FakeOdooXml::fault(1, "NameError: Method not available: {$function}"));
        }
        [$database, $user, $key, $model, $method] = array_slice($given, 0, 5);
        [$placed, $named] = $function === 'execute_kw' ? [$given[5] ?? [], $given[6] ?? []] : [array_slice($given, 5), []];
        if ($database !== $this->database) {
            return FakeOdooAnswer::xml($this->noDatabase((string) $database));
        }
        try {
            $login = $this->keys[$key] ?? null;
            if ($login === null || $this->userOf($login) !== $user) {
                throw FakeOdooRefusal::key('Access Denied');
            }
            $isOne = $method === 'create' && isset($placed[0]) && is_array($placed[0]) && !array_is_list($placed[0]);

            return $this->carryOut(
                fn (): FakeOdooCall => $this->placed($login, $model, $method, $placed, $named),
                static fn (mixed $value): FakeOdooAnswer => FakeOdooAnswer::xml(FakeOdooXml::answer($isOne && is_array($value) ? $value[0] : $value)),
            );
        } catch (FakeOdooRefusesNothing $nothing) {
            return FakeOdooAnswer::xml(FakeOdooXml::fault(1, "Traceback (most recent call last):\nTypeError: {$nothing->getMessage()}\n"));
        } catch (FakeOdooRefusal $no) {
            return FakeOdooAnswer::xml(FakeOdooXml::fault($no->faultCode, $this->inWordsOfXml($no, $model)));
        }
    }

    private function inWordsOfXml(FakeOdooRefusal $no, string $model): string
    {
        return match (true) {
            $no->name === 'werkzeug.exceptions.NotFound' && $no->faultCode === 2 => "Object {$model} doesn't exist",
            $no->name === 'werkzeug.exceptions.NotFound' => "Traceback (most recent call last):\nAttributeError: {$no->getMessage()}\n",
            $no->name === 'werkzeug.exceptions.UnprocessableEntity' => "Traceback (most recent call last):\nTypeError: {$no->getMessage()}\n",
            $no->faultCode === 1 => "Traceback (most recent call last):\n" . substr((string) strrchr($no->name, '.'), 1) . ": {$no->getMessage()}\n",
            default => $no->getMessage(),
        };
    }

    // ---- what was asked, by names ----------------------------------------------------------------------------------

    /** @param array<string, mixed> $given */
    private function named(string $login, string $model, string $method, array $given): FakeOdooCall
    {
        $known = $this->demandMethod($model, $method);
        $ids = $given['ids'] ?? [];
        $context = $given['context'] ?? [];
        unset($given['ids'], $given['context']);
        if (!$known['takesIds'] && $ids !== []) {
            throw FakeOdooRefusal::argument("cannot call {$model}.{$method} with ids");
        }
        $this->demandArguments($known['arguments'], $given, $method);

        return new FakeOdooCall('json2', $login, $model, $method, array_map('intval', array_values((array) $ids)), $given, (array) $context);
    }

    /** @param list<mixed> $placed @param array<string, mixed> $named */
    private function placed(string $login, string $model, string $method, array $placed, array $named): FakeOdooCall
    {
        $known = $this->demandMethod($model, $method);
        $context = $named['context'] ?? [];
        if ($method === 'create' && $placed === [] && $this->records->shape->major() < 19) {
            throw FakeOdooRefusal::ofPython('IndexError', 'tuple index out of range');
        }
        $ids = $known['takesIds'] ? ($placed !== [] ? array_shift($placed) : ($named['ids'] ?? [])) : [];
        unset($named['context'], $named['ids']);
        if (count($placed) > count($known['arguments'])) {
            throw FakeOdooRefusal::argument('too many positional arguments');
        }
        $given = array_combine(array_slice($known['arguments'], 0, count($placed)), $placed) + $named;
        $this->demandArguments($known['arguments'], $given, $method);

        return new FakeOdooCall('xmlrpc', $login, $model, $method, array_map('intval', array_values((array) ($ids ?: []))), $given, (array) $context);
    }

    /** @return array{takesIds: bool, arguments: list<string>} */
    private function demandMethod(string $model, string $method): array
    {
        $shape = $this->records->shape;
        if (!$shape->hasModel($model) && !isset(self::CLOSED[$model])) {
            throw FakeOdooRefusal::noModel($model);
        }
        if (str_starts_with($method, '_')) {
            throw FakeOdooRefusal::right("Private methods (such as '{$model}.{$method}') cannot be called remotely.");
        }

        return $shape->method($model, $method) ?? match ($method) {
            'create' => ['takesIds' => false, 'arguments' => ['vals_list']],
            'write' => ['takesIds' => true, 'arguments' => ['vals']],
            default => throw FakeOdooRefusal::noMethod($model, $method),
        };
    }

    /** @param list<string> $known @param array<string, mixed> $given */
    private function demandArguments(array $known, array $given, string $method): void
    {
        $needed = match ($method) {
            'search', 'search_count' => ['domain'],
            'create', 'write' => [$known[0]],
            'load' => ['fields', 'data'],
            'has_access', 'check_access_rights' => ['operation'],
            default => [],
        };
        foreach ($needed as $name) {
            if (!array_key_exists($name, $given)) {
                throw FakeOdooRefusal::argument("missing a required argument: '{$name}'");
            }
        }
        $isOpen = array_intersect(['kwargs', 'read_kwargs', 'args'], $known) !== [];
        foreach (array_keys($given) as $name) {
            if (!$isOpen && !in_array($name, $known, true)) {
                throw FakeOdooRefusal::argument("got an unexpected keyword argument '{$name}'");
            }
        }
    }

    // ---- carrying it out -------------------------------------------------------------------------------------------

    /** @param Closure(): FakeOdooCall $read @param Closure(mixed): FakeOdooAnswer $write */
    private function carryOut(Closure $read, Closure $write): FakeOdooAnswer
    {
        $call = $read();
        $this->calls[] = $call;
        $orders = $this->ordersFor($call);
        foreach ($orders['before'] as $do) {
            $instead = $do();
            if ($instead instanceof FakeOdooAnswer) {
                return $instead;
            }
        }
        $value = $this->perform($call);
        try {
            $answer = $write($value);
        } catch (FakeOdooRefusesNothing $nothing) {
            array_map(static fn (Closure $do): mixed => $do(FakeOdooAnswer::json(null), $call, null), $orders['after']);
            throw $nothing;
        }
        foreach ($orders['after'] as $do) {
            $answer = $do($answer, $call, $value) ?? $answer;
        }

        return $answer;
    }

    /** @return array{before: list<Closure>, after: list<Closure>} */
    private function ordersFor(FakeOdooCall $call): array
    {
        $found = ['before' => [], 'after' => []];
        foreach ($this->orders as $number => $order) {
            if (self::fits($order['on'], $call)) {
                $found[$order['before'] ? 'before' : 'after'][] = $order['do'];
                if (--$this->orders[$number]['times'] <= 0) {
                    unset($this->orders[$number]);
                }
            }
        }

        return $found;
    }

    private static function fits(string $on, FakeOdooCall $call): bool
    {
        [$model, $method] = $on === '*' ? ['*', '*'] : [substr($on, 0, (int) strrpos($on, '.')), substr($on, (int) strrpos($on, '.') + 1)];

        return in_array($model, ['*', $call->model], true) && in_array($method, ['*', $call->method], true);
    }

    public function perform(FakeOdooCall $call): mixed
    {
        $this->tick();
        $env = $this->envOf($call);
        if (isset(self::CLOSED[$call->model])) {
            $verb = ['create' => 'create', 'write' => 'modify', 'unlink' => 'delete'][$call->method] ?? 'access';
            throw FakeOdooRefusal::right("You are not allowed to {$verb} '" . self::CLOSED[$call->model] . "' ({$call->model}) records.\n\nContact your administrator to request access if necessary.");
        }

        return $this->records->transaction(fn (): mixed => $this->perhapsGeneric($env, $call));
    }

    private function envOf(FakeOdooCall $call): FakeOdooEnv
    {
        $user = $this->userOf($call->login);
        $own = $this->records->value('res.users', $user, 'company_id');
        $all = $this->records->value('res.users', $user, 'company_ids');
        $asked = array_map('intval', array_values((array) ($call->context['allowed_company_ids'] ?? [])));
        if (array_diff($asked, $all) !== []) {
            throw FakeOdooRefusal::right('Access to unauthorized or invalid companies.');
        }

        return new FakeOdooEnv($call->login, $user, $asked ?: [$own, ...array_values(array_diff($all, [$own]))], $call->context);
    }

    private function perhapsGeneric(FakeOdooEnv $env, FakeOdooCall $call): mixed
    {
        $given = $call->arguments;
        $records = $this->records;
        $page = fn (): array => $records->search($env, $call->model, $given['domain'] ?? [], (int) ($given['offset'] ?? 0), $this->limit($given['limit'] ?? null), ($given['order'] ?? null) ?: null);
        $written = (array) (reset($given) ?: []);

        return match ($call->method) {
            'search' => $page(),
            'search_count' => count($records->search($env, $call->model, $given['domain'] ?? [], 0, ($given['limit'] ?? null) ?: null)),
            'search_read' => $records->read($env, $call->model, $page(), ($given['fields'] ?? []) ?: []),
            'read' => $records->read($env, $call->model, $call->ids, ($given['fields'] ?? []) ?: []),
            'create' => array_map(fn (array $values): int => $records->create($env, $call->model, $values), $written !== [] && !array_is_list($written) ? [$written] : $written),
            'write' => $records->write($env, $call->model, $call->ids, $written),
            'unlink' => $records->unlink($env, $call->model, $call->ids),
            'fields_get' => $this->fieldsOf($env, $call->model, (array) (($given['allfields'] ?? []) ?: []), (array) (($given['attributes'] ?? []) ?: [])),
            'has_access', 'check_access_rights' => $this->mayDo($env, $call),
            'load' => $records->load($env, $call->model, $given['fields'], $given['data']),
            'name_search' => $this->nameSearch($env, $call),
            'action_archive', 'action_unarchive' => $records->write($env, $call->model, $call->ids, ['active' => $call->method === 'action_unarchive']),
            default => $this->business($env, $call),
        };
    }

    private function limit(mixed $asked): ?int
    {
        $limits = array_filter([$asked ? (int) $asked : null, $this->pageAtMost]);

        return $limits === [] ? null : min($limits);
    }

    private function business(FakeOdooEnv $env, FakeOdooCall $call): mixed
    {
        $this->records->demandThere($env, $call->model, $call->ids);
        foreach ($call->ids as $id) {
            if (!$this->records->isSeen($env, $call->model, $id)) {
                $this->records->read($env, $call->model, [$id], ['id']);
            }
        }

        return $this->records->call($env, $call->model, $call->method, $call->ids, $call->arguments);
    }

    private function mayDo(FakeOdooEnv $env, FakeOdooCall $call): bool
    {
        $letter = ['read' => 'r', 'create' => 'c', 'write' => 'w', 'unlink' => 'd'][$call->arguments['operation']] ?? throw FakeOdooRefusal::broken("Invalid access mode: {$call->arguments['operation']}");
        $may = $this->records->mayDo($env, $call->model, $letter);
        if (!$may && $call->method === 'check_access_rights' && ($call->arguments['raise_exception'] ?? true)) {
            $this->records->demand($env, $call->model, $letter);
        }

        return $may && ($call->ids === [] || $call->method !== 'has_access' || array_filter($call->ids, fn (int $id): bool => !$this->records->isSeen($env, $call->model, $id)) === []);
    }

    /** @return list<array{0: int, 1: string}> */
    private function nameSearch(FakeOdooEnv $env, FakeOdooCall $call): array
    {
        $given = $call->arguments;
        if (!in_array($given['operator'] ?? 'ilike', ['ilike', '=', 'like'], true)) {
            throw new FakeOdooDoesNotKnow('name_search with this operator is not simulated.');
        }
        $domain = [...($given['domain'] ?? $given['args'] ?? []), ...(($given['name'] ?? '') === '' ? [] : [['name', $given['operator'] ?? 'ilike', $given['name']]])];

        return array_map(fn (int $id): array => [$id, $this->records->label($env, $call->model, $id)], $this->records->search($env, $call->model, $domain, 0, (int) ($given['limit'] ?? 100)));
    }

    /** @param list<string> $names @param list<string> $attributes @return array<string, array<string, mixed>> */
    private function fieldsOf(FakeOdooEnv $env, string $model, array $names, array $attributes): array
    {
        $this->records->demand($env, $model, 'r');
        $found = [];
        foreach ($this->records->shape->fields($model) as $name => $field) {
            if ($names !== [] && !in_array($name, $names, true)) {
                continue;
            }
            $all = [
                'type' => $field->type, 'name' => $name, 'string' => ucfirst(str_replace('_', ' ', preg_replace('/_ids?$/', '', $name))), 'required' => $field->isRequired,
                'readonly' => in_array($name, ['id', 'create_date', 'create_uid', 'write_date', 'write_uid', 'display_name'], true), 'company_dependent' => $field->isPerCompany,
            ];
            $all += $field->of !== null ? ['relation' => $field->of] : [];
            $all += $field->inverse !== null ? ['relation_field' => $field->inverse] : [];
            $all += $field->related !== null ? ['related' => $field->related] : [];
            $all += $field->type === 'selection' ? ['selection' => array_map(static fn (string $option): array => [$option, ucfirst(str_replace('_', ' ', $option))], $field->options)] : [];
            $found[$name] = $attributes === [] ? $all : array_intersect_key($all, array_flip($attributes));
        }

        return $found;
    }
}
