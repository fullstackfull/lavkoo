<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxDecision;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use Illuminate\Support\Collection;

/** The one door the other parts of the work with Odoo use for a tax: ask, correct, and ask whether a document has to wait. */
class TaxDesk
{
    public function __construct(
        private readonly TaxDecider $decider,
        private readonly TaxDecisionBook $book,
        private readonly TaxCorrector $corrector,
        private readonly TaxSwitches $switches,
    ) {
    }

    /**
     * Decides the lines of one document and keeps the answers. With the switch of the company off it does nothing and answers with nothing.
     *
     * @param list<TaxQuestion> $questions the lines of ONE document
     * @return Collection<int, OdooTaxDecision>
     */
    public function ask(array $questions): Collection
    {
        $questions = array_values(array_filter(
            $questions,
            fn (TaxQuestion $question): bool => $this->switches->isOn(TaxSwitches::DECIDE, $question->legalEntityId),
        ));
        $kept = collect();
        foreach ($this->decider->decideAll($questions) as $index => $answers) {
            $kept = $kept->concat($this->book->keep(question: $questions[$index], answers: $answers));
        }

        return $kept;
    }

    /** @return Collection<int, OdooTaxDecision> */
    public function giveBack(int $legalEntityId, LocalRef $original, LocalRef $correction, string $amount, string $taxDate): Collection
    {
        return $this->switches->isOn(TaxSwitches::DECIDE, $legalEntityId)
            ? $this->corrector->correct(legalEntityId: $legalEntityId, original: $original, correction: $correction, amount: $amount, taxDate: $taxDate)
            : collect();
    }

    /**
     * Why a document has to wait, or null when it may go on. Only this document waits: another one, of the same company too, is asked by itself.
     * A document nobody asked about waits as well, because "never asked" is as far from zero as "not decided".
     */
    public function heldBecause(int $legalEntityId, string $type, string $id): ?string
    {
        if (!$this->switches->isOn(TaxSwitches::HOLD, $legalEntityId)) {
            return null;
        }
        $rows = $this->book->ofDocument(legalEntityId: $legalEntityId, type: $type, id: $id);

        return $rows->isEmpty()
            ? 'tax_never_asked'
            : $rows->first(static fn (OdooTaxDecision $row): bool => $row->treatment === TaxTreatment::NotDecided)?->missing;
    }
}
