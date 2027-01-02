<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxDecision;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Taxes\Data\TaxAnswer;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what was decided. A decision stands as it was made: asking again gives back the same row, whatever the rules say today. Only a line that was
 * not decided is asked again, and a changed document comes with a version of its own, which sets the older one aside without erasing it.
 */
class TaxDecisionBook
{
    /**
     * @param list<TaxAnswer> $answers
     * @return Collection<int, OdooTaxDecision>
     */
    public function keep(TaxQuestion $question, array $answers): Collection
    {
        return DB::transaction(function () use ($question, $answers): Collection {
            $this->writeTheFirstTime(question: $question, answers: $answers);
            $standing = $this->rowsOf(legalEntityId: (int) $question->legalEntityId, of: $question->of, isLocked: true);
            if ($standing->isNotEmpty() && $standing->every(static fn (OdooTaxDecision $row): bool => $row->treatment->isDecided())) {
                $this->setOlderVersionsAside($question);

                return $standing;
            }

            foreach ($answers as $answer) {
                $kept = $standing->first(static fn (OdooTaxDecision $row): bool => $row->tax_kind === $answer->kind);
                if ($kept?->treatment->isDecided() === true) {
                    continue;
                }
                OdooTaxDecision::query()->updateOrCreate(
                    $this->key($question->legalEntityId, $question->of) + ['tax_kind' => $answer->kind->value],
                    $this->values(question: $question, answer: $answer),
                );
            }
            $this->dropWhatIsNoLongerAsked(standing: $standing, answers: $answers);
            $this->setOlderVersionsAside($question);

            return $this->rowsOf(legalEntityId: (int) $question->legalEntityId, of: $question->of, isLocked: true);
        }, attempts: 3);
    }

    /**
     * A line nobody asked about is written in one statement that finds or makes its row, and whoever asks at the same moment waits for it. Locking first
     * what is not there yet would let each of them hold the empty place against the others, and the database would refuse all but one.
     *
     * @param list<TaxAnswer> $answers
     */
    private function writeTheFirstTime(TaxQuestion $question, array $answers): void
    {
        $key = $this->key($question->legalEntityId, $question->of);
        if ($answers === [] || OdooTaxDecision::query()->where($key)->exists()) {
            return;
        }

        $rows = array_map(
            fn (TaxAnswer $answer): array => (new OdooTaxDecision($key + ['tax_kind' => $answer->kind->value] + $this->values(question: $question, answer: $answer)))->getAttributes(),
            $answers,
        );
        // The update says what already stands there, so a row another one wrote stays as it was written.
        OdooTaxDecision::query()->upsert(values: $rows, uniqueBy: [...array_keys($key), 'tax_kind'], update: ['ref_type' => $question->of->type]);
    }

    /** @return Collection<int, OdooTaxDecision> the rows of exactly this line and version */
    public function rowsOf(int $legalEntityId, LocalRef $of, bool $isLocked = false): Collection
    {
        return OdooTaxDecision::query()
            ->where($this->key($legalEntityId, $of))
            ->when($isLocked, static fn ($query) => $query->lockForUpdate())
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, OdooTaxDecision> every standing row of a document, whatever its lines and versions */
    public function ofDocument(int $legalEntityId, string $type, string $id): Collection
    {
        return OdooTaxDecision::query()->standing()->ofDocument($legalEntityId, $type, $id)->orderBy('id')->get();
    }

    /** Lines an edit took out of a document stop counting and stay readable. @param list<string> $exceptLines */
    public function setLinesAside(int $legalEntityId, string $type, string $id, array $exceptLines): void
    {
        OdooTaxDecision::query()
            ->standing()
            ->ofDocument($legalEntityId, $type, $id)
            ->whereNull('corrects_id')
            ->whereNotIn('ref_line', $exceptLines)
            ->update(['replaced_at' => now()]);
    }

    /** @return array<string, int|string> */
    public function key(?int $legalEntityId, LocalRef $of): array
    {
        return [
            'legal_entity_id' => (int) $legalEntityId,
            'ref_type' => $of->type,
            'ref_id' => $of->id,
            'ref_line' => $of->line,
            'ref_version' => $of->version,
        ];
    }

    /** @return array<string, mixed> */
    private function values(TaxQuestion $question, TaxAnswer $answer): array
    {
        return [
            'channel' => $question->channel,
            'subject' => $question->subject,
            'country' => (string) $question->country,
            'direction' => $question->direction->value,
            'treatment' => $answer->treatment->value,
            'missing' => $answer->missing(),
            'rule_id' => $answer->ruleId,
            'rule_code' => $answer->rule['code'] ?? null,
            'rule' => $answer->rule,
            'registration_id' => $answer->registrationId,
            'tax_date' => $question->taxDate,
            'currency' => (string) $question->currency,
            'decimals' => $question->decimals,
            'price_includes_tax' => $question->priceIncludesTax,
            'priced' => $question->amount,
            'net' => $answer->net,
            'tax' => $answer->tax,
            'deductible' => $answer->deductible,
            'not_deductible' => $answer->notDeductible,
            'charged_tax' => $answer->kind === TaxKind::Consumption ? ($question->chargedTax ?? $question->collectedTax) : null,
            'facts' => [
                'known' => array_filter($question->everyFact(), static fn (?string $value): bool => $value !== null),
                'evidence' => $question->evidence,
                'collected_by' => $question->collectedBy,
                'collected_tax' => $question->collectedTax,
                'quantity' => $question->quantity,
            ],
            'fingerprint' => $question->fingerprint(),
            'decided_at' => $answer->treatment->isDecided() ? now() : null,
        ];
    }

    /**
     * An undecided row of a tax the line turned out not to meet goes away; a decided one never does.
     *
     * @param Collection<int, OdooTaxDecision> $standing
     * @param list<TaxAnswer> $answers
     */
    private function dropWhatIsNoLongerAsked(Collection $standing, array $answers): void
    {
        $asked = array_map(static fn (TaxAnswer $answer): TaxKind => $answer->kind, $answers);
        $gone = $standing->filter(static fn (OdooTaxDecision $row): bool => !$row->treatment->isDecided() && !in_array($row->tax_kind, $asked, true));

        OdooTaxDecision::query()->whereKey($gone->modelKeys())->where('treatment', TaxTreatment::NotDecided->value)->delete();
    }

    private function setOlderVersionsAside(TaxQuestion $question): void
    {
        if ($question->of->version === '') {
            return;
        }
        $key = $this->key($question->legalEntityId, $question->of);
        unset($key['ref_version']);

        OdooTaxDecision::query()
            ->where($key)
            ->where('ref_version', '!=', $question->of->version)
            ->whereNull('replaced_at')
            ->whereNull('corrects_id')
            ->where('id', '<', OdooTaxDecision::query()->where($this->key($question->legalEntityId, $question->of))->min('id'))
            ->update(['replaced_at' => now()]);
    }
}
