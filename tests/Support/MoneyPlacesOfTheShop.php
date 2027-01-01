<?php

namespace Tests\Support;

/** Where the shop keeps and moves money, read from its migrations, the structure of the whole shop and its code. */
final class MoneyPlacesOfTheShop
{
    private const A_FRACTION = '/^(decimal|unsignedDecimal|float|unsignedFloat|double|unsignedDouble)\b/i';

    private const A_MONEY_NAME = '/amount|price|balance|fee|cost|tax|total|minor|paid|commission|charge|point|credit|debit|cash|earning|refund|fine|budget|spend|value/i';

    private const A_WHOLE_NUMBER = '/int/i';

    /** An amount that is kept as it was written, so that no digit of it is lost. */
    private const AN_AMOUNT_IN_WORDS = '/(^|_)amount$/';

    private const A_TEXT = '/^(string|varchar|char)/i';

    public function __construct(private readonly string $root)
    {
    }

    /** @return array<string, list<string>> the tables with a column that may be an amount, and those columns */
    public function tables(): array
    {
        $found = [];
        foreach ([$this->structure(), $this->migrations()] as $tables) {
            foreach ($tables as $table => $columns) {
                foreach ($columns as $column => $type) {
                    if (self::mayBeAnAmount(column: $column, type: $type)) {
                        $found[$table][$column] = $column;
                    }
                }
            }
        }
        ksort($found);

        return array_map(array_values(...), $found);
    }

    /** @return list<string> every table a migration or the structure names */
    public function everyTable(): array
    {
        return array_values(array_unique([...array_keys($this->structure()), ...array_keys($this->migrations())]));
    }

    public static function mayBeAnAmount(string $column, string $type): bool
    {
        if (preg_match(self::A_FRACTION, $type) === 1) {
            return true;
        }

        if (preg_match(self::AN_AMOUNT_IN_WORDS, $column) === 1 && preg_match(self::A_TEXT, $type) === 1) {
            return true;
        }

        return preg_match(self::A_MONEY_NAME, $column) === 1 && preg_match(self::A_WHOLE_NUMBER, $type) === 1 && !str_ends_with($column, '_id');
    }

    /** @return array<string, string> the words written as the type of a movement of a wallet, of points, of a rider or of a share, and one file that writes each */
    public function wordsOfMovements(): array
    {
        $words = [];
        foreach ($this->phpFiles(folders: ['app', 'Modules']) as $file) {
            foreach (self::wordsIn(source: (string) file_get_contents($file)) as $word) {
                $words[$word] ??= substr($file, strlen($this->root) + 1);
            }
        }
        ksort($words);

        return $words;
    }

    /** @return list<string> */
    public static function wordsIn(string $source): array
    {
        preg_match_all('/\b(?:transactionType|transaction_type|paymentFor|payment_for):\s*\'([a-z_]+)\'/', $source, $named);
        preg_match_all('/create_?[wW]allet_?[tT]ransaction\((?:[^;\']|\'[^\']*\'\])*?,\s*\'([a-z_]+)\'/', $source, $byPlace);

        return array_values(array_unique([...$named[1], ...$byPlace[1]]));
    }

    /** @return list<string> the functions a gateway calls when money has come in */
    public function purposesOfPayments(): array
    {
        preg_match_all('/function\s+(\w+_success)\s*\(/', (string) file_get_contents($this->root . '/app/Utils/module-helper.php'), $found);

        return $found[1];
    }

    /** @return array<string, array<string, string>> */
    private function structure(): array
    {
        $structure = json_decode((string) file_get_contents($this->root . '/tests/Fixtures/whole-shop-structure.json'), associative: true, flags: JSON_THROW_ON_ERROR);

        return array_map(static fn (array $table): array => $table['columns'], $structure['tables']);
    }

    /** @return array<string, array<string, string>> */
    private function migrations(): array
    {
        $tables = [];
        foreach ($this->phpFiles(folders: ['database/installation-tables', 'database/migrations', 'Modules']) as $file) {
            if (str_starts_with($file, $this->root . '/Modules') && stripos($file, '/migrations/') === false) {
                continue;
            }
            foreach (self::columnsIn(source: (string) file_get_contents($file)) as $table => $columns) {
                $tables[$table] = ($tables[$table] ?? []) + $columns;
            }
        }

        return $tables;
    }

    /** @return array<string, array<string, string>> the columns one migration adds, by table; a table named by a variable is left to the structure */
    public static function columnsIn(string $source): array
    {
        preg_match_all("/const (?:string )?(\w+)\s*=\s*'(\w+)'/", $source, $constants, PREG_SET_ORDER);
        $named = array_column($constants, 2, 1);
        $parts = preg_split('/Schema::(?:connection\([^)]*\)->)?(?:create|table)\(\s*(?:table:\s*)?/', $source) ?: [];

        $tables = [];
        foreach (array_slice($parts, 1) as $part) {
            if (preg_match("/^(?:'(\w+)'|(?:self|static)::(\w+))/", $part, $name) !== 1) {
                continue;
            }
            $table = $name[1] !== '' ? $name[1] : ($named[$name[2]] ?? null);
            if ($table === null) {
                continue;
            }
            preg_match_all("/->(\w+)\(\s*(?:column:\s*)?'(\w+)'/", $part, $columns, PREG_SET_ORDER);
            foreach ($columns as $column) {
                $tables[$table][$column[2]] ??= $column[1];
            }
        }

        return $tables;
    }

    /**
     * @param list<string> $folders
     * @return iterable<string>
     */
    private function phpFiles(array $folders): iterable
    {
        foreach ($folders as $folder) {
            if (!is_dir($this->root . '/' . $folder)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/' . $folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    yield $file->getPathname();
                }
            }
        }
    }
}
