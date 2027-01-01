<?php

namespace App\Services\Payments\Engine\Data;

use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Where a request to pay is sent: the customer's InstaPay address or the number of their wallet, with the moment they agreed to be asked there. It is handed
 * to the connector for the one start, stands encrypted until then, and is forgotten as soon as the provider was asked. Show {@see masked()} and nothing else.
 */
final readonly class PaysFrom
{
    private const WRITTEN = '/^[\p{L}\p{N}+][\p{L}\p{N}.@_+\-]{2,99}$/u';

    private const SHOWN_AT_THE_END = 2;

    public function __construct(#[SensitiveParameter] public string $address, public string $agreedAt)
    {
    }

    /** What a door passed on: `address`, and `agreed` where the customer ticked that they may be asked there. Null where either is missing. */
    public static function said(#[SensitiveParameter] mixed $said): ?self
    {
        $address = is_array($said) && is_scalar($said['address'] ?? null) ? trim((string) $said['address']) : '';

        return preg_match(self::WRITTEN, $address) === 1 && filter_var($said['agreed'] ?? false, FILTER_VALIDATE_BOOL)
            ? new self(address: $address, agreedAt: now()->toIso8601String())
            : null;
    }

    /** `a***@instapay`, or `*********78` of a number. */
    public function masked(): string
    {
        return str_contains($this->address, '@')
            ? Str::substr($this->address, 0, 1) . '***@' . Str::afterLast($this->address, '@')
            : Str::mask($this->address, '*', 0, max(1, Str::length($this->address) - self::SHOWN_AT_THE_END));
    }

    /** Tells two addresses apart after both were forgotten, and says nothing of either. */
    public function mark(): string
    {
        return hash_hmac('sha256', 'pays from ' . Str::lower($this->address), (string) config('app.key'));
    }
}
