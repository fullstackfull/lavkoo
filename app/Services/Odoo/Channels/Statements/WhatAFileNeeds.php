<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Models\ChannelStatementSource;
use App\Services\Odoo\Channels\InWords;
use App\Services\Payments\StatementSheet;

/** Which columns the file of a source must have, which ones help, and an invented example: for a person, and for the support of the channel. */
final class WhatAFileNeeds
{
    private const ON_EVERY_LINE = ['number' => 'ST-1001', 'date' => '2027-01-04', 'order' => 'ORDER-1', 'currency' => ''];

    public function __construct(private readonly StatementTemplates $templates)
    {
    }

    /** @return array{needed: list<list<array{field: string, names: list<string>}>>, helpful: list<array{field: string, names: list<string>}>} of a needed group any one is enough */
    public function of(ChannelStatementSource $source): array
    {
        $template = $this->templates->of($source->template);
        $columns = $this->columnsOf(template: $template, named: $source->names_of_columns ?? []);
        $shown = static fn (string $field): array => ['field' => $field, 'names' => $columns[$field]];
        $needed = array_merge(...$template->needs);

        return [
            'needed' => array_map(static fn (array $group): array => array_map($shown, $group), $template->needs),
            'helpful' => array_map($shown, array_values(array_diff(array_keys($columns), $needed))),
        ];
    }

    /** @param array<string, ?string> $named @return array<string, list<string>> what the person called a column takes the place of its usual names */
    public function columnsOf(StatementTemplate $template, array $named): array
    {
        $columns = $template->columns;
        foreach ($named as $field => $name) {
            if (trim((string) $name) !== '') {
                $columns[$field] = [StatementSheet::nameOf((string) $name)];
            }
        }

        return array_filter($columns);
    }

    /**
     * @param array<string, list<string>> $columns
     * @param list<string> $found the fields the sheet has
     * @return list<string> each needed column that is not there, in words and by the name it is looked for
     */
    public function lacking(StatementTemplate $template, array $columns, array $found): array
    {
        $lacking = array_filter($template->needs, static fn (array $group): bool => array_intersect($group, $found) === []);

        return array_values(array_map(static fn (array $group): string => implode(' / ', array_map(
            static fn (string $field): string => InWords::column($field) . ' (' . ($columns[$field][0] ?? $field) . ')',
            $group,
        )), $lacking));
    }

    /** @return list<list<string>> the names of the columns, then the invented lines */
    public function example(ChannelStatementSource $source): array
    {
        $template = $this->templates->of($source->template);
        $columns = $this->columnsOf(template: $template, named: $source->names_of_columns ?? []);
        $lines = array_map(static fn (array $line): array => $line + ['currency' => $source->currency] + self::ON_EVERY_LINE, $template->example);
        $fields = array_values(array_intersect(array_keys($columns), array_keys(array_merge(...$lines))));

        return [
            // A spreadsheet takes a cell that begins so for a formula.
            array_map(static fn (string $field): string => ltrim($columns[$field][0], '=+-@'), $fields),
            ...array_map(static fn (array $line): array => array_map(static fn (string $field): string => $line[$field] ?? '', $fields), $lines),
        ];
    }
}
