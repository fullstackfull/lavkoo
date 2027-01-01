<?php

namespace App\Services\Odoo\Matching;

use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingClosingItem;
use App\Models\Odoo\Matching\MatchingItem;
use App\Services\AuditLogger;
use App\Services\OperationalCosts\Reports\CsvExporter;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A day or a month as a file, of a company its reader may see. Who took it away is written down. */
class MatchingFile
{
    private const HEADINGS = [
        'kind', 'event', 'day', 'state', 'reason', 'document', 'stock', 'settlement', 'bank', 'tax', 'currency', 'amount_here', 'amount_there', 'difference', 'company_currency', 'difference_in_the_money_of_the_company',
        'due_on', 'answer', 'references',
    ];

    public function __construct(private readonly MatchingBoard $board, private readonly CsvExporter $csv, private readonly AuditLogger $audit)
    {
    }

    public function ofPeriod(OdooScope $scope, MatchingPeriod $period): StreamedResponse
    {
        return $this->file($scope, "matching-{$scope->id}-{$period->from}-{$period->until}.csv", fn (): iterable => $this->board->ofPeriod($scope, $period)->lazyById(500));
    }

    /** The month as it was frozen, whatever came later. */
    public function ofClosing(OdooScope $scope, MatchingClosing $closing): StreamedResponse
    {
        return $this->file($scope, "closing-{$scope->id}-{$closing->period_from->format('Y-m')}-v{$closing->version}.csv", static fn (): iterable => $closing->items()->lazyById(500));
    }

    /** @param callable(): iterable<MatchingItem|MatchingClosingItem> $items */
    private function file(OdooScope $scope, string $name, callable $items): StreamedResponse
    {
        $this->audit->record(action: 'odoo_matching.exported', context: ['scope' => $scope->id, 'file' => $name], country: $scope->storefrontCountry === '' ? null : $scope->storefrontCountry);
        $headings = array_map(static fn (string $heading): string => (string) MatchingWords::of(group: 'column', code: $heading), self::HEADINGS);

        return response()->streamDownload(function () use ($items, $headings): void {
            $stream = fopen('php://output', 'wb');
            $this->csv->write($stream, $headings, (function () use ($items): iterable {
                foreach ($items() as $item) {
                    yield $this->line($item);
                }
            })());
            fclose($stream);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return list<mixed> */
    private function line(MatchingItem|MatchingClosingItem $item): array
    {
        $state = static fn (string $value): string => (string) MatchingWords::of(group: 'state', code: $value);
        $answer = $item instanceof MatchingItem ? $item->case?->state->value : $item->case_state;

        return [
            MatchingWords::of(group: 'kind', code: $item->kind), $item->event, $item->happened_on->toDateString(), $state($item->state->value), MatchingWords::of(group: 'reason', code: $item->reason),
            $state($item->document_state->value), $state($item->stock_state->value), $state($item->settlement_state->value), $state($item->bank_state->value), $state($item->tax_state->value),
            $item->currency, Money::ofNullable($item->amount), Money::ofNullable($item->other_amount), Money::ofNullable($item->difference), $item->company_currency, Money::ofNullable($item->company_difference),
            $item->due_on?->toDateString(), $answer === null ? null : MatchingWords::of(group: 'case', code: $answer),
            implode(' | ', array_map(static fn (array $record): string => "{$record['side']}: {$record['reference']}", $item->evidence)),
        ];
    }
}
