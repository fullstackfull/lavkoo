<?php

namespace App\Services\Payments\Ziina;

/** One answer of Ziina, or that none came. `lost` says nothing of whether the request was carried out. */
final readonly class ZiinaReply
{
    /** Statuses that say the request itself was turned down. Ziina documents none by number, so whatever is not among them is not read as a refusal. */
    private const TURNED_DOWN = [400, 401, 403, 404, 422];

    /** @param array<string, mixed> $body */
    public function __construct(public ?int $status, public array $body = [])
    {
    }

    public static function lost(): self
    {
        return new self(status: null);
    }

    public function isGood(): bool
    {
        return $this->status !== null && $this->status >= 200 && $this->status < 300 && $this->text('id') !== null;
    }

    public function isTurnedDown(): bool
    {
        return in_array($this->status, self::TURNED_DOWN, true);
    }

    public function text(string $name): ?string
    {
        $value = $this->body[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function said(): string
    {
        return $this->status === null ? 'no_answer' : 'http_' . $this->status;
    }
}
