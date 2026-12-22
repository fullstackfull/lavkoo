<?php

namespace App\Services\Payments\Bnpl;

/**
 * Which payment a provider's delivery is about: by the identifier this platform gave it, by the provider's own reference, or by both (D2-09).
 *
 * Providers differ in where they write either of them and in which they write at all, so the adapter reads the delivery and this is all that
 * leaves it.
 */
final readonly class BnplNotice
{
    public function __construct(
        public ?string $externalIdentifier = null,
        public ?string $providerReference = null,
    ) {
    }
}
