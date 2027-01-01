<?php

namespace App\Services\Geography\Contracts;

use App\Services\Geography\Data\CountryForm;

/** What an address of a country is made of. A country that is described here is in the directory; whether anything is sold or sent there is asked elsewhere. */
interface DescribesCountries
{
    /** @return list<array{code: string, name: string, place_id: int|null, has_places: bool}> by name, in the language asked for */
    public function countries(?string $language = null): array;

    public function form(string $country): ?CountryForm;
}
