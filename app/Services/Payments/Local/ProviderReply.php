<?php

namespace App\Services\Payments\Local;

use Closure;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/**
 * One answer of a provider, or the fact that none came. Nothing of a request or an answer is written to a log here: both carry a customer's data, and a
 * thrown exception is not passed on because its message may carry them too.
 */
final readonly class ProviderReply
{
    private const CONNECT_SECONDS = 10;

    private const ANSWER_SECONDS = 30;

    /** @param array<array-key, mixed> $fields */
    private function __construct(public ?int $status, private array $fields)
    {
    }

    /** @param Closure(PendingRequest): Response $call */
    public static function to(Closure $call): self
    {
        try {
            $response = $call(Http::acceptJson()
                ->connectTimeout(self::CONNECT_SECONDS)
                ->timeout(self::ANSWER_SECONDS)
                // A redirect would carry the keys to wherever it points.
                ->withoutRedirecting());
        } catch (HttpClientException) {
            return new self(status: null, fields: []);
        }

        $decoded = $response->json();

        return new self(status: $response->status(), fields: is_array($decoded) ? $decoded : []);
    }

    /** @param array<array-key, mixed> $fields */
    public static function holding(array $fields): self
    {
        return new self(status: 200, fields: $fields);
    }

    public function isGood(): bool
    {
        return $this->status !== null && $this->status >= 200 && $this->status < 300 && $this->fields !== [];
    }

    /** The provider read the request and declined it. Anything between that and a good answer leaves open whether it acted. */
    public function isTurnedDown(): bool
    {
        return $this->status !== null && $this->status >= 400 && $this->status < 500 && !in_array($this->status, [408, 409, 425, 429], true);
    }

    /** @return array<array-key, mixed> for an answer that is a list and has no names */
    public function all(): array
    {
        return $this->fields;
    }

    public function field(string $path): mixed
    {
        return Arr::get($this->fields, $path);
    }

    /** One field as text; empty where it is absent or holds no single value. */
    public function text(string $path): string
    {
        $value = $this->field($path);

        return is_scalar($value) && !is_bool($value) ? trim((string) $value) : '';
    }

    /** One field as a whole number that is not below zero; null for anything else, a fraction included. */
    public function whole(string $path): ?int
    {
        $value = $this->field($path);
        $text = is_float($value) && floor($value) === $value && $value < PHP_INT_MAX ? sprintf('%.0F', $value) : $this->text($path);

        return preg_match('/^\d{1,18}(\.0+)?$/D', $text) === 1 ? (int) $text : null;
    }

    /** True or false as the provider said it, null where it did not. */
    public function flag(string $path): ?bool
    {
        return match ($this->field($path)) {
            true, 1, 'true', 'True', '1' => true,
            false, 0, 'false', 'False', '0' => false,
            default => null,
        };
    }

    public function said(string $call): string
    {
        return $call . '_' . ($this->status === null ? 'cut' : 'http_' . $this->status);
    }
}
