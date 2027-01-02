<?php

namespace App\Services\Geography\Contracts;

use App\Services\Geography\Data\CarrierScope;

/**
 * What a carrier's adapter adds when the carrier has lists of its own. Registered by tag `geography.carriers`; only the background job asks it.
 *
 * A row is `id` (null where the carrier gives none), `level`, `name`, `parent`, `names`, `selectable` and `fields`, which is what has to be sent for it, word
 * for word as the carrier wrote it.
 */
interface ListsPlacesOfACarrier
{
    public function carrier(): string;

    /** @return list<string> levels it lists; empty: it takes names or a postcode as they are, and nothing has to be linked */
    public function levels(CarrierScope $scope): array;

    /** @return array{rows: list<array<string, mixed>>, next: string|null, total: int|null, proves_the_end: bool} */
    public function page(CarrierScope $scope, string $level, ?string $after = null): array;
}
