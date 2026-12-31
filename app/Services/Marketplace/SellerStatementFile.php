<?php

namespace App\Services\Marketplace;

use App\Services\OperationalCosts\Reports\CsvExporter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The account of a shop as a file, and what a request asks of it: the same for the seller's app and for the web. */
final readonly class SellerStatementFile
{
    /** Bounded, and said so to whoever asks: a file that quietly stopped here would be reconciled against and found to disagree. */
    public const MOST_LINES = 5000;

    public function __construct(private SellerLedgerStatementService $statements)
    {
    }

    /** @return array{entry_type: mixed, status: mixed, from: string|null, to: string|null} */
    public static function filtersOf(Request $request): array
    {
        return [
            'entry_type' => $request->query('entry_type'),
            'status' => $request->query('status'),
            'from' => self::day($request, 'from'),
            'to' => self::day($request, 'to'),
        ];
    }

    /** @param array<string, mixed> $filters */
    public function download(int|string $sellerId, array $filters): StreamedResponse
    {
        $entries = collect($this->statements->statement(sellerId: $sellerId, filters: $filters, perPage: self::MOST_LINES, page: 1)->items());
        $rows = $this->statements->rows($entries);
        $currencies = $this->statements->currenciesOf($entries);

        // Only the lines of an account in two currencies say which one they are in, so only its file has the column.
        $namesTheCurrency = isset($rows[0]['currency_code']);

        return response()->streamDownload(function () use ($rows, $currencies, $namesTheCurrency) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, CsvExporter::BYTE_ORDER_MARK);
            fputcsv($handle, [
                translate('date'), translate('type'), translate('description'), translate('order'),
                translate('credit'), translate('debit'), translate('balance'), translate('status'),
                translate('payout'), translate('settlement'),
                ...($namesTheCurrency ? [translate('Currency')] : []),
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['created_at'],
                    translate($row['entry_type']),
                    $row['description'],
                    $row['order_id'],
                    amountForAFile(amount: $row['credit'], currencyCode: $currencies[$row['id']]),
                    amountForAFile(amount: $row['debit'], currencyCode: $currencies[$row['id']]),
                    amountForAFile(amount: $row['balance_after'], currencyCode: $currencies[$row['id']]),
                    translate($row['status']),
                    $row['payout_reference'],
                    $row['settlement_reference'],
                    ...($namesTheCurrency ? [$row['currency_code']] : []),
                ]);
            }

            fclose($handle);
        }, 'statement.csv', ['Content-Type' => 'text/csv']);
    }

    /** Only a plain calendar date is accepted: anything else widens the range to everything instead of failing or matching nothing. */
    private static function day(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
