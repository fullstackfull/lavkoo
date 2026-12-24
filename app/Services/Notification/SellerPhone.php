<?php

namespace App\Services\Notification;

/** One phone or browser a push to a shop goes to, and the language its holder reads where that is known. */
final readonly class SellerPhone
{
    /** @param bool $isAPersonsOwn false for the one phone of the shop's own row, which is all there is while people have no phones of their own */
    public function __construct(
        public string $token,
        public ?string $language,
        public bool $isAPersonsOwn,
    ) {
    }
}
