<?php

namespace Tests\Support\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Tests\Support\NamesOfProvidersAreMadeUp;

/** One terminal of MTN Cash as the integration that stood before expects it to answer. No description by MTN was found, so this proves nothing about MTN. */
final class SimulatedMtnCash
{
    public const ADDRESS = 'https://mtn.example/pos';

    public const CODE = '314159';

    /** @var array<int, array{Status: int, Amount: int, Transaction?: string}> */
    public array $invoices = [];

    /** @var list<array{name: string, body: array<string, mixed>}> */
    public array $asked = [];

    /** @var array<string, int|null> request name => the error it answers with next */
    public array $refuses = [];

    /** @var list<string> requests whose answer is lost once, although they are carried out */
    public array $loses = [];

    /** Whether a right code leaves the invoice in progress instead of paying it at once. */
    public bool $isSlow = false;

    /** What the terminal really counts, for an answer at another figure. */
    public int $statesMore = 0;

    private function __construct(private readonly string $publicKey, private readonly string $terminal)
    {
    }

    public static function open(string $privateKey, string $terminal): self
    {
        $mtn = new self(openssl_pkey_get_details(openssl_pkey_get_private($privateKey))['key'], $terminal);
        // The one place where this host is MTN's: a shop has the names of the contract, and as it ships none.
        config(['mtn_cash.hosts' => ['mtn.example']]);
        NamesOfProvidersAreMadeUp::inThisApplication();
        Http::preventStrayRequests();
        Http::fake([self::ADDRESS => static fn (Sent $sent) => $mtn->answer(sent: $sent)]);

        return $mtn;
    }

    public function countOf(string $name): int
    {
        return count(array_filter($this->asked, static fn (array $one): bool => $one['name'] === $name));
    }

    private function answer(Sent $sent): mixed
    {
        $name = $sent->header('Request-Name')[0];
        $body = json_decode($sent->body(), true);
        $this->asked[] = ['name' => $name, 'body' => $body];

        if ($sent->header('Subject')[0] !== $this->terminal || openssl_verify($sent->body(), base64_decode($sent->header('X-Signature')[0]), $this->publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            return Http::response(['Errno' => 401, 'Error' => 'signature']);
        }

        $refusal = $this->refuses[$name] ?? null;
        unset($this->refuses[$name]);
        $answer = $refusal !== null ? ['Errno' => $refusal] : match ($name) {
            'pos_web/invoice/create' => $this->create(body: $body),
            'pos_web/invoice/get' => isset($this->invoices[$body['Invoice']]) ? ['Errno' => 0, 'Receipt' => ['Invoice' => $body['Invoice'], 'Amount' => $this->invoices[$body['Invoice']]['Amount'] + $this->statesMore] + $this->invoices[$body['Invoice']]] : ['Errno' => 601],
            'pos_web/payment_phone/initiate' => ['Errno' => 0, 'OperationNumber' => 88001],
            'pos_web/payment_phone/confirm' => $this->confirm(body: $body),
            default => ['Errno' => 1],
        };

        if (in_array($name, $this->loses, true)) {
            $this->loses = array_values(array_diff($this->loses, [$name]));

            throw new ConnectionException('cut');
        }

        return Http::response($answer);
    }

    /** @param array<string, mixed> $body */
    private function create(array $body): array
    {
        if (isset($this->invoices[$body['Invoice']])) {
            return ['Errno' => 600];
        }
        $this->invoices[$body['Invoice']] = ['Status' => 1, 'Amount' => $body['Amount']];

        return ['Errno' => 0];
    }

    /** @param array<string, mixed> $body */
    private function confirm(array $body): array
    {
        if ($body['Code'] !== base64_encode(hash('sha256', self::CODE, true))) {
            return ['Errno' => 662];
        }
        $this->invoices[$body['Invoice']] = array_replace($this->invoices[$body['Invoice']], $this->isSlow ? ['Status' => 5] : ['Status' => 9, 'Transaction' => 'T-9001']);

        return ['Errno' => 0];
    }
}
