<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Data\PlaceInTheOrder;
use App\Services\Payments\Panel\Data\SettingsContent;

/**
 * Reads and writes the order of a market. A row that hides beats every row that shows; for the place and for the one chosen beforehand the row that names
 * more wins, a market before a channel and a channel before a currency.
 */
final class OrderOfTheGateways
{
    private const WEIGHT = ['market' => 4, 'channel' => 2, 'currency' => 1];

    /**
     * @param list<string> $gateways
     * @return list<PlaceInTheOrder> in the order they are shown; one with no place comes after those that have one, by its key
     */
    public function read(SettingsContent $content, array $gateways, string $market, ?string $currency = null, ?string $channel = null): array
    {
        $choice = ['market' => $market, 'currency' => $currency ?? SettingsContent::EVERY, 'channel' => $channel ?? SettingsContent::EVERY];
        $places = array_map(fn (string $gateway): PlaceInTheOrder => $this->placeOf(content: $content, gateway: $gateway, choice: $choice), $gateways);
        usort($places, static fn (PlaceInTheOrder $one, PlaceInTheOrder $other): int => [$one->position ?? PHP_INT_MAX, $one->gateway] <=> [$other->position ?? PHP_INT_MAX, $other->gateway]);

        return $places;
    }

    /**
     * Writes only what differs from what a wider row says already, so a later change of the wider row is still felt.
     *
     * @param array<string, array{position: ?int, on: ?bool}> $rows by gateway; null leaves the answer to the wider row
     */
    public function write(SettingsContent $content, array $rows, ?string $default, string $market, ?string $currency = null, ?string $channel = null): SettingsContent
    {
        $choice = ['market' => $market, 'currency' => $currency ?? SettingsContent::EVERY, 'channel' => $channel ?? SettingsContent::EVERY];

        foreach ($rows as $gateway => $row) {
            $gateway = (string) $gateway;
            $key = SettingsContent::offerKey(gateway: $gateway, market: $market, currency: $currency, channel: $channel);
            $wider = $this->placeOf(content: $content->with(section: SettingsContent::OFFERS, key: $key, row: null), gateway: $gateway, choice: $choice);
            $isDefault = $gateway === $default;

            $content = $content->with(section: SettingsContent::OFFERS, key: $key, row: [
                'on' => $row['on'],
                'position' => $row['position'] === $wider->position ? null : $row['position'],
                'is_default' => $isDefault === $wider->isDefault ? null : $isDefault,
            ]);
        }

        return $content;
    }

    /** @param array{market: string, currency: string, channel: string} $choice */
    private function placeOf(SettingsContent $content, string $gateway, array $choice): PlaceInTheOrder
    {
        $rows = array_filter($content->offers, static fn (array $row): bool => $row['gateway'] === $gateway);
        $wider = array_filter($rows, static fn (array $row): bool => self::covers(row: $row, choice: $choice));
        uasort($wider, static fn (array $one, array $other): int => self::weightOf($other) <=> self::weightOf($one));
        $own = $rows[implode('|', [$gateway, ...array_values($choice)])] ?? [];

        $positioned = self::firstThatSays(rows: $wider, field: 'position');
        $hiding = array_values(array_filter($wider, static fn (array $row): bool => $row['on'] === false))[0] ?? null;

        return new PlaceInTheOrder(
            gateway: $gateway,
            position: $positioned['position'] ?? null,
            isOn: $hiding === null,
            isDefault: self::firstThatSays(rows: $wider, field: 'is_default')['is_default'] ?? false,
            own: $own,
            positionFrom: $positioned === null || $positioned === $own ? null : self::choiceOf($positioned),
            hiddenBy: $hiding === null || $hiding === $own ? null : self::choiceOf($hiding),
            narrower: array_values(array_filter($rows, static fn (array $row): bool => $row !== $own && self::isInside(row: $row, choice: $choice)
                && ($row['position'] !== null || $row['on'] !== null || $row['is_default'] !== null))),
        );
    }

    /** @param array<string, array<string, mixed>> $rows */
    private static function firstThatSays(array $rows, string $field): ?array
    {
        foreach ($rows as $row) {
            if ($row[$field] !== null) {
                return $row;
            }
        }

        return null;
    }

    private static function covers(array $row, array $choice): bool
    {
        return collect($choice)->every(static fn (string $value, string $field): bool => in_array($row[$field], [SettingsContent::EVERY, $value], true));
    }

    private static function isInside(array $row, array $choice): bool
    {
        return collect($choice)->every(static fn (string $value, string $field): bool => $value === SettingsContent::EVERY || $row[$field] === $value);
    }

    private static function weightOf(array $row): int
    {
        return array_sum(array_filter(self::WEIGHT, static fn (string $field): bool => $row[$field] !== SettingsContent::EVERY, ARRAY_FILTER_USE_KEY));
    }

    /** @return array{market: string, currency: string, channel: string} */
    private static function choiceOf(array $row): array
    {
        return ['market' => $row['market'], 'currency' => $row['currency'], 'channel' => $row['channel']];
    }
}
