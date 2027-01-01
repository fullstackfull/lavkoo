<?php

namespace App\Services\Geography\Data;

use App\Enums\Geography\PlaceService;

/** What to send a carrier for a place: exactly what it listed, and nothing guessed. `fields` are named as the carrier names them. */
final readonly class CarrierPlace
{
    /** @param array<string, string> $fields */
    public function __construct(
        public PlaceService $service,
        public array $fields = [],
        public ?int $linkId = null,
        public ?string $reason = null,
    ) {
    }
}
