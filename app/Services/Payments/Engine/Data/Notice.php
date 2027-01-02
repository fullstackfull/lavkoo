<?php

namespace App\Services\Payments\Engine\Data;

/** What an authentic notification is about. It says where to look; the state is then read from the provider wherever the provider can be asked. */
final readonly class Notice
{
    public function __construct(
        public string $event,
        public ?string $eventId,
        public ?string $providerReference,
        public ?string $ourReference = null,
        public ?string $refundReference = null,
        public ?ProviderAnswer $says = null,
    ) {
    }
}
