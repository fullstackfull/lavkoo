<?php

namespace App\Services\Odoo\Taxes\Who;

/** What was found in the pages of the channels and the authorities about who pays. It is shown beside an option with its source and its day, and nothing reads it to decide. */
class WhoPaysSuggestions
{
    private const FILE = 'data/odoo/tax-who-pays.json';

    /** @return list<array<string, string|null>> */
    public function ofAChannel(string $country, string $channel): array
    {
        return array_values(array_filter($this->of(about: TaxAnswers::COLLECTOR, country: $country), static fn (array $row): bool => $row['channel'] === $channel));
    }

    /** @return list<array<string, string|null>> */
    public function of(string $about, string $country): array
    {
        return array_values(array_filter($this->all(), static fn (array $row): bool => $row['about'] === $about && $row['country'] === $country));
    }

    /** @return list<string> */
    public function countries(): array
    {
        return array_values(array_unique(array_column($this->all(), 'country')));
    }

    /** @return list<array<string, string|null>> */
    public function all(): array
    {
        return json_decode((string) file_get_contents(resource_path(self::FILE)), true, flags: JSON_THROW_ON_ERROR)['rows'];
    }
}
