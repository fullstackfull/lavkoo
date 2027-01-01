<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Models\ChannelStatementSource;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Odoo\Channels\MovementGroup;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\FiguresOfAStatement;
use App\Services\Payments\StatementSheet;

/**
 * Reads the statement of a source out of a file and writes nothing down.
 *
 * An amount is read once: where a row says a net amount and what it is made of, the parts are taken, and what they do not explain is a line of its own that is
 * set aside. A figure, a day or a sign that could mean two things refuses the file and names its lines.
 */
final class StatementReader
{
    public const MOST_LINES = 20000;

    /** How a source writes what it takes. */
    public const COSTS_BELOW_NOUGHT = 'minus';
    public const COSTS_ABOVE_NOUGHT = 'plus';

    private const LINES_NAMED_IN_A_REFUSAL = 10;

    private const AMOUNTS_OF_A_ROW = ['total', 'debit', 'credit', 'payable', 'tax_inside'];

    /** The groups whose written figure may stand for something that is taken from the shop. */
    private const TAKEN = [MovementGroup::Fee, MovementGroup::Tax, MovementGroup::Discount, MovementGroup::Refund, MovementGroup::Held];

    public function __construct(private readonly StatementTemplates $templates, private readonly KindsOfMovements $kinds, private readonly WhatAFileNeeds $needs)
    {
    }

    /** @param array{number?: ?string, from?: ?string, until?: ?string, payable?: ?string, payout?: ?string, paid_on?: ?string, names?: array<string, ?string>} $told what stands on the paper beside the file */
    public function read(ChannelStatementSource $source, string $file, array $told = []): ReadFile
    {
        $template = $this->templates->of($source->template);
        $columns = $this->needs->columnsOf(template: $template, named: array_filter($told['names'] ?? []) + ($source->names_of_columns ?? []));
        $firstRows = StatementSheet::firstRows($file);
        $header = $this->headerIn(rows: $firstRows, columns: $columns, template: $template);
        $sha = (string) hash_file('sha256', $file);
        if ($header === null) {
            $names = $this->namesIn($firstRows);
            $found = array_keys(array_filter($columns, static fn (array $known): bool => array_intersect($known, $names) !== []));
            $lacking = $this->needs->lacking(template: $template, columns: $columns, found: $found);

            return new ReadFile([], [], $names, [translate('no_line_of_the_sheet_names_these_columns_write_what_the_source_calls_them') . ($lacking === [] ? '' : ': ' . implode(', ', $lacking))], [], $sha, $sha);
        }

        // Where no settled amount stands beside it, this name is the settled one.
        $hasSettled = array_intersect(array_diff($columns['sale'] ?? [], [StatementTemplates::MAY_BE_THE_ORIGINAL]), $header['names']) !== [];
        foreach (isset($columns['original_amount']) ? [$hasSettled ? 'sale' : 'original_amount'] : [] as $field) {
            $columns[$field] = array_values(array_diff($columns[$field] ?? [], [StatementTemplates::MAY_BE_THE_ORIGINAL]));
        }
        $needed = array_filter($header['fields'], static fn (string $field): bool => array_intersect($columns[$field], $header['names']) !== []);

        $sheet = StatementSheet::read(file: $file, columns: $columns, needed: array_values($needed));
        $rows = $sheet['lines'] ?? [];
        $names = array_filter($sheet['names'] ?? []);
        $unused = array_values(array_diff($header['names'], $names));
        $lacking = $this->needs->lacking(template: $template, columns: $columns, found: array_keys($names));
        if ($lacking !== []) {
            return new ReadFile([], $names, $unused, [translate('the_file_is_of_another_shape_it_lacks') . ': ' . implode(', ', $lacking)], [], $sha, $sha);
        }
        if ($rows === []) {
            return new ReadFile([], $names, $unused, [translate('the_sheet_has_no_lines')], [], $sha, $sha);
        }
        if (count($rows) > self::MOST_LINES) {
            return new ReadFile([], $names, $unused, [translate('the_sheet_is_too_long_split_it') . ' ' . number_format(self::MOST_LINES)], [], $sha, $sha);
        }

        return $this->inOrder(source: $source, template: $template, rows: $rows, told: $told, names: $names, unused: $unused, sha: $sha);
    }

    /**
     * The first row that names an amount and at least one more column.
     *
     * @param list<list<string|null>> $rows
     * @return array{fields: list<string>, names: list<string>}|null
     */
    private function headerIn(array $rows, array $columns, StatementTemplate $template): ?array
    {
        $amounts = ['total', 'debit', 'credit', ...array_keys($template->amounts)];
        foreach ($rows as $row) {
            $names = array_values(array_filter(array_map(static fn (?string $cell): string => StatementSheet::nameOf((string) $cell), $row)));
            $fields = array_keys(array_filter($columns, static fn (array $known): bool => array_intersect($known, $names) !== []));
            if (count($fields) > 1 && array_intersect($fields, $amounts) !== []) {
                return ['fields' => $fields, 'names' => $names];
            }
        }

        return null;
    }

    /** @param list<list<string|null>> $rows @return list<string> */
    private function namesIn(array $rows): array
    {
        $widest = array_reduce($rows, static fn (array $widest, array $row): array => count(array_filter($row)) > count(array_filter($widest)) ? $row : $widest, []);

        return array_values(array_filter(array_map(static fn (?string $cell): string => StatementSheet::nameOf((string) $cell), $widest)));
    }

    /**
     * @param list<array<string, string|int>> $rows
     * @param array<string, mixed> $told
     */
    private function inOrder(ChannelStatementSource $source, StatementTemplate $template, array $rows, array $told, array $names, array $unused, string $sha): ReadFile
    {
        $currency = $source->currency;
        $amountFields = [...self::AMOUNTS_OF_A_ROW, ...array_keys($template->amounts)];
        $figures = new FiguresOfAStatement(lines: $this->cellsOf(rows: $rows, fields: $amountFields, currency: $currency));
        $days = new DaysOfAStatement(written: $this->daysOf($rows));

        $refused = ['figures' => [], 'days' => [], 'currency' => [], 'number' => []];
        $read = [];
        foreach ($rows as $row) {
            $line = (int) $row['line'];
            foreach (array_intersect($amountFields, array_keys($row)) as $field) {
                $cell = self::figureIn((string) $row[$field]);
                $row[$field] = $cell === '' ? null : $figures->amountOf(written: $cell, currency: $currency);
                if ($cell !== '' && $row[$field] === null) {
                    $refused['figures'][] = $line;
                }
            }
            $row = $this->withTheOriginal(row: $row, currency: $currency);
            if ($row === null) {
                $refused['figures'][] = $line;

                continue;
            }
            foreach (['date', 'from', 'until', 'paid_on'] as $field) {
                $cell = trim((string) ($row[$field] ?? ''));
                $row[$field] = $cell === '' ? null : $days->dayOf($cell);
                if ($cell !== '' && $row[$field] === null) {
                    $refused['days'][] = $line;
                }
            }
            if (trim((string) ($row['currency'] ?? '')) !== '' && CurrencyCode::canonical((string) $row['currency']) !== $currency) {
                $refused['currency'][] = $line;
            }
            $row['is_numbered_there'] = trim((string) ($row['number'] ?? '')) !== '';
            $row['number'] = $row['is_numbered_there'] ? trim((string) $row['number']) : trim((string) ($told['number'] ?? ''));
            if ($row['number'] === '') {
                $refused['number'][] = $line;
            }
            $read[] = $row;
        }

        $refusals = $this->inWords($refused, $currency);
        if ($refusals !== []) {
            return new ReadFile([], $names, $unused, $refusals, [], $sha, $sha);
        }

        $costs = $source->costs_are_written ?? $this->howCostsAreWritten(rows: $read, template: $template, source: $source, told: $told);
        if ($costs === null) {
            return new ReadFile([], $names, $unused, [translate('the_file_does_not_show_whether_what_is_taken_stands_above_or_below_nought_say_it_for_this_source')], [], $sha, $sha);
        }

        $statements = $this->statementsOf(rows: $read, template: $template, source: $source, costs: $costs, told: $told);

        return new ReadFile($statements, $names, $unused, $statements === [] ? [translate('the_sheet_has_no_lines')] : [], $this->unknownIn($statements), $this->contentKeyOf($statements), $sha);
    }

    /**
     * What the customer paid in another currency, and the payer's rate. The settled amount is the only one that is counted.
     *
     * @return array<string, mixed>|null null where it is not clear what one of them means
     */
    private function withTheOriginal(array $row, string $currency): ?array
    {
        [$written, $of, $rate] = array_map(static fn (string $field): string => trim((string) ($row[$field] ?? '')), ['original_amount', 'original_currency', 'provider_rate']);
        $original = CurrencyCode::canonical($of);
        $row = ['original_amount' => null, 'original_currency' => null, 'provider_rate' => null] + $row;
        // An amount without its currency says nothing.
        if ($of === '' || ($original === $currency && $rate === '')) {
            return $row;
        }
        $amount = $written === '' ? null : (new FiguresOfAStatement(lines: [['written' => self::figureIn($written), 'currency' => (string) $original]]))->amountOf(written: self::figureIn($written), currency: (string) $original);
        $isRateClear = $rate === '' || preg_match('/^\d{1,10}(\.\d{1,10})?$|^\d{1,10},(\d{1,2}|\d{4,10})$/', $rate) === 1;
        if ($original === null || ($written !== '' && $amount === null) || !$isRateClear) {
            return null;
        }

        return ['original_amount' => $amount, 'original_currency' => $original, 'provider_rate' => $rate === '' ? null : str_replace(',', '.', $rate)] + $row;
    }

    /** @return iterable<array{written: string, currency: string}> */
    private function cellsOf(array $rows, array $fields, string $currency): iterable
    {
        foreach ($rows as $row) {
            foreach ($fields as $field) {
                if (($row[$field] ?? '') !== '') {
                    yield ['written' => self::figureIn((string) $row[$field]), 'currency' => $currency];
                }
            }
        }
    }

    /** @return iterable<string> */
    private function daysOf(array $rows): iterable
    {
        foreach ($rows as $row) {
            foreach (['date', 'from', 'until', 'paid_on'] as $field) {
                yield (string) ($row[$field] ?? '');
            }
        }
    }

    /** Books write what is taken as (12.50) or 12.50- too. */
    private static function figureIn(string $written): string
    {
        $written = trim(str_replace("\u{2212}", '-', $written));

        return (string) preg_replace(['/^\((.+)\)$/', '/^([^-]+)-$/'], '-$1', $written);
    }

    /** @param array<string, list<int>> $refused @return list<string> */
    private function inWords(array $refused, string $currency): array
    {
        $words = [
            'figures' => translate('it_is_not_clear_what_the_figures_of_these_lines_mean'),
            'days' => translate('it_is_not_clear_which_day_these_lines_mean'),
            'currency' => translate('these_lines_are_in_another_currency_than_the_source') . ' (' . $currency . ')',
            'number' => translate('the_file_does_not_name_its_statement_write_its_number'),
        ];
        $found = array_filter($refused);

        return array_values(array_map(
            static fn (string $why, array $lines): string => $why === 'number' ? $words[$why] : $words[$why] . ': ' . implode(', ', array_slice(array_unique($lines), 0, self::LINES_NAMED_IN_A_REFUSAL)),
            array_keys($found),
            $found,
        ));
    }

    /**
     * Told by the file itself: by the net amounts of its rows, by the total of the paper, or by a cost that stands below nought. Null where neither shows it.
     *
     * @param array<string, mixed> $told
     */
    private function howCostsAreWritten(array $rows, StatementTemplate $template, ChannelStatementSource $source, array $told): ?string
    {
        if ($template->feesTurnWithTheRow) {
            return self::COSTS_ABOVE_NOUGHT;
        }

        $adds = [self::COSTS_BELOW_NOUGHT => 0, self::COSTS_ABOVE_NOUGHT => 0];
        $below = $above = $isSaidByTheRow = false;
        foreach ($rows as $row) {
            $parts = $this->partsOf(row: $row, template: $template, costs: self::COSTS_BELOW_NOUGHT);
            $total = $this->totalOf($row);
            [$kind] = $this->kinds->of(label: $this->labelOf($row), template: $template, decided: $source->decided_kinds ?? []);
            $written = array_filter(
                [...$parts, ...($parts === [] && $total !== null ? [['kind' => $kind, 'amount' => $total]] : [])],
                static fn (array $part): bool => $part['kind'] !== null && in_array($part['kind']->group(), [MovementGroup::Fee, MovementGroup::Tax], true),
            );
            $isSaidByTheRow = $isSaidByTheRow || ($written !== [] && ($row['total'] ?? null) === null && $parts === []);
            foreach ($written as $part) {
                $below = $below || $part['amount']->isNegative();
                $above = $above || $part['amount']->isPositive();
            }
            if ($written !== [] && $parts !== [] && $total !== null) {
                foreach (array_keys($adds) as $costs) {
                    $sum = Money::sum(array_column($this->partsOf(row: $row, template: $template, costs: $costs), 'amount'));
                    $adds[$costs] += $sum->equals($total) ? 1 : 0;
                }
            }
        }

        if ($adds[self::COSTS_BELOW_NOUGHT] !== $adds[self::COSTS_ABOVE_NOUGHT]) {
            return $adds[self::COSTS_BELOW_NOUGHT] > $adds[self::COSTS_ABOVE_NOUGHT] ? self::COSTS_BELOW_NOUGHT : self::COSTS_ABOVE_NOUGHT;
        }
        // A fee that is given back stands above nought beside those that are taken, so one below nought is enough.
        if ($below || !$above || $isSaidByTheRow) {
            return self::COSTS_BELOW_NOUGHT;
        }
        foreach ([self::COSTS_BELOW_NOUGHT, self::COSTS_ABOVE_NOUGHT] as $costs) {
            $statements = $this->statementsOf(rows: $rows, template: $template, source: $source, costs: $costs, told: $told);
            $stated = array_filter($statements, static fn (ReadStatement $statement): bool => $statement->payableStated !== null);
            if ($stated !== [] && array_filter($stated, static fn (ReadStatement $statement): bool => !$statement->agreesWithThePaper()) === []) {
                return $costs;
            }
        }

        return null;
    }

    private function totalOf(array $row): ?Money
    {
        return match (true) {
            ($row['total'] ?? null) !== null => Money::of($row['total']),
            ($row['debit'] ?? null) !== null || ($row['credit'] ?? null) !== null => Money::of($row['credit'] ?? '0')->abs()->minus(Money::of($row['debit'] ?? '0')->abs()),
            default => null,
        };
    }

    private function labelOf(array $row): string
    {
        return trim(implode(' ', array_filter([trim((string) ($row['label'] ?? '')), trim((string) ($row['label_more'] ?? '')), trim((string) ($row['label_last'] ?? ''))])));
    }

    /** @return list<array{field: string, kind: MovementKind, tax_of: ?MovementKind, amount: Money}> the amounts a row has columns of their own for */
    private function partsOf(array $row, StatementTemplate $template, string $costs): array
    {
        $parts = [];
        foreach ($template->amounts as $field => $means) {
            if (($row[$field] ?? null) === null || Money::of($row[$field])->isZero()) {
                continue;
            }
            $amount = Money::of($row[$field]);
            if ($template->feesTurnWithTheRow && $means[0]->isFee()) {
                $amount = ($this->totalOf($row)?->isNegative() ?? false) ? $amount->abs() : $amount->abs()->negated();
            } elseif ($costs === self::COSTS_ABOVE_NOUGHT && in_array($means[0]->group(), self::TAKEN, true)) {
                $amount = $amount->negated();
            }
            $parts[] = ['field' => $field, 'kind' => $means[0], 'tax_of' => $means[1] ?? null, 'amount' => $amount];
        }

        return $parts;
    }

    /**
     * @param array<string, mixed> $told
     * @return list<ReadStatement>
     */
    private function statementsOf(array $rows, StatementTemplate $template, ChannelStatementSource $source, string $costs, array $told): array
    {
        $papers = [];
        $seen = [];
        foreach ($rows as $row) {
            $number = $row['number'];
            $papers[$number] ??= ['is_numbered_there' => $row['is_numbered_there'], 'movements' => []];
            foreach (['from', 'until', 'paid_on', 'payout', 'payable'] as $field) {
                $papers[$number][$field] ??= ($row[$field] ?? '') === '' ? null : $row[$field];
            }
            foreach ($this->movementsOf(row: $row, template: $template, source: $source, costs: $costs) as $movement) {
                $shape = $movement['shape'];
                $seen[$number][$shape] = ($seen[$number][$shape] ?? -1) + 1;
                unset($movement['shape']);
                $papers[$number]['movements'][] = new ReadMovement(...$movement, alikeKey: hash('sha256', $shape . '#' . $seen[$number][$shape]));
            }
        }

        $isAlone = count($papers) === 1;
        $statements = [];
        foreach ($papers as $number => $paper) {
            if ($paper['movements'] === []) {
                continue;
            }
            $days = array_filter(array_map(static fn (ReadMovement $movement): ?string => $movement->day, $paper['movements']));
            $statements[] = new ReadStatement(
                number: (string) $number,
                isNumberedThere: $paper['is_numbered_there'],
                currency: $source->currency,
                movements: $paper['movements'],
                from: $paper['from'] ?? ($isAlone ? $told['from'] ?? null : null) ?? ($days === [] ? null : min($days)),
                until: $paper['until'] ?? ($isAlone ? $told['until'] ?? null : null) ?? ($days === [] ? null : max($days)),
                paidOn: $paper['paid_on'] ?? ($isAlone ? $told['paid_on'] ?? null : null),
                payout: $paper['payout'] ?? ($isAlone ? $told['payout'] ?? null : null),
                payableStated: $paper['payable'] ?? ($isAlone ? $told['payable'] ?? null : null),
            );
        }

        return $statements;
    }

    /** @return list<array<string, mixed>> */
    private function movementsOf(array $row, StatementTemplate $template, ChannelStatementSource $source, string $costs): array
    {
        $label = $this->labelOf($row);
        [$kind, $taxOf] = $this->kinds->of(label: $label, template: $template, decided: $source->decided_kinds ?? []);
        $parts = $this->partsOf(row: $row, template: $template, costs: $costs);
        $total = $this->totalOf($row);

        if ($total !== null) {
            $rest = $total->minus(Money::sum(array_column($parts, 'amount')));
            $isNamed = $parts === [] || !in_array($kind, array_column($parts, 'kind'), true);
            if ($parts === [] && $costs === self::COSTS_ABOVE_NOUGHT && !$template->feesTurnWithTheRow && $kind !== null && in_array($kind->group(), self::TAKEN, true) && ($row['total'] ?? null) !== null) {
                $rest = $rest->negated();
            }
            if (!$rest->isZero()) {
                $parts[] = ['field' => '', 'kind' => $isNamed ? $kind : null, 'tax_of' => $isNamed ? $taxOf : null, 'amount' => $rest];
            }
        }

        $cell = static fn (string $field): ?string => trim((string) ($row[$field] ?? '')) === '' ? null : mb_substr(trim((string) $row[$field]), 0, 191);
        $day = $row['date'] ?? null;

        $carriesTheOriginal = $this->partOfTheCustomer($parts);

        return array_map(function (array $part, int $at) use ($row, $label, $cell, $day, $source, $carriesTheOriginal): array {
            $words = trim($label . ($part['field'] === '' ? '' : ' ' . str_replace('_', ' ', $part['field'])));
            $fact = [
                'line' => (int) $row['line'], 'number' => $row['number'], 'label' => mb_substr($words === '' ? '-' : $words, 0, 191), 'amount' => $part['amount']->toStorage(), 'currency' => $source->currency,
                'kind' => $part['kind'], 'taxOf' => $part['tax_of'], 'day' => $day, 'order' => $cell('order'), 'package' => $cell('package'), 'item' => $cell('item'), 'sku' => $cell('sku'),
                'fulfilledBy' => self::whoFulfils($cell('fulfilled_by')),
                'fundedBy' => $part['kind'] !== MovementKind::Discount ? null : self::whoPays($cell('funded_by')) ?? (str_starts_with($part['field'], 'channel_') ? 'channel' : $this->kinds->funderIn($label)),
                'taxInside' => count(array_filter([$row['tax_inside'] ?? null])) === 1 && $part['field'] === '' ? Money::of($row['tax_inside'])->toStorage() : null,
                'payout' => $cell('payout'),
            ] + ($at !== $carriesTheOriginal ? [] : [
                'originalCurrency' => $row['original_currency'] ?? null, 'originalAmount' => $row['original_amount'] ?? null, 'providerRate' => $row['provider_rate'] ?? null,
            ]);

            return $fact + ['shape' => implode("\x1F", [$fact['order'], $fact['package'], $fact['item'], $fact['sku'], $day, KindsOfMovements::nameOf($words), $fact['amount'], $fact['currency'],
                ...(isset($fact['originalCurrency']) ? [$fact['originalCurrency'], $fact['originalAmount']] : [])])];
        }, $parts, array_keys($parts));
    }

    /** One amount of a row is what the customer paid or got back; the fees beside it are not. @param list<array{kind: ?MovementKind}> $parts */
    private function partOfTheCustomer(array $parts): ?int
    {
        foreach ($parts as $at => $part) {
            if ($part['kind'] === null || !in_array($part['kind']->group(), [MovementGroup::Fee, MovementGroup::Tax, MovementGroup::Held, MovementGroup::Transfer], true)) {
                return $at;
            }
        }

        return null;
    }

    private static function whoFulfils(?string $written): ?string
    {
        return match (true) {
            $written === null => null,
            preg_match('/^(afn|fba|fbn|fbt|amazon|noon|trendyol|channel)\b/i', $written) === 1 => 'channel',
            preg_match('/^(mfn|fbm|fbp|merchant|seller|partner|directship)\b/i', $written) === 1 => 'seller',
            default => null,
        };
    }

    private static function whoPays(?string $written): ?string
    {
        return match (true) {
            $written === null => null,
            preg_match('/^(amazon|noon|trendyol|platform|marketplace|channel)\b/i', $written) === 1 => 'channel',
            preg_match('/^(merchant|seller|partner|vendor)\b/i', $written) === 1 => 'seller',
            default => null,
        };
    }

    /** @param list<ReadStatement> $statements @return array<string, int> */
    private function unknownIn(array $statements): array
    {
        $unknown = [];
        foreach ($statements as $statement) {
            foreach ($statement->movements as $movement) {
                if ($movement->kind === null) {
                    $unknown[$movement->label] = ($unknown[$movement->label] ?? 0) + 1;
                }
            }
        }

        return $unknown;
    }

    /** @param list<ReadStatement> $statements */
    private function contentKeyOf(array $statements): string
    {
        $keys = [];
        foreach ($statements as $statement) {
            foreach ($statement->movements as $movement) {
                $keys[] = $movement->alikeKey;
            }
        }
        sort($keys);

        return hash('sha256', implode('', $keys));
    }
}
