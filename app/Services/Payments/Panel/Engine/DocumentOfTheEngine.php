<?php

namespace App\Services\Payments\Panel\Engine;

use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Panel\Data\SettingsContent;

/**
 * The settings of the panel as the document of the engine, and back. An empty word of the engine is the panel's "every one".
 *
 * The engine offers a gateway only in a market that has a row of its own, asks that row alone whether it is a trial, and asks the narrowest row alone for the
 * names and for the one chosen beforehand. The panel says each of these once, in the widest place, so they are written out here for every row they reach.
 */
final class DocumentOfTheEngine
{
    private const WEIGHT = ['market' => 4, 'channel' => 2, 'currency' => 1];

    /** What of an assignment no page of the panel writes, so a publishing leaves it as it stands. */
    private const OF_OTHERS = ['settlement_currency', 'contract_reference', 'branch_code'];

    private const START_OF_DAY = ' 00:00:00';

    private const END_OF_DAY = ' 23:59:59';

    public function __construct(private readonly SettingsDocument $documents)
    {
    }

    /**
     * @param array<int, string> $gateways the gateway of each account
     * @param array{assignments: list<array<string, mixed>>} $inForce what another part wrote on an assignment stays on it
     * @return array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>}
     */
    public function written(SettingsContent $content, array $gateways, array $inForce): array
    {
        $kept = [];
        foreach ($inForce['assignments'] as $row) {
            $kept[SettingsDocument::nameOf(row: $row, key: SettingsDocument::ASSIGNMENT_KEY)] = array_intersect_key($row, array_flip(self::OF_OTHERS));
        }

        return $this->documents->written(document: [
            'accounts' => array_map(
                static fn (int $id, array $row): array => ['account_id' => $id, 'is_on' => $row['on']],
                array_keys($switched = array_intersect_key($content->accounts, $gateways)),
                $switched,
            ),
            'assignments' => array_map(static fn (string $key, array $row): array => [
                'account_id' => $row['account'],
                'gateway' => $gateways[$row['account']] ?? '',
                'market' => $row['market'],
                'company_id' => $row['company'],
                'currency' => $row['currency'],
                'channels' => $row['channels'],
                'methods' => $row['methods'],
                'order_countries' => $row['countries'],
                'products' => $row['products'],
                'closed_categories' => $row['closed'],
                'min_amount' => $row['min'],
                'max_amount' => $row['max'],
                'priority' => $row['priority'],
                'is_on' => $row['on'],
                'starts_at' => $row['from'] === null ? null : self::day(moment: $row['from']) . self::START_OF_DAY,
                'ends_at' => $row['until'] === null ? null : self::day(moment: $row['until']) . self::END_OF_DAY,
            ] + ($kept[$key] ?? []), array_keys($content->assignments), $content->assignments),
            'offers' => array_map(fn (array $row): array => $this->offer(row: $row, offers: $content->offers), $this->rowsTheEngineAsks(content: $content, gateways: $gateways)),
            'ways' => array_map(static fn (array $row): array => [
                'account_id' => $row['account'],
                'market' => $row['market'],
                'company_id' => $row['company'],
                'currency' => $row['currency'],
                'min_amount' => $row['min'],
                'max_amount' => $row['max'],
            ] + $row, array_values($content->ways)),
            'places' => array_map(static fn (array $row): array => ['market' => self::word(said: $row['market'])] + $row, array_values($content->places)),
        ]);
    }

    /** @param array<string, mixed> $document @param array<int, bool> $accounts which are on */
    public function read(array $document, array $accounts): SettingsContent
    {
        $assignments = $offers = $ways = $places = [];
        foreach ($document['assignments'] as $row) {
            $assignments[SettingsDocument::nameOf(row: $row, key: SettingsDocument::ASSIGNMENT_KEY)] = [
                'on' => $row['is_on'],
                'priority' => $row['priority'],
                'channels' => $row['channels'],
                'methods' => $row['methods'],
                'countries' => $row['order_countries'] ?? [],
                'products' => $row['products'] ?? [],
                'closed' => $row['closed_categories'] ?? [],
                'min' => $row['min_amount'],
                'max' => $row['max_amount'],
                'from' => $row['starts_at'] === null ? null : self::day(moment: $row['starts_at']),
                'until' => $row['ends_at'] === null ? null : self::day(moment: $row['ends_at']),
            ];
        }
        foreach ($document['offers'] as $row) {
            $offers[self::offerKey(row: $row)] = self::placeOf(row: $row) + [
                'on' => $row['is_on'],
                'position' => $row['position'],
                'is_default' => $row['is_default'],
                'name_ar' => $row['names']['ar'] ?? null,
                'name_en' => $row['names']['en'] ?? null,
                'environment' => $row['environment'],
            ];
        }

        foreach ($document['ways'] ?? [] as $row) {
            $ways[SettingsDocument::nameOf(row: $row, key: SettingsDocument::WAY_KEY)] = ['min' => $row['min_amount'], 'max' => $row['max_amount']] + $row;
        }
        foreach ($document['places'] ?? [] as $row) {
            $places[self::placeKey(row: $row)] = ['position' => $row['position']];
        }

        return SettingsContent::fromArray([
            SettingsContent::ACCOUNTS => array_map(static fn (bool $isOn): array => ['on' => $isOn], $accounts),
            SettingsContent::ASSIGNMENTS => $assignments,
            SettingsContent::OFFERS => array_map(static fn (array $row): array => self::withoutWhatAWiderOneSays(row: $row, offers: $offers), $offers),
            SettingsContent::WAYS => $ways,
            SettingsContent::PLACES => $places,
        ]);
    }

    /** Which accounts a document switches on and off. @param array{accounts?: list<array{account_id: int, is_on: bool}>} $document @return array<int, bool> */
    public static function switchesOf(array $document): array
    {
        return array_column($document['accounts'] ?? [], 'is_on', 'account_id');
    }

    /** The key of the panel for a place of the engine's document, such as `assignments.3`. @return array{section: string, key: string} */
    public static function rowAt(array $document, string $place): array
    {
        [$part, $at] = explode('.', $place);
        $row = $document[$part][(int) $at];

        return match ($part) {
            'accounts' => ['section' => SettingsContent::ACCOUNTS, 'key' => (string) $row['account_id']],
            'assignments' => ['section' => SettingsContent::ASSIGNMENTS, 'key' => SettingsDocument::nameOf(row: $row, key: SettingsDocument::ASSIGNMENT_KEY)],
            'ways' => ['section' => SettingsContent::WAYS, 'key' => SettingsDocument::nameOf(row: $row, key: SettingsDocument::WAY_KEY)],
            'places' => ['section' => SettingsContent::PLACES, 'key' => self::placeKey(row: $row)],
            default => ['section' => SettingsContent::OFFERS, 'key' => self::offerKey(row: $row)],
        };
    }

    /** Those the panel wrote, and the row of every market an account serves the gateway in. @return list<array<string, mixed>> */
    private function rowsTheEngineAsks(SettingsContent $content, array $gateways): array
    {
        $rows = $content->offers;
        $silent = ['on' => null, 'position' => null, 'is_default' => null, 'name_ar' => null, 'name_en' => null, 'environment' => null];
        foreach ($content->assignments as $assignment) {
            $gateway = $gateways[$assignment['account']] ?? null;
            if ($assignment['on'] && $gateway !== null) {
                $rows[SettingsContent::offerKey(gateway: $gateway, market: $assignment['market'])] ??= [
                    'gateway' => $gateway, 'market' => $assignment['market'], 'currency' => SettingsContent::EVERY, 'channel' => SettingsContent::EVERY,
                ] + $silent;
            }
        }

        return array_values($rows);
    }

    /** @param array<string, array<string, mixed>> $offers */
    private function offer(array $row, array $offers): array
    {
        $reaching = self::reaching(row: $row, offers: $offers);
        $says = static fn (string $field): mixed => self::said(field: $field, rows: $reaching);
        $hasANameOfItsOwn = $row['name_ar'] !== null || $row['name_en'] !== null;
        $isOfAMarket = $row['market'] !== SettingsContent::EVERY && self::weightOf($row) === self::WEIGHT['market'];

        return [
            'gateway' => $row['gateway'],
            'market' => self::word(said: $row['market']),
            'currency' => self::word(said: $row['currency']),
            'channel' => self::word(said: $row['channel']),
            'is_on' => $row['on'] !== false,
            'environment' => $isOfAMarket ? $says('environment') : $row['environment'],
            'names' => $hasANameOfItsOwn ? array_filter(['ar' => $says('name_ar'), 'en' => $says('name_en')]) : [],
            'position' => $row['position'],
            'is_default' => (bool) $says('is_default'),
        ];
    }

    /** So that a word changed for every market later still reaches the market it was written out for. @param array<string, array<string, mixed>> $offers */
    private static function withoutWhatAWiderOneSays(array $row, array $offers): array
    {
        $wider = array_filter(self::reaching(row: $row, offers: $offers), static fn (array $one): bool => self::weightOf($one) < self::weightOf($row));
        foreach (['name_ar', 'name_en', 'environment'] as $field) {
            $row[$field] = $row[$field] === self::said(field: $field, rows: $wider) ? null : $row[$field];
        }
        $row['is_default'] = $row['is_default'] === (self::said(field: 'is_default', rows: $wider) ?? false) ? null : $row['is_default'];

        return $row;
    }

    /** The rows that speak of whatever this one speaks of, itself among them, the narrowest first. @param array<string, array<string, mixed>> $offers */
    private static function reaching(array $row, array $offers): array
    {
        $reaching = array_filter($offers, static fn (array $wider): bool => $wider['gateway'] === $row['gateway']
            && collect(self::WEIGHT)->keys()->every(static fn (string $field): bool => in_array($wider[$field], [SettingsContent::EVERY, $row[$field]], true)));
        uasort($reaching, static fn (array $one, array $other): int => self::weightOf($other) <=> self::weightOf($one));

        return $reaching;
    }

    /** @param array<string, array<string, mixed>> $rows the narrowest first */
    private static function said(string $field, array $rows): mixed
    {
        return collect($rows)->pluck($field)->first(static fn (mixed $said): bool => $said !== null);
    }

    /** @return array{gateway: string, market: string, currency: string, channel: string} */
    private static function placeOf(array $row): array
    {
        return ['gateway' => $row['gateway']] + array_map(
            static fn (string $said): string => $said === '' ? SettingsContent::EVERY : $said,
            ['market' => $row['market'], 'currency' => $row['currency'], 'channel' => $row['channel']],
        );
    }

    private static function offerKey(array $row): string
    {
        return SettingsContent::offerKey(gateway: $row['gateway'], market: $row['market'] ?: null, currency: $row['currency'] ?: null, channel: $row['channel'] ?: null);
    }

    private static function placeKey(array $row): string
    {
        return SettingsContent::placeKey(kind: $row['kind'], programme: $row['programme'], market: $row['market'] ?: SettingsContent::EVERY);
    }

    private static function weightOf(array $row): int
    {
        return array_sum(array_filter(self::WEIGHT, static fn (string $field): bool => $row[$field] !== SettingsContent::EVERY, ARRAY_FILTER_USE_KEY));
    }

    private static function word(string $said): string
    {
        return $said === SettingsContent::EVERY ? '' : $said;
    }

    private static function day(string $moment): string
    {
        return substr($moment, 0, 10);
    }
}
