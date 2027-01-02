<?php

namespace App\Services\Fulfillment\Providers\Aramex;

/**
 * What Aramex asks for a parcel (CalculateRate, read 2027-01-01).
 *
 * It answers with an amount, its tax and its parts, and never says how long the price stands: what is shown beside it is when it was asked. A price that
 * did not come is no price, and above all it is not nought.
 */
class AramexRates
{
    private const PARTS = ['Amount', 'OtherAmount1', 'OtherAmount2', 'OtherAmount3', 'OtherAmount4', 'OtherAmount5', 'TotalAmountBeforeTax'];

    public function __construct(private readonly AramexClient $client)
    {
    }

    /**
     * @param array<string, mixed> $from @param array<string, mixed> $to @param array<string, mixed> $details in the words of the contract
     * @return array{price: float, price_tax: float|null, price_currency: string, price_parts: array<string, mixed>, priced_at: \Illuminate\Support\Carbon}|null
     */
    public function of(AramexAccount $account, array $from, array $to, array $details, string $currency, string $reference = ''): ?array
    {
        $answer = $this->client->ask($account, AramexOperation::Rate, [
            'OriginAddress' => $from, 'DestinationAddress' => $to, 'ShipmentDetails' => $details, 'PreferredCurrencyCode' => $currency,
        ], $reference);
        $total = $answer->text('TotalAmount.Value');
        $theirs = strtoupper((string) $answer->text('TotalAmount.CurrencyCode'));
        if (!$answer->ok() || !is_numeric($total) || (float) $total <= 0 || $theirs === '') {
            return null;
        }

        $charges = collect($answer->listed('AdditionalCharges.AdditionalCharge'))->filter(static fn (mixed $charge): bool => is_array($charge))->map(static fn (array $charge): array => [
            'code' => mb_substr((string) ($charge['Code'] ?? ''), 0, 40), 'amount' => self::figure($charge['Amount'] ?? null),
        ])->values()->all();
        $parts = array_filter(array_combine(self::PARTS, array_map(static fn (string $part): ?float => self::figure($answer->text('RateDetails.' . $part)), self::PARTS)), static fn (?float $part): bool => $part !== null && $part !== 0.0);

        return [
            'price' => (float) $total,
            'price_tax' => self::figure($answer->text('RateDetails.TaxAmount')),
            'price_currency' => $theirs,
            'price_parts' => ['parts' => $parts, 'charges' => $charges],
            'priced_at' => now(),
        ];
    }

    private static function figure(mixed $written): ?float
    {
        $written = is_array($written) ? ($written['Value'] ?? null) : $written;

        return is_numeric($written) ? (float) $written : null;
    }
}
