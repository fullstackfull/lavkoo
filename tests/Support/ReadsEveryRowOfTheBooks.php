<?php

namespace Tests\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Every row a sale writes about money, as text that is the same on both engines, to be held against the rows recorded before a setting existed.
 *
 * A column that is null is left out, so a column added since does not differ while nothing writes it. What is drawn at random is left out by name.
 */
trait ReadsEveryRowOfTheBooks
{
    private const DRAWN_AT_RANDOM = ['transaction_id', 'verification_code', 'transaction_ref', 'order_group_id', 'u_id'];

    private const TABLES_OF_THE_BOOKS = [
        'orders', 'order_details', 'order_transactions', 'order_edit_histories', 'order_item_commissions', 'vendor_ledger_entries', 'transactions',
        'seller_wallets', 'admin_wallets', 'refund_requests', 'refund_transactions', 'wallet_transactions',
    ];

    /** @return array<string, list<array<string, string>>> */
    protected function everyRowOfTheBooks(): array
    {
        $books = [];
        foreach (array_filter(self::TABLES_OF_THE_BOOKS, Schema::hasTable(...)) as $table) {
            $books[$table] = DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => $this->asTextOnBothEngines((array) $row))->all();
        }

        return $books;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private function asTextOnBothEngines(array $row): array
    {
        $kept = array_filter(array_diff_key($row, array_flip(self::DRAWN_AT_RANDOM)), static fn (mixed $value): bool => $value !== null);
        ksort($kept);

        return array_map($this->asText(...), $kept);
    }

    /** @return array<string, string> every leaf that says something, by its path */
    private function contentsOf(array $decoded): array
    {
        $leaves = array_filter(Arr::dot($decoded), static fn (mixed $leaf): bool => $leaf !== null && $leaf !== []);
        ksort($leaves);

        return array_map($this->asText(...), $leaves);
    }

    private function asText(mixed $value): string
    {
        if (is_numeric($value)) {
            return rtrim(rtrim(number_format((float) $value, 8, '.', ''), '0'), '.');
        }

        // An engine keeps the keys of a json column in an order and with spaces of its own, so its contents are held by their hash. A row copied into one
        // carries the json of its own columns as text.
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? 'json ' . md5((string) json_encode($this->contentsOf($decoded))) : (string) $value;
    }

    /** @param array<string, array<string, list<array<string, string>>>> $books what the steps wrote, by the name of each */
    protected function assertTheBooksAreAsTheyWereRecorded(string $recorded, array $books): void
    {
        $file = base_path('tests/Fixtures/' . $recorded . '.json');
        if (getenv('RECORD_THE_BOOKS') === '1') {
            File::put($file, json_encode($books, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        }

        $this->assertSame(json_decode(File::get($file), true), $books);
    }
}
