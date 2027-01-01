<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\StateOfAnAsk;
use App\Services\Fulfillment\Support\HttpResult;

/** What a shipping company answered to something it was asked to do. */
final readonly class DeskAnswer
{
    private const LONGEST_MESSAGE = 500;

    private function __construct(
        public StateOfAnAsk $state,
        public ?string $reference = null,
        public ?string $message = null,
        public bool $isAlreadyThere = false,
    ) {
    }

    public static function done(?string $reference = null, ?string $message = null): self
    {
        return new self(state: StateOfAnAsk::Done, reference: $reference, message: self::short($message));
    }

    public static function refused(?string $message, bool $isAlreadyThere = false): self
    {
        return new self(state: StateOfAnAsk::Refused, message: self::short($message), isAlreadyThere: $isAlreadyThere);
    }

    public static function unknown(?string $message): self
    {
        return new self(state: StateOfAnAsk::Unknown, message: self::short($message));
    }

    /** A call that did not succeed: refused where that is certain, and unknown where the company may have done it. */
    public static function failed(HttpResult $result): self
    {
        $isCertain = $result->certainlyNotProcessed() || $result->kind === HttpResult::REJECTED;

        return $isCertain ? self::refused($result->message()) : self::unknown($result->message());
    }

    private static function short(?string $message): ?string
    {
        return $message === null ? null : mb_substr($message, 0, self::LONGEST_MESSAGE);
    }
}
