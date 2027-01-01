<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\EntrustedMoneyLine;
use App\Models\EntrustedParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What a company collected, charged and paid over, as a person reads it in from a file. Neither Bosta nor Flextock documents a statement that could be asked
 * for, so the file has columns of ours and a person fills them from the statement they were given. Each line is looked at before it is kept, is kept once,
 * and is booked nowhere.
 */
class EntrustedStatements
{
    public const COLUMNS = ['statement_number', 'kind', 'parcel_number', 'amount', 'currency', 'date'];
    public const COLLECTED = 'collected';
    public const FEE = 'fee';
    public const PAID_OVER = 'paid_over';

    private const MOST_DECIMALS = 3;

    public function __construct(private readonly EntrustedCompanies $companies, private readonly CarrierDesks $desks)
    {
    }

    public static function template(): string
    {
        return "\xEF\xBB\xBF" . implode(',', self::COLUMNS) . "\n";
    }

    /** @return list<array{line: array<string, mixed>, is_kept: bool, differs: bool, is_unknown: bool}> @throws EntrustedRefusal where the file is refused whole */
    public function preview(int $accountId, string $file): array
    {
        $account = $this->companies->whole($accountId) ?? throw EntrustedRefusal::because('provider_account_missing');
        EntrustedCompanies::mustReadFiles($account);
        if ($this->desks->readsStatementsOf($account)) {
            throw EntrustedRefusal::because('the_statements_of_this_account_are_read_at_its_desk');
        }
        $seen = [];
        $lines = [];
        foreach (EntrustedSheet::rows($file, array_values(array_diff(self::COLUMNS, ['parcel_number'])), ['parcel_number']) as $at => $row) {
            $line = $this->lineOf($row, $account->string('currency'), $at + 2);
            $same = implode('|', $line);
            $seen[$same] = ($seen[$same] ?? 0) + 1;
            $shipment = $this->shipmentOf($accountId, $line['parcel_reference']);
            $line += [
                'carrier_account_id' => $accountId, 'line_key' => hash('sha256', $same . '|' . $seen[$same]), 'provider_fulfillment_id' => $shipment?->id,
                'told' => $line['kind'] === self::COLLECTED && $shipment !== null ? (float) $shipment->cod_amount : null,
            ];
            $lines[] = [
                'line' => $line, 'is_kept' => false, 'is_unknown' => $line['parcel_reference'] !== null && $shipment === null,
                'differs' => $line['told'] !== null && abs($line['told'] - $line['amount']) >= 0.5 / 10 ** self::MOST_DECIMALS,
            ];
        }
        $kept = [];
        foreach (array_chunk(array_column(array_column($lines, 'line'), 'line_key'), 500) as $keys) {
            $kept += EntrustedMoneyLine::where('carrier_account_id', $accountId)->whereIn('line_key', $keys)->pluck('id', 'line_key')->all();
        }

        return array_map(static fn (array $one): array => ['is_kept' => isset($kept[$one['line']['line_key']])] + $one, $lines);
    }

    /** @return int how many lines were new @throws EntrustedRefusal */
    public function import(int $accountId, string $file, ?int $madeBy = null): int
    {
        $lines = $this->preview($accountId, $file);

        return DB::transaction(static function () use ($lines, $madeBy): int {
            $new = 0;
            foreach (array_chunk($lines, 200) as $some) {
                $new += EntrustedMoneyLine::query()->insertOrIgnore(array_map(static fn (array $one): array => $one['line'] + ['made_by' => $madeBy, 'created_at' => now(), 'updated_at' => now()], $some));
            }

            return $new;
        });
    }

    /** @param array<string, string> $row @return array{statement_number: string, kind: string, parcel_reference: string|null, amount: float, currency: string, happened_on: string} */
    private function lineOf(array $row, string $currency, int $at): array
    {
        $day = Carbon::hasFormat($row['date'], 'Y-m-d') ? $row['date'] : null;
        $needsAParcel = $row['kind'] === self::COLLECTED;
        $isRight = $day !== null && in_array($row['kind'], [self::COLLECTED, self::FEE, self::PAID_OVER], true) && preg_match('/^-?\d{1,10}(\.\d{1,' . self::MOST_DECIMALS . '})?$/', $row['amount']) === 1
            && mb_strlen($row['statement_number']) <= 80 && mb_strlen($row['parcel_number']) <= 120 && (!$needsAParcel || $row['parcel_number'] !== '');
        if (!$isRight) {
            throw EntrustedRefusal::because('entrusted_file_line_is_not_complete', (string) $at);
        }
        if (strtoupper($row['currency']) !== $currency) {
            throw EntrustedRefusal::because('entrusted_currency_is_another', (string) $at);
        }

        return ['statement_number' => $row['statement_number'], 'kind' => $row['kind'], 'parcel_reference' => $row['parcel_number'] === '' ? null : $row['parcel_number'],
            'amount' => (float) $row['amount'], 'currency' => $currency, 'happened_on' => $day];
    }

    private function shipmentOf(int $accountId, ?string $number): ?ProviderFulfillment
    {
        if ($number === null) {
            return null;
        }
        $parcel = EntrustedParcel::where('carrier_account_id', $accountId)->where(static fn ($any) => $any->where('our_number', $number)->orWhere('remote_id', $number)->orWhere('remote_code', $number)
            ->orWhereHas('fulfillment', static fn ($shipment) => $shipment->where('tracking_number', $number)))->first();

        return $parcel?->fulfillment;
    }
}
