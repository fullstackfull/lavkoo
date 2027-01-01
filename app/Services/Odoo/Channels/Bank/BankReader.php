<?php

namespace App\Services\Odoo\Channels\Bank;

use App\Models\ChannelBankAccount;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\Statements\DaysOfAStatement;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\FiguresOfAStatement;
use App\Services\Payments\StatementSheet;

/** Reads the lines of a bank out of its file. It is all or nothing: a figure or a day that could mean two things refuses the file. */
final class BankReader
{
    public const COLUMNS = [
        'booked_on' => ['booking_date', 'transaction_date', 'posting_date', 'date', 'التاريخ'],
        'value_on' => ['value_date'],
        'reference' => ['reference', 'transaction_reference', 'reference_number', 'transaction_id', 'المرجع'],
        'description' => ['description', 'details', 'narrative', 'transaction_details', 'الوصف'],
        'amount' => ['amount', 'transaction_amount', 'المبلغ'],
        'debit' => ['debit', 'withdrawal', 'withdrawals', 'مدين'],
        'credit' => ['credit', 'deposit', 'deposits', 'دائن'],
        'charge' => ['charge', 'charges', 'bank_charge', 'commission'],
        'sent_currency' => ['original_currency', 'transfer_currency'],
        'sent_amount' => ['original_amount', 'transfer_amount'],
        'currency' => ['currency', 'account_currency'],
        'state' => ['status', 'state'],
    ];

    private const AMOUNTS = ['amount', 'debit', 'credit', 'charge', 'sent_amount'];

    private const NOT_BOOKED_YET = '/^(pending|hold|authori[sz]ed|معلق)/iu';

    /**
     * @param array<string, ?string> $names what this bank calls its columns, where it is not one of the names above
     * @return array{lines: list<array<string, mixed>>, left_out: int} the booked lines, and how many were not booked yet
     * @throws NotTaken
     */
    public function read(ChannelBankAccount $account, string $file, array $names = []): array
    {
        $columns = self::COLUMNS;
        foreach (array_filter($names, static fn (?string $name): bool => trim((string) $name) !== '') as $field => $name) {
            $columns[$field] = [StatementSheet::nameOf($name)];
        }
        $sheet = StatementSheet::read(file: $file, columns: $columns, needed: ['booked_on', 'amount']) ?? StatementSheet::read(file: $file, columns: $columns, needed: ['booked_on', 'debit', 'credit']);
        if ($sheet === null) {
            throw new NotTaken(translate('no_line_of_the_sheet_names_these_columns_write_what_the_source_calls_them'));
        }

        $figures = new FiguresOfAStatement(lines: $this->cellsOf(rows: $sheet['lines'], currency: $account->currency));
        $days = new DaysOfAStatement(written: array_merge(array_column($sheet['lines'], 'booked_on'), array_column($sheet['lines'], 'value_on')));
        $lines = $unclear = $foreign = $seen = [];
        $leftOut = 0;
        foreach ($sheet['lines'] as $row) {
            if (preg_match(self::NOT_BOOKED_YET, (string) $row['state']) === 1) {
                $leftOut++;
                continue;
            }
            if ($row['currency'] !== '' && CurrencyCode::canonical((string) $row['currency']) !== $account->currency) {
                $foreign[] = $row['line'];
                continue;
            }
            $read = [];
            foreach (self::AMOUNTS as $field) {
                $read[$field] = $row[$field] === '' ? null : $figures->amountOf(written: (string) $row[$field], currency: $field === 'sent_amount' ? (string) $row['sent_currency'] : $account->currency);
                if ($row[$field] !== '' && $read[$field] === null) {
                    $unclear[] = $row['line'];
                }
            }
            $booked = $days->dayOf((string) $row['booked_on']);
            $value = $row['value_on'] === '' ? null : $days->dayOf((string) $row['value_on']);
            if ($booked === null || ($row['value_on'] !== '' && $value === null)) {
                $unclear[] = $row['line'];
                continue;
            }
            $amount = $read['amount'] !== null ? Money::of($read['amount']) : Money::of($read['credit'] ?? '0')->abs()->minus(Money::of($read['debit'] ?? '0')->abs());
            if ($amount->isZero()) {
                continue;
            }
            $shape = implode("\x1F", [$booked, $value, $amount->toStorage(), mb_strtolower((string) $row['reference']), mb_strtolower((string) preg_replace('/\s+/u', ' ', (string) $row['description']))]);
            $seen[$shape] = ($seen[$shape] ?? -1) + 1;
            $lines[] = [
                'line' => (int) $row['line'], 'booked_on' => $booked, 'value_on' => $value, 'currency' => $account->currency, 'amount' => $amount->toStorage(),
                'charge' => $read['charge'] === null ? null : Money::of($read['charge'])->abs()->toStorage(),
                'sent_currency' => CurrencyCode::canonical((string) $row['sent_currency']), 'sent_amount' => $read['sent_amount'],
                'reference' => $row['reference'] === '' ? null : mb_substr((string) $row['reference'], 0, 191), 'description' => $row['description'] === '' ? null : mb_substr((string) $row['description'], 0, 500),
                'alike_key' => hash('sha256', $shape . '#' . $seen[$shape]),
            ];
        }

        if ($unclear !== []) {
            throw new NotTaken(translate('it_is_not_clear_what_the_figures_of_these_lines_mean') . ': ' . implode(', ', array_slice(array_unique($unclear), 0, 10)));
        }
        if ($foreign !== []) {
            throw new NotTaken(translate('these_lines_are_in_another_currency_than_the_source') . ' (' . $account->currency . '): ' . implode(', ', array_slice($foreign, 0, 10)));
        }
        if ($lines === []) {
            throw new NotTaken(translate('the_sheet_has_no_lines'));
        }

        return ['lines' => $lines, 'left_out' => $leftOut];
    }

    /** @return iterable<array{written: string, currency: string}> */
    private function cellsOf(array $rows, string $currency): iterable
    {
        foreach ($rows as $row) {
            foreach (self::AMOUNTS as $field) {
                if ($row[$field] !== '') {
                    yield ['written' => (string) $row[$field], 'currency' => $currency];
                }
            }
        }
    }
}
