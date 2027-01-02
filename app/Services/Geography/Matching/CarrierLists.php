<?php

namespace App\Services\Geography\Matching;

use App\Models\CarrierPlaceScope;
use App\Services\Geography\Carriers\PlacesOfAFile;
use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use App\Services\Geography\Uploads\RowsOfAFile;
use App\Services\Geography\Uploads\ShelfOfUploads;
use Illuminate\Container\Attributes\Tag;

/** The carriers that give out a list of places, each by the adapter it registered. */
final class CarrierLists
{
    public const TAG = 'geography.carriers';

    /** @var array<string, ListsPlacesOfACarrier>|null */
    private ?array $byCarrier = null;

    /** @param iterable<ListsPlacesOfACarrier> $adapters */
    public function __construct(#[Tag(self::TAG)] private readonly iterable $adapters, private readonly ShelfOfUploads $shelf, private readonly RowsOfAFile $rows)
    {
    }

    public function of(string $carrier): ?ListsPlacesOfACarrier
    {
        return $this->all()[$carrier] ?? null;
    }

    /** Where the list of this scope comes from: the carrier itself, or the file that was given for it. Null where there is neither. */
    public function ofScope(CarrierPlaceScope $scope): ?ListsPlacesOfACarrier
    {
        return $this->of($scope->carrier) ?? ($scope->list_file === null ? null : new PlacesOfAFile(carrier: $scope->carrier, file: $scope->list_file, shelf: $this->shelf, rows: $this->rows));
    }

    /** @return array<string, ListsPlacesOfACarrier> */
    public function all(): array
    {
        if ($this->byCarrier === null) {
            $this->byCarrier = [];
            foreach ($this->adapters as $adapter) {
                $this->byCarrier[$adapter->carrier()] = $adapter;
            }
        }

        return $this->byCarrier;
    }
}
