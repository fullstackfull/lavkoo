<?php

namespace App\Services\PlatformAdmin;

/**
 * One recorded acknowledgement of one alert (GCC-20 level 2, L2-3).
 *
 * A typed answer rather than an array, so the controller reads the market off the ACKNOWLEDGEMENT and could not read one out of the request even by
 * accident: `RoutesTest::test_a_route_that_takes_no_market_never_reads_one_out_of_the_request_itself` holds every route that declares no market
 * parameter to naming none at all, and this route declares none because the market is the alert's own.
 */
final readonly class PlatformAlertAcknowledgement
{
    public function __construct(
        public int $id,
        public string $alertId,
        public string $alertCode,
        public string $storefrontCountry,
        public string $severity,
        public int $by,
        public ?string $at,
        public ?string $note,
        /** The acknowledgement the list showed until this one, or null when nobody had said they had seen this condition. */
        public ?int $previousId,
    ) {
    }

    /** @return array<string, mixed> the answer the API sends */
    public function answer(): array
    {
        return [
            'id' => $this->id,
            'alert_id' => $this->alertId,
            'alert_code' => $this->alertCode,
            'market' => $this->storefrontCountry,
            'severity' => $this->severity,
            'acknowledged' => ['id' => $this->id, 'by' => $this->by, 'at' => $this->at, 'note' => $this->note],
        ];
    }
}
