<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\PiiRedactor;

/**
 * What OTO said, sorted by what may be concluded from it.
 *
 * OTO refuses inside an answer that looks like a success: `success: false` with a code of its own, under HTTP 200 as under 400
 * (docs.tryoto.com/api-reference/errors, read 2027-01-01). So the body decides and not the number in front of it. Where the code itself says that a
 * carrier did not answer or that the same thing is being worked on, nothing is known, and it is looked for before anything is asked again.
 */
final readonly class OtoAnswer
{
    public const DONE = 'done';
    public const REFUSED = 'refused';
    /** The plan of this account does not include the question. Asking again changes nothing. */
    public const NEEDS_PLAN = 'needs_plan';
    public const SLOW_DOWN = 'slow_down';
    public const NOT_SENT = 'not_sent';
    public const NOT_SIGNED_IN = 'not_signed_in';
    /** Whether OTO acted is not known. */
    public const UNKNOWN = 'unknown';

    public const ORDER_IS_MISSING = ['OTO1001', 'OTO1002'];
    public const ORDER_EXISTS = 'OTO1063';
    public const SHIPMENT_EXISTS = 'OTO1011';
    public const NOT_ENOUGH_CREDIT = 'OTO1006';
    public const SHIPMENT_IS_MISSING = 'OTO1113';
    private const PLAN = 'OTO1150';
    private const TOO_MANY = ['OTO1105', 'OTO1143'];
    private const UNDECIDED = ['OTO1116', 'OTO1232', 'OTO1211'];

    /** @param array<array-key, mixed> $data */
    public function __construct(
        public string $kind,
        public array $data = [],
        public ?string $code = null,
        public ?string $message = null,
        public ?int $status = null,
        public string $body = '',
    ) {
    }

    public static function from(HttpResult $result, OtoOperation $operation): self
    {
        $data = $result->json ?? [];
        $code = self::word($data['otoErrorCode'] ?? null);
        $refused = $code !== null || ($data['success'] ?? null) === false;

        $kind = match (true) {
            $code === self::PLAN => self::NEEDS_PLAN,
            in_array($code, self::TOO_MANY, true), $result->kind === HttpResult::RATE_LIMITED => self::SLOW_DOWN,
            in_array($code, self::UNDECIDED, true) => self::UNKNOWN,
            $result->kind === HttpResult::AUTH_ERROR => self::NOT_SIGNED_IN,
            $result->kind === HttpResult::NOT_SENT => self::NOT_SENT,
            $refused && ($result->status ?? 500) < 500 => self::REFUSED,
            $result->ok() && ($result->json !== null || $operation === OtoOperation::Health) => self::DONE,
            $result->kind === HttpResult::REJECTED => self::REFUSED,
            default => self::UNKNOWN,
        };

        return new self(
            kind: $kind,
            data: $data,
            code: $code,
            message: $kind === self::DONE ? null : PiiRedactor::scrub(self::word($data['otoErrorMessage'] ?? $data['errorMsg'] ?? null) ?? $result->message(), 300),
            status: $result->status,
            body: $operation === OtoOperation::Health ? trim($result->body) : '',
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

    /** OTO says there is no such order, which is not the same as an answer that names none. */
    public function saysThereIsNoSuchOrder(): bool
    {
        return in_array($this->code, self::ORDER_IS_MISSING, true);
    }

    public function text(string $key): ?string
    {
        return self::word($this->data[$key] ?? null);
    }

    /** @return list<array<string, mixed>> */
    public function rows(string $key): array
    {
        $rows = $this->data[$key] ?? [];

        return is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];
    }

    private static function word(mixed $value): ?string
    {
        $word = is_scalar($value) ? trim((string) $value) : '';

        return $word === '' ? null : $word;
    }
}
