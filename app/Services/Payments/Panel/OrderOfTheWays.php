<?php

namespace App\Services\Payments\Panel;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\Data\WayInTheOrder;

/**
 * Two orders of one market that have nothing to do with each other: where the customer finds a way or a programme, and which account carries it first. The
 * page of a provider is left out, because it stands in the order of the gateways.
 */
final class OrderOfTheWays
{
    /** @return list<WayInTheOrder> in the order they are shown; one with no place comes after those that have one */
    public function read(SettingsContent $content, string $market): array
    {
        $carriers = [];
        foreach ($content->ways as $key => $row) {
            if ($row['market'] === $market && $row['plan'] === '' && $row['kind'] !== PaymentMethodKind::HOSTED_PAGE->value && !self::isPartOfItsWay(content: $content, row: $row)) {
                $carriers[$row['kind'] . '|' . $row['programme']][$key] = $row;
            }
        }
        $ways = [];
        foreach ($carriers as $rows) {
            uasort($rows, static fn (array $one, array $other): int => $one['priority'] <=> $other['priority']);
            $one = reset($rows);
            $own = $content->places[SettingsContent::placeKey(kind: $one['kind'], programme: $one['programme'], market: $market)]['position'] ?? null;
            $ofEvery = $content->places[SettingsContent::placeKey(kind: $one['kind'], programme: $one['programme'])]['position'] ?? null;
            $ways[] = new WayInTheOrder(kind: $one['kind'], programme: $one['programme'], position: $own ?? $ofEvery, isOfEveryMarket: $own === null && $ofEvery !== null, carriers: $rows);
        }
        usort($ways, static fn (WayInTheOrder $one, WayInTheOrder $other): int => [$one->position ?? PHP_INT_MAX, $one->name()] <=> [$other->position ?? PHP_INT_MAX, $other->name()]);

        return $ways;
    }

    /**
     * @param array<string, ?int> $positions by the name of the way; what the place of every market says already is not written again
     * @param array<string, int> $priorities by the key of the row that carries it
     */
    public function write(SettingsContent $content, string $market, array $positions, array $priorities): SettingsContent
    {
        foreach ($this->read(content: $content, market: $market) as $way) {
            if (array_key_exists($way->name(), $positions)) {
                $position = $positions[$way->name()];
                $ofEvery = $content->places[SettingsContent::placeKey(kind: $way->kind, programme: $way->programme)]['position'] ?? null;
                $content = $content->with(
                    section: SettingsContent::PLACES,
                    key: SettingsContent::placeKey(kind: $way->kind, programme: $way->programme, market: $market),
                    row: $position === null || $position === $ofEvery ? null : ['position' => $position],
                );
            }
            foreach (array_intersect_key($priorities, $way->carriers) as $key => $priority) {
                $content = $content->with(section: SettingsContent::WAYS, key: $key, row: ['priority' => $priority]);
            }
        }

        return $content;
    }

    /** A bank with a row of its own beside the row of its way is shown inside that way and not by itself. A company that lends always stands by itself. */
    private static function isPartOfItsWay(SettingsContent $content, array $row): bool
    {
        return $row['programme'] !== '' && !PaymentMethodKind::from($row['kind'])->asksForAProgramme()
            && isset($content->ways[SettingsContent::wayKey(assignment: SettingsContent::assignmentOf(way: $row), kind: $row['kind'])]);
    }
}
