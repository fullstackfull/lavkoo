<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Expenses\ExpenseSource;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/** Reads drafts from a CSV file. A line that was read before is not read again, whatever the file is called now; a line that is wrong is named and stops no other. */
final readonly class ExpenseImport
{
    public const NEEDED = ['country', 'category', 'party_name', 'issued_on', 'currency', 'net'];
    public const COLUMNS = [
        ...self::NEEDED, 'document_type', 'document_number', 'due_on', 'period_start', 'period_end', 'nature', 'discount', 'tax_recoverable', 'tax_not_recoverable', 'rate', 'rate_source', 'rate_on',
        'description', 'branch', 'channel', 'department', 'cost_centre', 'project', 'campaign', 'settlement_reference', 'note',
    ];
    public const MOST_LINES = 2000;

    public function __construct(private ExpenseBook $book)
    {
    }

    /** @return array{made: int, there: int, wrong: list<array{line: int, reason: string}>} */
    public function read(string $path, Admin $admin): array
    {
        $file = fopen($path, 'rb');
        $heads = array_map(static fn (mixed $head): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $head))), fgetcsv($file, escape: '') ?: []);
        $missing = array_diff(self::NEEDED, $heads);
        if ($missing !== []) {
            fclose($file);
            throw new ExpenseRefusedException(reason: 'expense_file_lacks_columns', facts: [':columns' => implode(', ', $missing)]);
        }

        $result = ['made' => 0, 'there' => 0, 'wrong' => []];
        $seen = [];
        for ($line = 2; ($cells = fgetcsv($file, escape: '')) !== false; $line++) {
            if ($line > self::MOST_LINES + 1) {
                $result['wrong'][] = ['line' => $line, 'reason' => 'expense_file_is_too_long'];
                break;
            }
            $cells = array_map(static fn (mixed $cell): string => trim((string) $cell), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            $typed = array_intersect_key(array_combine($heads, array_pad(array_slice($cells, 0, count($heads)), count($heads), '')), array_flip(self::COLUMNS));
            ksort($typed);
            // Two equal lines of one file are two expenses; the same file read twice is not.
            $mark = hash('sha256', json_encode($typed, JSON_THROW_ON_ERROR));
            $seen[$mark] = ($seen[$mark] ?? 0) + 1;
            $key = 'import:' . $mark . ':' . $seen[$mark];
            if (ShopExpense::query()->where('source_key', $key)->exists()) {
                $result['there']++;
                continue;
            }
            try {
                $this->book->write(typed: $this->checked(typed: $typed), admin: $admin, source: ExpenseSource::Import, sourceKey: $key);
                $result['made']++;
            } catch (UniqueConstraintViolationException) {
                $result['there']++;
            } catch (ExpenseRefusedException $refused) {
                $result['wrong'][] = ['line' => $line, 'reason' => $refused->reason, 'named' => $refused->facts];
            }
        }
        fclose($file);

        return $result;
    }

    /**
     * @param array<string, string> $typed
     * @return array<string, string>
     */
    private function checked(array $typed): array
    {
        if (ExpenseCategory::tryFrom($typed['category']) === null
            || (filled($typed['nature'] ?? '') && ExpenseNature::tryFrom($typed['nature']) === null)
            || (filled($typed['document_type'] ?? '') && ExpenseDocument::tryFrom($typed['document_type']) === null)) {
            throw new ExpenseRefusedException(reason: 'expense_file_unknown_kind');
        }
        foreach (['issued_on', 'due_on', 'period_start', 'period_end', 'rate_on'] as $day) {
            if (($day === 'issued_on' || filled($typed[$day] ?? '')) && !self::isADay($typed[$day])) {
                throw new ExpenseRefusedException(reason: 'expense_file_wrong_day');
            }
        }

        return array_filter($typed, static fn (string $cell): bool => $cell !== '');
    }

    private static function isADay(string $typed): bool
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $typed)->format('Y-m-d') === $typed;
        } catch (Throwable) {
            return false;
        }
    }
}
