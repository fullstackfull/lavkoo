<?php

namespace App\Services\Odoo\Taxes\Ties;

use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxTie;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Taxes\TaxDecisionBook;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/**
 * What the lines of a document carry into Odoo: the numbers of its taxes there, the fiscal position, and the amounts to hold beside what Odoo works
 * out. It answers whole or not at all: one line that is open or not tied holds the document, and says why.
 */
class TaxesOfADocument
{
    public function __construct(private readonly TaxDecisionBook $book, private readonly TaxAnswers $answers, private readonly KindsWithoutALine $withoutALine)
    {
    }

    /**
     * @return array{held: string|null, side: string|null, position: int|null, lines: array<string, array{tax_ids: list<int>, net: string, tax: string, includes_tax: bool|null, includes_tax_there: bool|null}>}
     *     `tax_ids` empty is a line that carries no tax, which was decided, and is not "none was found"; `includes_tax_there`
     *     says whether the tax of Odoo expects it inside the price, so a price is sent as `net` plus `tax` where it does and as `net` where it does not
     */
    public function of(OdooScope $scope, string $type, string $id): array
    {
        $rows = $scope->legalEntityId === null ? collect() : $this->book->ofDocument(legalEntityId: $scope->legalEntityId, type: $type, id: $id);
        if ($rows->isEmpty()) {
            return $this->held('tax_never_asked');
        }
        $open = $rows->first(static fn (OdooTaxDecision $row): bool => $row->treatment === TaxTreatment::NotDecided);
        if ($open !== null) {
            return $this->held((string) $open->missing);
        }
        if ($this->comesToAnotherTotal($rows)) {
            return $this->held('tax_total_is_not_what_was_charged');
        }
        $decided = $rows->first();
        $side = $this->answers->sideOn(country: $decided->country, day: $decided->tax_date->format('Y-m-d'), knownAt: $decided->decided_at);

        $ties = OdooTaxTie::query()->where('scope_id', $scope->id)->whereIn('rule_id', $rows->pluck('rule_id')->filter()->unique())->get()->keyBy('rule_id');
        $withoutALine = $this->withoutALine->of(scopeId: $scope->id);
        $lines = [];
        $positions = [];
        foreach ($rows as $row) {
            $lines[$row->ref_line] ??= ['tax_ids' => [], 'net' => (string) $row->net, 'tax' => '0', 'includes_tax' => $row->price_includes_tax, 'includes_tax_there' => null];
            if ($row->rule_id === null) {
                continue;
            }
            $tie = $ties->get($row->rule_id);
            if ($tie === null && !$row->treatment->hasARate() && $withoutALine->contains(KindsWithoutALine::kind(direction: $row->direction, treatment: $row->treatment))) {
                continue;
            }
            if ($tie === null || $tie->confirmed_at === null) {
                return $this->held('tax_not_tied:' . $row->rule_code);
            }
            if (($tie->differences ?? []) !== []) {
                return $this->held('tax_tie_differs:' . $row->rule_code);
            }
            $lines[$row->ref_line]['tax_ids'][] = $tie->odoo_tax_id;
            if ($row->tax_kind === TaxKind::Consumption) {
                $lines[$row->ref_line]['tax'] = (string) $row->tax;
                $lines[$row->ref_line]['includes_tax_there'] = (bool) ($tie->last_read['price_include'] ?? false);
                $positions[] = $tie->odoo_fiscal_position_id;
            }
        }
        $positions = array_unique($positions);

        // A document has one fiscal position. Lines that ask for different ones are for a person, not for the first of them.
        return count($positions) > 1
            ? $this->held('tax_positions_conflict')
            : ['held' => null, 'side' => $side, 'position' => $positions === [] ? null : reset($positions), 'lines' => $lines];
    }

    /**
     * The customer paid the prices and the tax that was charged beside them. Where the rules come to another tax, the document would ask for another
     * total than was paid, and no document may do that. A tax that stands inside the price leaves the total alone and is only shown in the report.
     *
     * @param Collection<int, OdooTaxDecision> $rows
     */
    private function comesToAnotherTotal(Collection $rows): bool
    {
        $beside = $rows->filter(static fn (OdooTaxDecision $row): bool => $row->tax_kind === TaxKind::Consumption && $row->price_includes_tax === false && $row->corrects_id === null && $row->treatment !== TaxTreatment::ReverseCharge && $row->charged_tax !== null);
        if ($beside->isEmpty()) {
            return false;
        }
        $decimals = (int) $beside->first()->decimals;

        return !Money::sum($beside->pluck('charged_tax'))->round($decimals)->equals(Money::sum($beside->map(static fn (OdooTaxDecision $row): string => (string) ($row->tax ?? '0')))->round($decimals));
    }

    /** @return array{held: string, side: null, position: null, lines: array{}} */
    private function held(string $because): array
    {
        return ['held' => $because, 'side' => null, 'position' => null, 'lines' => []];
    }
}
