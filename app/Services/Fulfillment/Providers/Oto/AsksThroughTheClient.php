<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Str;

/** Goods, stock and money are asked for through the one client of OTO: its tokens, its switches, its plans and its rest after too many requests. */
class AsksThroughTheClient implements AsksOto
{
    public function __construct(private readonly OtoClient $client)
    {
    }

    public function ask(ProviderConfig $account, string $operation, string $method, string $path, array $with = []): HttpResult
    {
        try {
            $answer = $this->client->ask(account: $account->account(), operation: OtoOperation::from($operation), with: $with);
        } catch (ProviderUnavailableException $unavailable) {
            return $this->result(kind: HttpResult::NOT_SENT, error: $unavailable->getMessage());
        }

        return $this->result(
            kind: match ($answer->kind) {
                OtoAnswer::DONE => HttpResult::SUCCESS,
                OtoAnswer::REFUSED, OtoAnswer::NEEDS_PLAN => HttpResult::REJECTED,
                OtoAnswer::SLOW_DOWN => HttpResult::RATE_LIMITED,
                OtoAnswer::NOT_SENT => HttpResult::NOT_SENT,
                OtoAnswer::NOT_SIGNED_IN => HttpResult::AUTH_ERROR,
                default => HttpResult::AMBIGUOUS,
            },
            json: $answer->data + array_filter(['otoErrorCode' => $answer->code, 'otoErrorMessage' => $answer->message]),
            status: $answer->status,
            error: $answer->message,
        );
    }

    /** @param array<array-key, mixed>|null $json */
    private function result(string $kind, ?array $json = null, ?int $status = null, ?string $error = null): HttpResult
    {
        return new HttpResult(kind: $kind, status: $status, json: $json, body: (string) json_encode($json), error: $error, durationMs: 0, correlationId: (string) Str::uuid());
    }
}
