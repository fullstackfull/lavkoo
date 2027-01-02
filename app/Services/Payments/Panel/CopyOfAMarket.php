<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Data\SettingsContent;

/**
 * Carries the order, the names and what is hidden from one market to another. No account, company or key goes with them: a gateway with no account in the
 * other market is not offered there by this, and the page says so.
 */
final class CopyOfAMarket
{
    public function __construct(private readonly MarketsOfTheShop $markets)
    {
    }

    /** What the rows of one market would be in the other. The rows of the other market that the first has no word on stay. */
    public function made(SettingsContent $content, string $from, string $to): SettingsContent
    {
        foreach ($this->rowsOf(content: $content, market: $from) as $row) {
            $content = $content->with(
                section: SettingsContent::OFFERS,
                key: SettingsContent::offerKey(gateway: $row['gateway'], market: $to, currency: $this->currencyThere(currency: $row['currency'], from: $from, to: $to), channel: $row['channel']),
                row: ['on' => $row['on'], 'position' => $row['position'], 'is_default' => $row['is_default'], 'name_ar' => $row['name_ar'], 'name_en' => $row['name_en']],
            );
        }

        foreach (array_filter($content->places, static fn (array $row): bool => $row['market'] === $from) as $row) {
            $content = $content->with(section: SettingsContent::PLACES, key: SettingsContent::placeKey(kind: $row['kind'], programme: $row['programme'], market: $to), row: ['position' => $row['position']]);
        }

        return $content;
    }

    /** @return array<string, array<string, mixed>> */
    public function rowsOf(SettingsContent $content, string $market): array
    {
        return array_filter($content->offers, static fn (array $row): bool => $row['market'] === $market);
    }

    /** A rule for the money of the one market is a rule for the money of the other. */
    private function currencyThere(string $currency, string $from, string $to): string
    {
        $markets = $this->markets->all();

        return $currency !== SettingsContent::EVERY && $currency === ($markets[$from]->currency ?? null) ? $markets[$to]->currency : $currency;
    }
}
