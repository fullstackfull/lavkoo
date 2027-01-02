<?php

namespace App\Services\Payments\Settlements;

use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Settlements\Contracts\ProviderStatements;
use App\Services\Payments\Settlements\Data\ProviderLine;
use App\Services\Payments\Settlements\Data\ProviderTransfer;
use App\Services\Payments\Settlements\Enums\LineKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The statements of the general import (docs/odoo/channels.md), read from its tables and never written to.
 *
 * Only a statement somebody approved counts, as it does for the costs there. Its tables are read without the limits of the employee who asks: a total that
 * left out the lines of a country would be a wrong total, and the pages decide by themselves who sees it. Before the import is here nothing was stated.
 */
final class StatementsOfTheImport implements ProviderStatements
{
    private const TABLES = [
        'channel_statements', 'channel_statement_lines', 'channel_payouts', 'channel_payout_parts', 'channel_bank_uses', 'channel_bank_lines',
    ];

    /** The words of the import for a line, in the words of this part. What a gateway has no business charging, such as storage, stands aside as unnamed. */
    private const KINDS = [
        'sale' => LineKind::Receipt,
        'sale_tax' => LineKind::Receipt,
        'shipping_paid_by_customer' => LineKind::Receipt,
        'cash_collected' => LineKind::Receipt,
        'refund' => LineKind::Refund,
        'fee_tax' => LineKind::FeeTax,
        'discount' => LineKind::Adjustment,
        'tax_withheld' => LineKind::Adjustment,
        'reimbursement' => LineKind::Adjustment,
        'brought_forward' => LineKind::BroughtForward,
        'hold' => LineKind::Held,
        'release' => LineKind::Released,
        'transfer' => LineKind::Transfer,
        'commission' => LineKind::Fee,
        'collection' => LineKind::Fee,
        'instalment' => LineKind::InstalmentShare,
        'subscription' => LineKind::Fee,
        'penalty' => LineKind::Fee,
        'refund_fee' => LineKind::RefundFee,
        'dispute_fee' => LineKind::DisputeFee,
        'transfer_fee' => LineKind::TransferFee,
        'conversion_fee' => LineKind::ConversionFee,
        'adjustment' => LineKind::Adjustment,
    ];

    public function __construct(private readonly EngineTables $tables)
    {
    }

    public function of(int $source): array
    {
        return $this->isHere()
            ? $this->standing()->where('source_id', $source)->orderBy('period_until')->orderBy('id')->pluck('id')->map(strval(...))->all()
            : [];
    }

    public function lines(string $statement): array
    {
        if (!$this->counts($statement)) {
            return [];
        }

        return DB::table('channel_statement_lines')->where('statement_id', (int) $statement)->whereNotNull('in_force')->orderBy('id')->get()
            ->map(static fn (object $line): ProviderLine => new ProviderLine(
                key: $line->in_force,
                statement: $statement,
                kind: self::kindOf(kind: $line->kind, amount: (string) $line->amount),
                currency: $line->currency,
                amount: (string) $line->amount,
                happenedOn: $line->happened_on === null ? null : substr((string) $line->happened_on, 0, 10),
                // A file with one column for a reference is read there as ours, whoever gave it.
                providerReference: $line->item_reference ?? $line->order_reference,
                ourReference: $line->order_reference,
                label: $line->label,
                originalCurrency: $line->original_currency,
                originalAmount: self::figure($line->original_amount),
                rate: self::figure($line->provider_rate),
            ))->all();
    }

    public function transfers(string $statement): array
    {
        if (!$this->counts($statement)) {
            return [];
        }
        $payouts = DB::table('channel_payout_parts')->join('channel_payouts', 'channel_payouts.id', '=', 'channel_payout_parts.payout_id')
            ->where('channel_payout_parts.statement_id', (int) $statement)->whereNotNull('channel_payouts.in_force')->where('channel_payouts.state', 'announced')
            ->orderBy('channel_payouts.announced_on')->orderBy('channel_payouts.id')->get(['channel_payouts.*', 'channel_payout_parts.amount as part']);
        $uses = DB::table('channel_bank_uses')->join('channel_bank_lines', 'channel_bank_lines.id', '=', 'channel_bank_uses.bank_line_id')
            ->whereIn('channel_bank_uses.payout_id', $payouts->pluck('id'))->whereNull('channel_bank_uses.taken_back_at')
            ->orderBy('channel_bank_lines.booked_on')->orderBy('channel_bank_lines.id')
            ->get(['channel_bank_uses.payout_id', 'channel_bank_uses.settled', 'channel_bank_lines.booked_on', 'channel_bank_lines.reference'])->groupBy('payout_id');

        return $payouts->map(static function (object $payout) use ($uses): ProviderTransfer {
            $shown = $uses->get($payout->id, collect());

            return new ProviderTransfer(
                key: (string) $payout->id,
                reference: $payout->reference,
                currency: $payout->currency,
                amount: (string) $payout->amount,
                part: (string) $payout->part,
                arrived: Money::sum($shown->pluck('settled'))->toStorage(),
                announcedOn: self::day($payout->announced_on),
                expectedOn: self::day($payout->expected_on),
                arrivedOn: self::day($shown->last()?->booked_on),
                bankReference: $shown->last()?->reference,
            );
        })->all();
    }

    private static function kindOf(?string $kind, string $amount): LineKind
    {
        return match (true) {
            $kind === null => LineKind::Unnamed,
            $kind === 'dispute' => Money::of($amount)->isNegative() ? LineKind::Dispute : LineKind::DisputeWon,
            default => self::KINDS[$kind] ?? LineKind::Unnamed,
        };
    }

    private static function figure(mixed $figure): ?string
    {
        return $figure === null ? null : (string) $figure;
    }

    private static function day(?string $day): ?string
    {
        return $day === null ? null : substr($day, 0, 10);
    }

    private function standing(): Builder
    {
        return DB::table('channel_statements')->whereNotNull('in_force')->whereNotNull('approved_at');
    }

    private function counts(string $statement): bool
    {
        return $this->isHere() && $this->standing()->where('id', (int) $statement)->exists();
    }

    private function isHere(): bool
    {
        return $this->tables->has(...self::TABLES);
    }
}
