<?php

namespace App\Services\DiscountShares;

/** Who pays for a discount on one shop's goods once its agreement was looked for, beside who was asked to. */
final readonly class WhoPaysNow
{
    public function __construct(
        public string $asked,
        public string $whoPays,
        public float $shopPercent,
        public ?int $agreementId = null,
    ) {
    }

    public static function thePlatform(string $asked = DiscountTerms::PLATFORM): self
    {
        return new self(asked: $asked, whoPays: DiscountTerms::PLATFORM, shopPercent: 0.0);
    }
}
