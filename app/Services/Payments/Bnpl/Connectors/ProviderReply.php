<?php

namespace App\Services\Payments\Bnpl\Connectors;

/** What came back, and no opinion about it. Without a status nothing came back, and what was asked may have been done. */
final readonly class ProviderReply
{
    private const CONFLICT = 409;

    private const TOO_MANY = 429;

    /** @param array<string, mixed> $body */
    public function __construct(public ?int $status, public array $body = [])
    {
    }

    public function isGood(): bool
    {
        return $this->status !== null && $this->status >= 200 && $this->status < 300;
    }

    /** It was read and refused, so nothing was done. A conflict and too many requests say nothing of the kind. */
    public function isTurnedDown(): bool
    {
        return $this->status !== null && $this->status >= 400 && $this->status < 500 && !in_array($this->status, [408, self::CONFLICT, self::TOO_MANY], true);
    }

    /** A figure or a word at this place, as text. Null where there is none. */
    public function text(string $place): ?string
    {
        $value = data_get($this->body, $place);

        return is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : null;
    }

    public function said(): string
    {
        return $this->status === null ? 'no_answer' : 'answer_' . $this->status;
    }
}
