<?php

namespace App\Services\Geography\Matching;

/** One account the shop holds at a carrier, wherever that carrier's accounts are kept. No secret is in it. */
final readonly class AccountOfACarrier
{
    /** @param array<string, mixed> $settings what is not secret */
    public function __construct(
        public string $carrier,
        public int $id,
        public string $country,
        public string $environment,
        public string $baseUrl,
        public bool $isEnabled,
        public string $name,
        public array $settings = [],
    ) {
    }

    /** Tells it from another account that was put behind the same number, without a secret going into it. */
    public function mark(): string
    {
        $named = array_intersect_key($this->settings, array_flip((array) config('carrier_places.settings_that_name_an_account')));
        ksort($named);

        return hash('sha256', (string) json_encode([$this->baseUrl, array_map(static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $named)]));
    }
}
