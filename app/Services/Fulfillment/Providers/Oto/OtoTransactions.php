<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\OperationalCosts\CostComponent;
use App\Models\CarrierCashMovement;
use App\Models\CarrierMoneyLine;
use App\Services\Fulfillment\Contracts\TellsItsMoney;
use App\Services\Fulfillment\Support\ProviderConfig;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * The money of an account of OTO as its four lists tell it: docs/integrations/oto-stock-and-money.md says what each was read to mean and on which day.
 *
 * What a list does not say is not said here either: a service nobody knows has no component, a charge OTO calls revoked is neither a cost nor a refund until
 * its refund is there, and an amount without a currency has none.
 */
class OtoTransactions implements TellsItsMoney
{
    private const ON_A_PAGE = 100;

    public function __construct(private readonly AnswersOfOto $oto)
    {
    }

    public function wallet(ProviderConfig $account, CarbonInterface $from, CarbonInterface $until, int $page): array
    {
        $told = $this->oto->question($account, 'oto_credit_transactions', 'GET', 'creditTransactions', $this->window($from, $until, $page));
        // The page's words call the list `orders`, its answers call it `transactions`.
        $rows = $this->rows($told, isset($told['transactions']) ? 'transactions' : 'orders');

        return ['lines' => array_map($this->walletLine(...), $rows), 'is_last' => count($rows) < self::ON_A_PAGE];
    }

    public function shipments(ProviderConfig $account, CarbonInterface $from, CarbonInterface $until, int $page): array
    {
        $rows = $this->rows($this->oto->question($account, 'oto_shipment_transactions', 'GET', 'shipmentTransactions', $this->window($from, $until, $page)), 'shipments');

        return ['lines' => array_map(fn (array $row): array => $this->shipmentLine($row), $rows), 'is_last' => count($rows) < self::ON_A_PAGE];
    }

    public function cash(ProviderConfig $account, CarbonInterface $from, CarbonInterface $until, int $page): array
    {
        $told = $this->oto->question($account, 'oto_cod_transactions', 'GET', 'codTransactions', $this->window($from, $until, $page));
        $rows = $this->rows($told, 'walletTransactions');

        return [
            'lines' => array_map($this->movement(...), $rows),
            'is_last' => is_numeric($told['totalPages'] ?? null) ? $page >= (int) $told['totalPages'] : count($rows) < self::ON_A_PAGE,
        ];
    }

    public function expected(ProviderConfig $account, string $order): array
    {
        $rows = $this->rows($this->oto->question($account, 'oto_expected_prices', 'POST', 'getShippingPriceTransactionsList', ['orderId' => $order]), 'shippingTransactions');

        return array_map(fn (array $row): array => [
            'external_key' => (string) $row['ID'], 'kind' => CarrierMoneyLine::CHARGE, 'component' => CostComponent::Shipping->value, 'amount' => $this->amount($row['amount'] ?? null),
            'order_reference' => $this->word($row['orderID'] ?? null), 'shipment_reference' => $this->word($row['shipmentID'] ?? null),
            'carrier_name' => $this->word($row['deliveryName'] ?? null), 'happened_at' => $this->time($row['transactionDate'] ?? null), 'told' => $row,
        ], $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function walletLine(array $row): array
    {
        return [
            'external_key' => (string) $row['ID'], 'kind' => $this->kindOf($row), 'component' => $this->componentOf($row)?->value, 'amount' => $this->amount($row['amount'] ?? null),
            'order_reference' => $this->word($row['orderID'] ?? null), 'shipment_reference' => $this->word($row['shipmentID'] ?? null),
            'carrier_name' => $this->word($row['deliveryCompanyName'] ?? null), 'happened_at' => $this->time($row['transactionDate'] ?? null), 'told' => $row,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function shipmentLine(array $row): array
    {
        $number = $this->word($row['shipmentNumber'] ?? $row['shipmentNumnber'] ?? null);

        return [
            'external_key' => mb_substr(implode('|', [$number ?? 'o' . ($row['orderId'] ?? ''), $row['shipmentType'] ?? '']), 0, 150), 'kind' => CarrierMoneyLine::CHARGE,
            'component' => CostComponent::Shipping->value, 'amount' => $this->amount($row['dcCharge'] ?? null), 'currency' => $this->currency($row['currency'] ?? null),
            'order_reference' => $this->word($row['orderId'] ?? null), 'shipment_reference' => $number, 'carrier_name' => $this->word($row['deliveryCompanyName'] ?? null),
            // A number longer than this machine counts has lost its last digits where it was read as one: then the bill is not named at all.
            'bill_number' => is_float($row['dcInvoiceNumber'] ?? null) ? null : $this->word($row['dcInvoiceNumber'] ?? null), 'happened_at' => $this->time($row['shipmentCreationDate'] ?? null), 'told' => $row,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function movement(array $row): array
    {
        return [
            'external_key' => (string) $row['id'],
            'kind' => match ($this->bare($row['transactionType'] ?? null)) {
                'approved' => CarrierCashMovement::REPORT,
                'banktransferrequest' => CarrierCashMovement::TRANSFER,
                'codwalletotocredit' => CarrierCashMovement::TO_CREDIT,
                default => CarrierCashMovement::OTHER,
            },
            'report_id' => $this->word($row['codReportId'] ?? null), 'asked' => isset($row['requestedAmount']) ? $this->amount($row['requestedAmount']) : null,
            'amount' => $this->amount($row['transferredAmount'] ?? null), 'status' => $this->bare($row['status'] ?? null), 'happened_at' => $this->time($row['transactionDate'] ?? null),
            'period_from' => $this->time($row['reportStartDate'] ?? null), 'period_until' => $this->time($row['reportEndDate'] ?? null), 'told' => $row,
        ];
    }

    /** @param array<string, mixed> $row */
    private function kindOf(array $row): string
    {
        $type = $this->bare($row['transactionType'] ?? null);
        $charging = $this->bare($row['chargingType'] ?? $row['chargeType'] ?? null);

        return match (true) {
            str_contains($type, 'purchase') || str_contains($charging, 'purchase') => CarrierMoneyLine::TOP_UP,
            !is_numeric($row['amount'] ?? null) || (float) $row['amount'] < 0 => CarrierMoneyLine::UNCLEAR,
            in_array($charging, ['refund', 'partialrefund'], true) => CarrierMoneyLine::REFUND,
            $this->bare($row['status'] ?? null) === 'revoked' => CarrierMoneyLine::REVOKED,
            in_array($charging, ['charge', 'additionalcharge'], true), $charging === '' && $this->bare($row['status'] ?? null) === 'booked' => CarrierMoneyLine::CHARGE,
            default => CarrierMoneyLine::UNCLEAR,
        };
    }

    /** @param array<string, mixed> $row */
    private function componentOf(array $row): ?CostComponent
    {
        $isComingBack = in_array($this->bare($row['shipmentType'] ?? null), ['return', 'reverse'], true);
        $isForWeight = str_contains($this->bare($row['langKey'] ?? null), 'weight');

        return match ($this->bare($row['transactionType'] ?? null)) {
            'dcfee' => match (true) {
                $isForWeight => CostComponent::ExtraWeight,
                $isComingBack => CostComponent::ReturnFee,
                default => CostComponent::Shipping,
            },
            'otofee' => CostComponent::SpecialFee,
            default => null,
        };
    }

    /** @return array<string, int|string> */
    private function window(CarbonInterface $from, CarbonInterface $until, int $page): array
    {
        return ['perPage' => self::ON_A_PAGE, 'page' => $page, 'minDate' => $from->format('Y-m-d'), 'maxDate' => $until->format('Y-m-d')];
    }

    /**
     * @param array<string, mixed> $told
     * @return list<array<string, mixed>>
     */
    private function rows(array $told, string $at): array
    {
        return array_values(array_filter((array) ($told[$at] ?? []), 'is_array'));
    }

    private function amount(mixed $value): string
    {
        return is_numeric($value) ? (string) $value : '0';
    }

    private function currency(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Z]{3}$/', $value) === 1 ? $value : null;
    }

    /** OTO writes no zone beside its times: they are read in the zone of the platform. */
    private function time(mixed $value): ?Carbon
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 ? Carbon::parse($value) : null;
    }

    private function word(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, 120) : null;
    }

    private function bare(mixed $value): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z]/', '', is_scalar($value) ? (string) $value : ''));
    }
}
