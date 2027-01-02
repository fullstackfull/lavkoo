<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxDecision;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Carbon;

/**
 * What the decisions of a period come to, for each registration, currency, tax, direction and treatment. Corrections are taken off in the period they
 * were made in and also shown by themselves. Lines that are not decided are counted beside the sums and never enter them. It is data for the
 * accountant and no return: it files nothing.
 */
class TaxReport
{
    private const SUMS = ['net', 'tax', 'deductible', 'not_deductible', 'corrected_net', 'corrected_tax'];

    /**
     * @return array{rows: list<array<string, mixed>>, open: list<array{missing: string, currency: string, lines: int, documents: int}>, charged: list<array{currency: string, decided: string, charged: string, difference: string, lines: int, unknown: int}>}
     */
    public function of(int $legalEntityId, string $from, string $until): array
    {
        $rows = [];
        $open = [];
        $charged = [];
        $query = OdooTaxDecision::query()
            ->standing()
            ->where('legal_entity_id', $legalEntityId)
            ->where(static fn ($query) => $query
                ->where(static fn ($dated) => $dated->whereDate('tax_date', '>=', $from)->whereDate('tax_date', '<=', $until))
                // A line without a tax day belongs to no period, so it is shown in the period it was asked in rather than nowhere.
                ->orWhere(static fn ($undated) => $undated->whereNull('tax_date')->whereBetween('created_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($until)->endOfDay()])));

        foreach ($query->orderBy('id')->lazyById(500) as $decision) {
            if ($decision->treatment === TaxTreatment::NotDecided) {
                $key = $decision->missing . '|' . $decision->currency;
                $open[$key] ??= ['missing' => (string) $decision->missing, 'currency' => $decision->currency, 'lines' => 0, 'documents' => []];
                $open[$key]['lines']++;
                $open[$key]['documents'][$decision->ref_type . ':' . $decision->ref_id] = true;
                continue;
            }
            $this->add($rows, $decision);
            $this->compare($charged, $decision);
        }
        ksort($rows);

        return [
            'rows' => array_values(array_map(static fn (array $row): array => array_map(static fn (mixed $value): mixed => $value instanceof Money ? $value->toStorage() : $value, $row), $rows)),
            'open' => array_values(array_map(static fn (array $row): array => ['documents' => count($row['documents'])] + $row, $open)),
            'charged' => array_values(array_map(static fn (array $row): array => [
                'decided' => $row['decided']->toStorage(),
                'charged' => $row['charged']->toStorage(),
                'difference' => $row['charged']->minus($row['decided'])->toStorage(),
            ] + $row, $charged)),
        ];
    }

    /** @param array<string, array<string, mixed>> $rows */
    private function add(array &$rows, OdooTaxDecision $decision): void
    {
        $by = [
            'registration' => $decision->registration_id,
            'country' => $decision->country,
            'currency' => $decision->currency,
            'direction' => $decision->direction->value,
            'tax_kind' => $decision->tax_kind->value,
            'treatment' => $decision->treatment->value,
            'rule' => $decision->rule_code,
            'rate' => $decision->rule['rate'] ?? null,
        ];
        $key = implode('|', $by);
        $rows[$key] ??= $by + ['lines' => 0] + array_fill_keys(self::SUMS, Money::zero());
        $rows[$key]['lines']++;
        $isCorrection = $decision->corrects_id !== null;

        foreach (['net', 'tax', 'deductible', 'not_deductible'] as $figure) {
            $amount = Money::of((string) ($decision->{$figure} ?? '0'));
            $rows[$key][$figure] = $isCorrection ? $rows[$key][$figure]->minus($amount) : $rows[$key][$figure]->plus($amount);
        }
        if ($isCorrection) {
            $rows[$key]['corrected_net'] = $rows[$key]['corrected_net']->plus((string) $decision->net);
            $rows[$key]['corrected_tax'] = $rows[$key]['corrected_tax']->plus((string) $decision->tax);
        }
    }

    /** What the documents charged against what was decided. A document that does not say what it charged is counted as unknown, not as zero. @param array<string, array<string, mixed>> $charged */
    private function compare(array &$charged, OdooTaxDecision $decision): void
    {
        if ($decision->corrects_id !== null || !in_array($decision->treatment, [TaxTreatment::Ordinary, TaxTreatment::ZeroRated, TaxTreatment::Exempt, TaxTreatment::OutsideScope, TaxTreatment::NotRegistered], true)) {
            return;
        }
        $charged[$decision->currency] ??= ['currency' => $decision->currency, 'decided' => Money::zero(), 'charged' => Money::zero(), 'lines' => 0, 'unknown' => 0];
        $of = &$charged[$decision->currency];
        if ($decision->charged_tax === null) {
            $of['unknown']++;

            return;
        }
        $of['lines']++;
        $of['decided'] = $of['decided']->plus((string) $decision->tax);
        $of['charged'] = $of['charged']->plus((string) $decision->charged_tax);
    }
}
