<?php

namespace App\Services\Geography\Contracts;

use App\Services\Geography\Data\Place;
use App\Services\Geography\Data\PlacePage;

/** Reads our own directory and calls nobody. A country is always named: a word or a number is never looked for in the whole world by silence. */
interface FindsPlaces
{
    /** @param list<string> $levels empty: every level a customer may choose */
    public function search(string $country, string $text, ?int $underId = null, array $levels = [], ?string $after = null, int $limit = 25): PlacePage;

    /** The places right under one, or the first level of the country. */
    public function children(string $country, ?int $parentId = null, ?string $after = null, int $limit = 25): PlacePage;

    /** Also a place that was put away: an old address opens with it. Null where it is of another country. */
    public function find(string $country, int $placeId): ?Place;
}
