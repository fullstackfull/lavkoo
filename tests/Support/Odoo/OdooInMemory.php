<?php

namespace Tests\Support\Odoo;

use App\Services\Accounting\Odoo\OdooXmlRpc;
use Closure;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LogicException;

/**
 * A few models of Odoo in memory, answered over both of its APIs, for the tests of the engine. It keeps the time of a write finer than the second it tells, as Odoo does, and
 * can lose an answer after it acted. It is no measure of what Odoo does: that is what a real one is for.
 */
class OdooInMemory
{
    /** @var array<string, array<string, array<string, mixed>>> */
    public array $shapes = [
        'res.company' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'char'], 'currency_id' => ['type' => 'many2one', 'relation' => 'res.currency'], 'create_date' => ['type' => 'datetime']],
        'ir.config_parameter' => ['id' => ['type' => 'integer'], 'key' => ['type' => 'char'], 'value' => ['type' => 'text']],
        'res.partner' => [
            'id' => ['type' => 'integer'], 'name' => ['type' => 'char'], 'ref' => ['type' => 'char'], 'email' => ['type' => 'char'], 'credit_limit' => ['type' => 'float'],
            'company_id' => ['type' => 'many2one', 'relation' => 'res.company'], 'write_date' => ['type' => 'datetime'], 'child_ids' => ['type' => 'one2many', 'relation' => 'res.partner.bank'],
        ],
        'res.partner.bank' => ['id' => ['type' => 'integer'], 'acc_number' => ['type' => 'char'], 'partner_id' => ['type' => 'many2one', 'relation' => 'res.partner'], 'write_date' => ['type' => 'datetime'],
            'company_id' => ['type' => 'many2one', 'relation' => 'res.company']],
    ];

    /** @var array<string, array<int, array<string, mixed>>> */
    public array $records = [];

    /** @var list<array{0: string, 1: string}> model and method of every call */
    public array $calls = [];

    /** @var list<string> what goes wrong with the next writes: `lost_after`, `lost_before`, `refused` */
    public array $nextWrites = [];

    /** @var array<string, Closure(self, list<int>, array<string, mixed>): mixed> business methods by `model.method` */
    public array $methods = [];

    public ?Closure $beforeAnswer = null;

    /** A server that gives fewer records than it was asked for. */
    public int $pageAtMost = PHP_INT_MAX;

    /** @var list<string> what the user of the key may not do, as `res.partner.create` */
    public array $forbidden = [];

    public string $now = '2027-07-10 08:00:00.250000';

    protected int $lastId = 100;

    public function __construct(private readonly string $host)
    {
        $this->records['res.company'] = [1 => ['name' => 'One', 'create_date' => '2020-01-01 00:00:00'], 2 => ['name' => 'Two', 'create_date' => '2020-01-02 00:00:00']];
        $this->records['ir.config_parameter'] = [1 => ['key' => 'database.uuid', 'value' => 'the-uuid-of-this-database']];
    }

    public function listen(): self
    {
        Http::fake(fn (Request $request) => str_starts_with($request->url(), $this->host) ? $this->answer($request) : throw new LogicException('Nobody may call ' . $request->url()));

        return $this;
    }

    /** @param array<string, mixed> $values */
    public function put(string $model, array $values, ?int $id = null): int
    {
        $id ??= $this->nextId();
        $this->records[$model][$id] = array_merge($this->records[$model][$id] ?? [], $values, ['write_date' => $this->now]);

        return $id;
    }

    protected function nextId(): int
    {
        return ++$this->lastId;
    }

    public function countCalls(string $method): int
    {
        return count(array_filter($this->calls, static fn (array $call): bool => $call[1] === $method));
    }

    protected function answer(Request $request): mixed
    {
        if (str_ends_with($request->url(), '/xmlrpc/2/common')) {
            return Http::response($this->xml(['server_version' => '19.0', 'server_version_info' => [19, 0, 0, 'final', 0, ''], 'protocol_version' => 1]), 200, ['Content-Type' => 'text/xml']);
        }
        $isJson = preg_match('~/json/2/([^/]+)/([^/]+)$~', $request->url(), $named) === 1;
        if ($isJson) {
            [$model, $method, $given] = [$named[1], $named[2], json_decode($request->body(), true, 512, JSON_THROW_ON_ERROR)];
        } else {
            [$model, $method, $given] = $this->fromXml($request->body());
        }
        $this->calls[] = [$model, $method];
        if (!isset($this->shapes[$model])) {
            return $this->refusal($isJson, "the model '{$model}' does not exist", 404);
        }
        $isWrite = !in_array($method, ['search_read', 'search_count', 'fields_get', 'has_access'], true);
        $goesWrong = $isWrite ? array_shift($this->nextWrites) : null;
        if ($goesWrong === 'lost_before') {
            return $this->lost();
        }
        if ($goesWrong === 'refused') {
            return $this->refusal($isJson, 'odoo.exceptions.ValidationError: no', 422);
        }
        $value = $this->{'do' . ($isWrite ? 'Write' : 'Read')}($model, $method, $given);
        if ($this->beforeAnswer !== null) {
            ($this->beforeAnswer)($model, $method);
        }
        if ($goesWrong === 'lost_after') {
            return $this->lost();
        }

        return $isJson ? Http::response(json_encode($value, JSON_THROW_ON_ERROR), 200, ['Content-Type' => 'application/json']) : Http::response($this->xml($value), 200, ['Content-Type' => 'text/xml']);
    }

    protected function nameOf(string $model, int $id): string
    {
        return 'Named ' . $id;
    }

    private function lost(): PromiseInterface
    {
        return Create::rejectionFor(new ConnectionException('cURL error 28: Operation timed out after 30000 milliseconds with 0 bytes received'));
    }

    private function refusal(bool $isJson, string $message, int $status): PromiseInterface
    {
        return $isJson
            ? Http::response(['name' => str_contains($message, 'ValidationError') ? 'odoo.exceptions.ValidationError' : 'werkzeug.exceptions.NotFound', 'message' => $message, 'arguments' => [$message], 'context' => (object) [], 'debug' => ''], $status)
            : Http::response($this->xmlFault($message), 200, ['Content-Type' => 'text/xml']);
    }

    /** @param array<string, mixed> $given */
    protected function doRead(string $model, string $method, array $given): mixed
    {
        if ($method === 'has_access') {
            return !in_array($model . '.' . $given['operation'], $this->forbidden, true);
        }
        if ($method === 'fields_get') {
            return $this->shapes[$model];
        }
        $found = array_filter($this->records[$model] ?? [], fn (array $record, int $id): bool => $this->matches(['id' => $id] + $record, $given['domain']), ARRAY_FILTER_USE_BOTH);
        if ($method === 'search_count') {
            return count($found);
        }
        $ids = array_keys($found);
        usort($ids, static fn (int $one, int $other): int => str_starts_with($given['order'], 'write_date') ? [$found[$one]['write_date'], $one] <=> [$found[$other]['write_date'], $other] : $one <=> $other);

        return array_map(function (int $id) use ($model, $given): array {
            $record = ['id' => $id];
            foreach ($given['fields'] as $field) {
                $value = $id && $field === 'id' ? $id : ($this->records[$model][$id][$field] ?? false);
                $type = $this->shapes[$model][$field]['type'];
                $record[$field] = match (true) {
                    $type === 'many2one' && is_int($value) => [$value, $this->nameOf($this->shapes[$model][$field]['relation'] ?? '', $value)],
                    $type === 'datetime' && is_string($value) => substr($value, 0, 19),
                    default => $value,
                };
            }

            return $record;
        }, array_slice($ids, $given['offset'], min($given['limit'], $this->pageAtMost)));
    }

    /** @param array<string, mixed> $given */
    protected function doWrite(string $model, string $method, array $given): mixed
    {
        return match ($method) {
            'create' => array_map(fn (array $values): int => $this->put($model, $values), $given['vals_list']),
            'write' => array_map(fn (int $id): int => $this->put($model, $given['vals'], $id), $given['ids']) !== [],
            default => ($this->methods[$model . '.' . $method])($this, $given['ids'], array_diff_key($given, ['ids' => true])),
        };
    }

    /** @param list<mixed> $domain */
    protected function matches(array $record, array $domain): bool
    {
        $stack = [];
        foreach (array_reverse($domain) as $term) {
            $stack[] = match ($term) {
                '|' => array_pop($stack) | array_pop($stack),
                '&' => array_pop($stack) & array_pop($stack),
                default => $this->holds($record, ...$term),
            };
        }

        return !in_array(false, array_map('boolval', $stack), true);
    }

    protected function holds(array $record, string $field, string $operator, mixed $value): bool
    {
        $own = $record[$field] ?? false;
        if ($field === 'write_date' && $operator === '>') {
            throw new LogicException('Odoo reads this as from the next second on. Say that.');
        }

        return match ($operator) {
            '=' => $own === $value,
            '!=' => $own !== $value,
            'in' => in_array($own, $value, true),
            'not in' => !in_array($own, $value, true),
            '>' => $own > $value,
            '>=' => $own >= $value,
            '<' => $own < $value,
            '<=' => $own <= $value,
            'ilike' => is_string($own) && mb_stripos($own, $value) !== false,
            '=like' => is_string($own) && preg_match(self::patternOf($value), $own) === 1,
        };
    }

    /** `%` is anything, `_` one character, and a backslash before either means the character itself. */
    private static function patternOf(string $like): string
    {
        preg_match_all('/\\\\(.)|(.)/su', $like, $signs, PREG_SET_ORDER);
        $pattern = array_map(static fn (array $sign): string => match (true) {
            $sign[1] !== '' => preg_quote($sign[1], '/'),
            $sign[2] === '%' => '.*',
            $sign[2] === '_' => '.',
            default => preg_quote($sign[2], '/'),
        }, $signs);

        return '/^' . implode('', $pattern) . '$/su';
    }

    /** @return array{0: string, 1: string, 2: array<string, mixed>} */
    private function fromXml(string $body): array
    {
        preg_match_all('~<param>(.*?)</param>~s', $body, $found);
        [, , , $model, $method, $args, $named] = array_map(
            static fn (string $param): mixed => OdooXmlRpc::response('<?xml version="1.0"?><methodResponse><params><param>' . $param . '</param></params></methodResponse>'),
            $found[1],
        );
        $given = match ($method) {
            'search_read', 'search_count' => ['domain' => $args[0]],
            'fields_get' => [],
            'create' => ['vals_list' => $args[0]],
            'write' => ['ids' => $args[0], 'vals' => $args[1]],
            default => ['ids' => $args[0]],
        };

        return [$model, $method, $given + $named];
    }

    private function xml(mixed $value): string
    {
        return str_replace(['<methodCall><methodName>x</methodName>', '</methodCall>'], ['<methodResponse>', '</methodResponse>'], preg_replace('/>\s+</', '><', OdooXmlRpc::request('x', [$value])));
    }

    private function xmlFault(string $message): string
    {
        return '<?xml version="1.0"?><methodResponse><fault><value><struct><member><name>faultCode</name><value><int>2</int></value></member><member><name>faultString</name><value><string>'
            . htmlspecialchars($message, ENT_XML1) . '</string></value></member></struct></value></fault></methodResponse>';
    }
}
