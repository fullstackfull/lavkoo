<?php

namespace App\Services\Fulfillment\Statements;

use App\Enums\OperationalCosts\CostComponent;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStatementLine;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\FiguresOfAStatement;
use App\Services\Payments\StatementSheet;
use Illuminate\Support\Carbon;

/**
 * Reads the amounts of a carrier's sheet: one row for each parcel, one column for each thing it took or gave. What could mean two things, a figure or a day, is
 * refused with its row, and nothing of the sheet beside references, amounts and days is kept.
 */
final class SheetOfACarrier
{
    private const NAMES = [
        'order' => ['order_reference', 'order_number', 'order_id', 'order_no', 'order', 'reference', 'reference_number', 'customer_reference', 'رقم_الطلب', 'المرجع'],
        'shipment' => ['awb', 'awb_number', 'waybill', 'waybill_number', 'tracking_number', 'tracking_no', 'shipment_number', 'shipment_id', 'shipment', 'رقم_البوليصة', 'رقم_الشحنة', 'رقم_التتبع'],
        'day' => ['date', 'delivery_date', 'delivered_on', 'transaction_date', 'day', 'التاريخ', 'تاريخ_التسليم'],
        'transfer' => ['transfer_reference', 'transfer', 'remittance_reference', 'remittance', 'payment_reference', 'bank_reference', 'رقم_الحوالة', 'مرجع_التحويل'],
        'currency' => ['currency', 'currency_code', 'العملة'],
        'cash' => ['cod_amount', 'cod', 'cash_collected', 'collected_amount', 'cash', 'مبلغ_التحصيل', 'المبلغ_المحصل'],
        'shipping' => ['shipping_fee', 'shipping_fees', 'shipping_charge', 'delivery_fee', 'freight', 'shipping', 'رسوم_الشحن', 'رسوم_التوصيل'],
        'collecting' => ['cod_fee', 'cod_fees', 'cod_charge', 'collection_fee', 'رسوم_التحصيل'],
        'returning' => ['return_fee', 'return_fees', 'rto_fee', 'return_charge', 'رسوم_الإرجاع', 'رسوم_الارجاع'],
        'storing' => ['storage_fee', 'storage_fees', 'storage', 'رسوم_التخزين'],
        'receiving' => ['receiving_fee', 'receiving_fees', 'inbound_fee', 'رسوم_الاستلام'],
        'packing' => ['packing_fee', 'packing_fees', 'packaging_fee', 'رسوم_التغليف'],
        'other' => ['other_fee', 'other_fees', 'رسوم_أخرى'],
        'tax' => ['tax', 'vat', 'vat_amount', 'tax_amount', 'الضريبة', 'ضريبة_القيمة_المضافة'],
        'discount' => ['discount', 'discounts', 'discount_amount', 'الخصم'],
        'net' => ['net', 'net_amount', 'net_payable', 'net_due', 'الصافي'],
    ];

    /** What each column is in the money of a carrier. A discount is a part of the way given back. */
    private const MEANS = [
        'cash' => [CarrierMoneyLine::CASH, null],
        'shipping' => [CarrierMoneyLine::CHARGE, CostComponent::Shipping],
        'collecting' => [CarrierMoneyLine::CHARGE, CostComponent::CodCollection],
        'returning' => [CarrierMoneyLine::CHARGE, CostComponent::ReturnFee],
        'storing' => [CarrierMoneyLine::CHARGE, CostComponent::StorageMonthly],
        'receiving' => [CarrierMoneyLine::CHARGE, CostComponent::Receiving],
        'packing' => [CarrierMoneyLine::CHARGE, CostComponent::Packing],
        'other' => [CarrierMoneyLine::CHARGE, CostComponent::Other],
        'tax' => [CarrierMoneyLine::TAX, null],
        'discount' => [CarrierMoneyLine::REFUND, CostComponent::Shipping],
        'net' => [CarrierStatementLine::NET, null],
    ];

    /** The columns a page names as readable, with the first name each goes by. @return array<string, string> */
    public static function columns(): array
    {
        return array_map(static fn (array $names): string => $names[0], self::NAMES);
    }

    /**
     * @param bool|null $isDayFirst how 03/04/2027 is meant, where the file itself does not say
     * @return array{names: array<string, string>, lines: list<array<string, mixed>>}
     *
     * @throws NotDone
     */
    public static function read(string $file, ?string $currency, ?bool $isDayFirst): array
    {
        $sheet = StatementSheet::read($file, self::NAMES, needed: []);
        $amounts = array_intersect_key($sheet['names'] ?? [], self::MEANS);
        $names = $sheet === null ? [] : array_filter($sheet['names']);
        if (array_filter($amounts) === [] || (!isset($names['order']) && !isset($names['shipment']))) {
            throw new NotDone(translate('this_file_names_no_order_or_parcel_or_no_amount'));
        }
        $written = [];
        foreach ($sheet['lines'] as $row) {
            foreach (array_keys(array_filter($amounts)) as $column) {
                $written[] = ['written' => $row[$column], 'currency' => strtoupper($row['currency']) ?: (string) $currency];
            }
        }
        $figures = new FiguresOfAStatement($written);
        $isDayFirst = self::dayComesFirst(array_column($sheet['lines'], 'day')) ?? $isDayFirst;

        $lines = [];
        foreach ($sheet['lines'] as $row) {
            $money = strtoupper($row['currency']) ?: (string) $currency;
            $read = [];
            foreach (self::MEANS as $column => [$kind, $component]) {
                if (($row[$column] ?? '') === '' || $row[$column] === '-') {
                    continue;
                }
                $amount = $figures->amountOf($row[$column], $money) ?? throw self::unreadable($row['line'], $row[$column]);
                if (Money::of($amount)->isZero() && $kind !== CarrierStatementLine::NET) {
                    continue;
                }
                $read[] = self::meant($kind, $component, Money::of($amount));
            }
            if ($read === []) {
                continue;
            }
            if (preg_match('/^[A-Z]{3}$/', $money) !== 1) {
                throw new NotDone(translate('neither_the_file_nor_the_account_says_the_currency') . ' (' . $row['line'] . ')');
            }
            $of = [
                'row_number' => $row['line'], 'currency' => $money, 'order_reference' => self::name($row['order'], 120), 'shipment_reference' => self::name($row['shipment'], 120),
                'transfer_reference' => self::name($row['transfer'], 80), 'day' => self::dayOf($row['day'], $isDayFirst, $row['line']),
            ];
            foreach ($read as $line) {
                $lines[] = $line + $of;
            }
        }

        return ['names' => $names, 'lines' => self::withoutTotals($lines)];
    }

    /** A fee written with a minus is the same fee in half of the world's files; what was given back stands in a column of its own. */
    private static function meant(string $kind, ?CostComponent $component, Money $amount): array
    {
        return ['kind' => $kind, 'component' => $component?->value, 'amount' => (in_array($kind, [CarrierMoneyLine::CHARGE, CarrierMoneyLine::REFUND, CarrierMoneyLine::TAX], true) ? $amount->abs() : $amount)->toStorage()];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return list<array<string, mixed>> each with what it is: one that counts, the total of those above it, or an amount without a name
     */
    private static function withoutTotals(array $lines): array
    {
        $sums = [];
        foreach ($lines as $at => $line) {
            $column = implode('|', [$line['kind'], $line['component'], $line['currency']]);
            $isNamed = $line['order_reference'] !== null || $line['shipment_reference'] !== null;
            if (!$isNamed && isset($sums[$column]) && $sums[$column]->equals($line['amount'])) {
                $lines[$at]['state'] = CarrierStatementLine::A_TOTAL;
                continue;
            }
            // The rent of a shelf belongs to no parcel; cash without one belongs to nobody.
            $lines[$at]['state'] = $isNamed || $line['component'] !== null ? CarrierStatementLine::WAITS : CarrierStatementLine::NAMELESS;
            $sums[$column] = ($sums[$column] ?? Money::zero())->plus($line['amount']);
        }

        return $lines;
    }

    /** @param list<string> $days */
    private static function dayComesFirst(array $days): ?bool
    {
        foreach ($days as $day) {
            if (preg_match('~^(\d{1,2})[/.-](\d{1,2})[/.-]\d{4}~', $day, $part) === 1 && ((int) $part[1] > 12 || (int) $part[2] > 12)) {
                return (int) $part[1] > 12;
            }
        }

        return null;
    }

    private static function dayOf(string $written, ?bool $isDayFirst, int $row): ?string
    {
        if ($written === '') {
            return null;
        }
        if (preg_match('~^(\d{4})[/-](\d{1,2})[/-](\d{1,2})~', $written, $part) === 1) {
            [$year, $month, $day] = [(int) $part[1], (int) $part[2], (int) $part[3]];
        } elseif (preg_match('~^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})~', $written, $part) === 1) {
            if ($isDayFirst === null && $part[1] !== $part[2]) {
                throw new NotDone(translate('say_whether_the_day_or_the_month_comes_first_in_this_file'));
            }
            [$day, $month, $year] = $isDayFirst === false ? [(int) $part[2], (int) $part[1], (int) $part[3]] : [(int) $part[1], (int) $part[2], (int) $part[3]];
        } else {
            throw self::unreadable($row, $written);
        }

        return checkdate($month, $day, $year) ? Carbon::create($year, $month, $day)->format('Y-m-d') : throw self::unreadable($row, $written);
    }

    private static function name(string $written, int $longest): ?string
    {
        return $written === '' ? null : mb_substr($written, 0, $longest);
    }

    private static function unreadable(int $row, string $written): NotDone
    {
        return new NotDone(translate('this_cannot_be_read_for_certain') . ': ' . mb_substr($written, 0, 40) . ' (' . $row . ')');
    }
}
