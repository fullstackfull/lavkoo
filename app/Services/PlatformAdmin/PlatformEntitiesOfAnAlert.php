<?php

namespace App\Services\PlatformAdmin;

use App\Enums\PlatformAdmin\AlertEntity;

/**
 * One page of the entities behind one alert.
 *
 * A typed answer rather than an array, for the reason {@see PlatformAlertAcknowledgement} is one: the route declares no market parameter because the
 * market is the alert's own, and the controller reads it off this and could not read one out of the request.
 */
final readonly class PlatformEntitiesOfAnAlert
{
    /**
     * @param list<array{kind: string, id: ?int, market: string, link: string}> $entities
     * @param int $total how many entities the grant may be told of; an alert that counts events can count more of them than there are entities
     * @param list<AlertEntity> $withheld the kinds that are behind the alert too and whose list the grant may not open
     */
    public function __construct(
        public string $alertId,
        public string $alertCode,
        public string $storefrontCountry,
        public string $severity,
        public int $count,
        public array $entities,
        public int $total,
        public array $withheld,
        public PlatformPagination $pagination,
    ) {
    }

    /** @return array<string, mixed> the answer the API sends */
    public function answer(): array
    {
        return [
            'alert_id' => $this->alertId,
            'alert_code' => $this->alertCode,
            'market' => $this->storefrontCountry,
            'severity' => $this->severity,
            'count' => $this->count,
            'entities' => $this->entities,
        ];
    }

    /** @return array{page: int, per_page: int, total: int, has_more: bool, withheld: list<string>} */
    public function meta(): array
    {
        return [
            'page' => $this->pagination->page,
            'per_page' => $this->pagination->perPage,
            'total' => $this->total,
            'has_more' => $this->pagination->offset() + $this->pagination->perPage < $this->total,
            'withheld' => array_column($this->withheld, 'value'),
        ];
    }
}
