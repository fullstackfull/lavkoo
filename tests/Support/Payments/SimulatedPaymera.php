<?php

namespace Tests\Support\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;

/** Answers the way the integration that stood before expects Paymera to. No description by Paymera was found, so this proves nothing about Paymera. */
final class SimulatedPaymera
{
    /** @var array<string, array<string, mixed>> by Paymera's number */
    public array $payments = [];

    /** @var list<array{url: string, body: array<string, mixed>, headers: array<string, list<string>>}> */
    public array $asked = [];

    private bool $losesTheNextAnswer = false;

    /** @param array<string, string> $terminals terminal => the Authorization header it answers to */
    private function __construct(private readonly array $terminals)
    {
    }

    /** @param array<string, string> $terminals */
    public static function open(array $terminals): self
    {
        $paymera = new self($terminals);
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $paymera->answer(sent: $sent));

        return $paymera;
    }

    public function loseTheNextAnswer(): void
    {
        $this->losesTheNextAnswer = true;
    }

    /** @param array<string, mixed> $says */
    public function becomes(string $number, array $says): void
    {
        $this->payments[$number] = array_replace($this->payments[$number], $says);
    }

    private function answer(Sent $sent): mixed
    {
        $this->asked[] = ['url' => $sent->url(), 'body' => $sent->data(), 'headers' => $sent->headers()];
        $terminal = array_search($sent->header('Authorization')[0] ?? '', $this->terminals, true);
        $number = basename((string) parse_url($sent->url(), PHP_URL_PATH));

        $answer = match (true) {
            $terminal === false => Http::response(['ErrorCode' => 401, 'Message' => 'unauthorised'], 200),
            $number === 'create-payment' => $this->create(terminal: $terminal, body: $sent->data()),
            ($this->payments[$number]['terminal'] ?? null) !== $terminal => Http::response(['ErrorCode' => 20, 'Message' => 'no such payment']),
            default => Http::response(['ErrorCode' => 0, 'Data' => array_diff_key($this->payments[$number], ['terminal' => true])]),
        };

        if ($this->losesTheNextAnswer) {
            $this->losesTheNextAnswer = false;

            throw new ConnectionException('cut');
        }

        return $answer;
    }

    /** @param array<string, mixed> $body */
    private function create(string $terminal, array $body): mixed
    {
        if ($body['terminalId'] !== $terminal || !is_int($body['amount'])) {
            return Http::response(['ErrorCode' => 7, 'Message' => 'bad request']);
        }

        $number = 'PM-' . (count($this->payments) + 1);
        $this->payments[$number] = ['status' => 'P', 'terminal' => $terminal, 'amount' => $body['amount']];

        return Http::response(['ErrorCode' => 0, 'Data' => ['url' => 'https://pay.example/' . $number, 'paymentId' => $number]]);
    }
}
