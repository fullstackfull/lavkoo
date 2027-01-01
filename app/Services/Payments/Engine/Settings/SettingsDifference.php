<?php

namespace App\Services\Payments\Engine\Settings;

/** What one document says otherwise than another, row by row and column by column, for a person to read before they publish. */
final class SettingsDifference
{
    public const ADDED = 'added';

    public const CHANGED = 'changed';

    public const TAKEN_OUT = 'taken_out';

    /**
     * @param array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>} $before
     * @param array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>} $after
     * @return list<array{part: string, kind: string, row: array<string, mixed>, columns: array<string, array{mixed, mixed}>}> `columns`: name => [before, after]
     */
    public static function between(array $before, array $after): array
    {
        $changes = [];
        foreach (['assignments' => SettingsDocument::ASSIGNMENT_KEY, 'offers' => SettingsDocument::OFFER_KEY, 'accounts' => SettingsDocument::ACCOUNT_KEY, 'ways' => SettingsDocument::WAY_KEY, 'places' => SettingsDocument::PLACE_KEY] as $part => $key) {
            $name = static fn (array $row): string => SettingsDocument::nameOf(row: $row, key: $key);
            $old = array_column(array_map(static fn (array $row): array => [$name($row), $row], $before[$part] ?? []), 1, 0);
            $new = array_column(array_map(static fn (array $row): array => [$name($row), $row], $after[$part] ?? []), 1, 0);
            foreach ($new as $at => $row) {
                $columns = self::columns(before: $old[$at] ?? [], after: $row);
                if ($columns !== []) {
                    $changes[] = ['part' => $part, 'kind' => isset($old[$at]) ? self::CHANGED : self::ADDED, 'row' => $row, 'columns' => $columns];
                }
            }
            foreach (array_diff_key($old, $new) as $row) {
                // An assignment that is off is as good as not there, and stays only because payments point at it. An account nobody names stays as it is.
                if (in_array($part, ['offers', 'ways', 'places'], true) || ($part === 'assignments' && $row['is_on'])) {
                    $changes[] = ['part' => $part, 'kind' => self::TAKEN_OUT, 'row' => $row, 'columns' => []];
                }
            }
        }

        return $changes;
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after @return array<string, array{mixed, mixed}> */
    private static function columns(array $before, array $after): array
    {
        $changed = [];
        foreach ($after as $column => $value) {
            if (($before[$column] ?? null) !== $value) {
                $changed[$column] = [$before[$column] ?? null, $value];
            }
        }

        return $changed;
    }
}
