<?php

namespace App\Services\Odoo\Channels;

use App\Models\ChannelBankUse;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementLine;
use App\Models\ChannelStatementSource;
use App\Models\OperationalCostInvoice;
use App\Models\OperationalCostInvoiceItem;
use App\Models\SalesChannelEvent;
use App\Services\Odoo\Channels\Statements\KindsOfMovements;
use App\Services\Odoo\Channels\Statements\StatementTemplates;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\Data\RemoteFinancialEntry;

/**
 * Lays the fees of a statement beside what the interface, the fee invoice and the bank say of the same fees. Nothing is added up across the sides: they are
 * four tellings of one effect, and the statement is the one that counts where it speaks.
 */
final class FeesOfAStatement
{
    public const STATEMENT = 'statement';
    public const INTERFACE = 'interface';
    public const INVOICE = 'invoice';
    public const BANK = 'bank';

    /** Amazon's own reader files the settlement it fetched under this name. */
    private const INVOICE_OF_A_SETTLEMENT = 'SETTLEMENT-';

    private const AT_A_TIME = 500;

    public function __construct(private readonly KindsOfMovements $kinds, private readonly StatementTemplates $templates)
    {
    }

    /** @return list<FeeOnce> */
    public function of(ChannelStatement $statement): array
    {
        $source = $statement->source;
        $sides = [
            self::STATEMENT => $this->ofTheStatement($statement),
            self::INTERFACE => $source->account_id === null || $statement->came_by === 'api' ? [] : $this->ofTheInterface(statement: $statement, source: $source),
            self::INVOICE => $this->ofTheInvoices(statement: $statement, source: $source),
            self::BANK => $this->ofTheBank($statement),
        ];

        $fees = [];
        foreach (MovementKind::fees() as $kind) {
            $told = array_filter(array_map(static fn (array $side): ?Money => $side[$kind->value] ?? null, $sides));
            if ($told !== []) {
                $fees[] = new FeeOnce(kind: $kind, currency: $statement->currency, told: $told);
            }
        }

        return $fees;
    }

    /** @return array<string, Money> */
    private function ofTheStatement(ChannelStatement $statement): array
    {
        return ChannelStatementLine::query()->inForce()->where('statement_id', $statement->id)->whereIn('kind', array_column(MovementKind::fees(), 'value'))->toBase()
            ->selectRaw('kind, SUM(amount) AS came_to')->groupBy('kind')->pluck('came_to', 'kind')
            ->map(static fn (mixed $sum): Money => Money::of((string) $sum)->negated())->all();
    }

    /** @return array<string, Money> what the interface gave for the orders and the number of this statement */
    private function ofTheInterface(ChannelStatement $statement, ChannelStatementSource $source): array
    {
        $orders = ChannelStatementLine::query()->inForce()->where('statement_id', $statement->id)->whereNotNull('order_reference')->distinct()->pluck('order_reference');
        $template = $this->templates->of($source->template);
        $sums = [];
        $add = function (SalesChannelEvent $event) use (&$sums, $template, $source, $statement): void {
            $fact = (array) $event->payload;
            // The interface may place an order in another settlement: then that posting is not one of this statement.
            $settlement = $fact['meta']['settlement_id'] ?? null;
            if (($fact['currency'] ?? null) !== $statement->currency || ($settlement !== null && (string) $settlement !== $statement->number)) {
                return;
            }
            [$kind] = $this->kinds->of(label: trim(($fact['raw_type'] ?? '') . ' ' . ($fact['meta']['description'] ?? '')), template: $template, decided: $source->decided_kinds ?? []);
            if ($kind?->isFee()) {
                $sums[$kind->value] = ($sums[$kind->value] ?? Money::zero())->plus((string) $fact['amount']);
            }
        };
        $given = fn () => SalesChannelEvent::query()->where('account_id', $source->account_id)->where('source', '!=', 'manual')
            ->where(static fn ($type) => $type->where('event_type', 'like', 'finance.' . RemoteFinancialEntry::FEE . '.%')->orWhere('event_type', 'like', 'finance.' . RemoteFinancialEntry::ADJUSTMENT . '.%'));

        foreach ($orders->chunk(self::AT_A_TIME) as $chunk) {
            $given()->whereIn('payload->order_id', $chunk->map(static fn (mixed $order): string => (string) $order)->all())->eachById($add);
        }
        $given()->where('external_reference', 'settlement:' . $statement->number)->eachById($add);

        return $sums;
    }

    /** @return array<string, Money> */
    private function ofTheInvoices(ChannelStatement $statement, ChannelStatementSource $source): array
    {
        $invoices = OperationalCostInvoice::query()->where('provider_code', $source->provider)->where('currency', $statement->currency)
            ->where('status', '!=', OperationalCostInvoice::STATUS_VOID)->whereNull('duplicate_of_id')->where('account_id', $source->account_id)
            // It names the statement, or bills the very same days of the same account. An amount alone ties nothing.
            ->where(static fn ($either) => $either
                ->whereIn('invoice_number', [$statement->number, self::INVOICE_OF_A_SETTLEMENT . $statement->number])
                ->when($statement->period_from !== null && $statement->period_until !== null, static fn ($days) => $days->orWhere(static fn ($same) => $same
                    ->whereDate('period_start', $statement->period_from->toDateString())->whereDate('period_end', $statement->period_until->toDateString()))))
            ->pluck('id');

        $sums = [];
        $template = $this->templates->of($source->template);
        foreach (OperationalCostInvoiceItem::query()->whereIn('invoice_id', $invoices)->get() as $item) {
            [$kind] = $this->kinds->of(label: (string) $item->description, template: $template, decided: $source->decided_kinds ?? []);
            $kind ??= $this->onlyKindOf(component: (string) $item->cost_component, source: SourceKind::from($source->kind));
            if ($kind?->isFee()) {
                $sums[$kind->value] = ($sums[$kind->value] ?? Money::zero())->plus((string) $item->amount);
            }
        }

        return $sums;
    }

    /** A heading of the ledger says which fee it is only where one kind alone goes under it. */
    private function onlyKindOf(string $component, SourceKind $source): ?MovementKind
    {
        $kinds = array_values(array_filter(MovementKind::cases(), static fn (MovementKind $kind): bool => $kind->costComponent($source)?->value === $component));

        return count($kinds) === 1 ? $kinds[0] : null;
    }

    /** @return array<string, Money> */
    private function ofTheBank(ChannelStatement $statement): array
    {
        return ChannelBankUse::query()->standing()->where('statement_id', $statement->id)->whereNotNull('fee_kind')->get()->groupBy(static fn (ChannelBankUse $use): string => $use->fee_kind->value)
            ->map(static fn ($uses): Money => Money::sum($uses->pluck('settled')))->all();
    }
}
