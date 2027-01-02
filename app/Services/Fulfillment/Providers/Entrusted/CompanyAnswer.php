<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\PiiRedactor;

/**
 * What a company said, sorted by what may be concluded from it. Only `unknown` leaves open whether the company acted, and what is unknown is looked for
 * before it is ever asked again.
 */
final readonly class CompanyAnswer
{
    public const DONE = 'done';
    public const REFUSED = 'refused';
    public const SLOW_DOWN = 'slow_down';
    public const NOT_SENT = 'not_sent';
    public const NOT_SIGNED_IN = 'not_signed_in';
    public const UNKNOWN = 'unknown';

    private const PLACES_OF_A_REASON = ['message', 'detail', 'error', '0'];

    /** @param array<array-key, mixed> $data */
    public function __construct(
        public string $kind,
        public array $data = [],
        public ?string $code = null,
        public ?string $message = null,
        public ?int $status = null,
        public string $file = '',
    ) {
    }

    /** @param bool $isAFile whether the answer is a document and not a text that can be read here */
    public static function from(HttpResult $result, bool $isAFile = false): self
    {
        $data = $result->json ?? [];
        $saysNo = filter_var($data['success'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === false;
        $file = $isAFile && $result->ok() && str_starts_with($result->body, '%PDF') ? $result->body : '';

        $kind = match (true) {
            $result->kind === HttpResult::RATE_LIMITED => self::SLOW_DOWN,
            $result->status === 401 => self::NOT_SIGNED_IN,
            $result->kind === HttpResult::AUTH_ERROR, $result->kind === HttpResult::REJECTED => self::REFUSED,
            $result->kind === HttpResult::NOT_SENT => self::NOT_SENT,
            $result->ok() && $saysNo => self::REFUSED,
            $result->ok() && ($isAFile ? $file !== '' : $result->json !== null) => self::DONE,
            default => self::UNKNOWN,
        };

        return new self(
            kind: $kind,
            data: $data,
            code: self::word($data['errorCode'] ?? null),
            message: $kind === self::DONE ? null : PiiRedactor::scrub(self::reasonIn($data) ?? ($isAFile ? 'HTTP ' . $result->status : $result->message()), 300),
            status: $result->status,
            file: $file,
        );
    }

    public function ok(): bool
    {
        return $this->kind === self::DONE;
    }

    public function isUnknown(): bool
    {
        return $this->kind === self::UNKNOWN;
    }

    public function get(string $path, mixed $default = null): mixed
    {
        return data_get($this->data, $path, $default);
    }

    public function text(string $path): ?string
    {
        return self::word($this->get($path));
    }

    /** @return list<array<string, mixed>> */
    public function rows(string $path = ''): array
    {
        $rows = $path === '' ? $this->data : $this->get($path, []);

        return is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];
    }

    public static function word(mixed $value): ?string
    {
        $word = is_scalar($value) && !is_bool($value) ? trim((string) $value) : '';

        return $word === '' ? null : $word;
    }

    /** @param array<array-key, mixed> $data */
    private static function reasonIn(array $data): ?string
    {
        foreach (self::PLACES_OF_A_REASON as $place) {
            $reason = self::word($data[$place] ?? null);
            if ($reason !== null) {
                return $reason;
            }
        }

        return null;
    }
}
