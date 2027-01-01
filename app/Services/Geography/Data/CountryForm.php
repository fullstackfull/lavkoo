<?php

namespace App\Services\Geography\Data;

/**
 * The template of one country: its levels from the widest to the smallest, and the fields of an address there.
 *
 * `state` of a level keeps three answers apart: `listed` (there are places to choose from), `not_here` (the country has such a level and our data does not
 * hold it, so it is written by hand) and `none` (the country has no such level). `use` of a level or field is `required`, `optional` or `hidden`.
 */
final readonly class CountryForm
{
    /**
     * @param list<array{code: string, names: array<string, string>, use: string, state: string}> $levels
     * @param list<array{code: string, names: array<string, string>, use: string}> $fields
     * @param list<string> $languages
     */
    public function __construct(
        public string $country,
        public array $levels,
        public array $fields,
        public array $languages = [],
        public ?string $callingCode = null,
        public ?string $postalFormat = null,
        public ?string $postalPattern = null,
        public ?string $release = null,
    ) {
    }
}
