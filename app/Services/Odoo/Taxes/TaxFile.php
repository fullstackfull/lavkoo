<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxRuleState;
use App\Enums\Odoo\TaxTreatment;
use App\Models\Admin;
use App\Models\LegalEntity;
use App\Models\OdooTaxDecision;
use App\Models\OdooTaxGoodsClass;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxRule;
use App\Services\AuditLogger;
use App\Services\Storefront\StorefrontDecisionRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tax file of a company in a country: what a person writes into it, and what has to be true before a rule in it may decide anything. A rule that
 * is approved is never edited; what changes is written as its next version, so that the old decisions keep the rule they were made by.
 */
class TaxFile
{
    public function __construct(private readonly TaxRuleProof $proof, private readonly AuditLogger $audit)
    {
    }

    public static function isReady(): bool
    {
        return Schema::hasTable('odoo_tax_rules') && Schema::hasTable('odoo_tax_decisions') && Schema::hasTable('legal_entities');
    }

    /** Takes a proposal of the register into the file of a company, still proposed and still off. */
    public function adopt(OdooTaxRule $proposal, LegalEntity $entity): OdooTaxRule
    {
        return $this->write($this->nextVersionOf(rule: $proposal, legalEntityId: $entity->id), 'odoo.taxes.rule.adopted', $entity->country);
    }

    /** The next version of a rule of the company, proposed and off, for whoever has to change something in it. */
    public function revise(OdooTaxRule $rule): OdooTaxRule
    {
        return $this->write($this->nextVersionOf(rule: $rule, legalEntityId: $rule->legal_entity_id), 'odoo.taxes.rule.revised', $rule->country);
    }

    /**
     * @param array<string, mixed> $values
     * @return bool false when the rule is approved or of the register, and nothing was changed
     */
    public function change(OdooTaxRule $rule, array $values): bool
    {
        if ($rule->approved_at !== null || $rule->legal_entity_id === OdooTaxRule::REGISTER) {
            return false;
        }
        $this->write($rule->fill($values), 'odoo.taxes.rule.changed', $rule->country);

        return true;
    }

    /** @return list<string> what keeps the rule from being approved, as names of words; nothing when it may be */
    public function whatIsMissing(OdooTaxRule $rule): array
    {
        $missing = array_keys(array_filter([
            'tax_missing_company' => $rule->legal_entity_id === OdooTaxRule::REGISTER,
            'tax_missing_state' => $rule->state === TaxRuleState::Proposed,
            'tax_missing_source' => blank($rule->source_url) || blank($rule->source_article),
            'tax_missing_reading' => $rule->source_reading !== TaxProposals::READ,
            'tax_missing_first_day' => $rule->begins_on === null,
            'tax_missing_day_order' => $rule->ends_on !== null && $rule->begins_on !== null && $rule->ends_on->lt($rule->begins_on),
            'tax_missing_check' => $rule->last_checked_on === null || blank($rule->checked_by),
            'tax_missing_person' => filled($rule->checked_by) && StorefrontDecisionRecord::namesATool($rule->checked_by),
            'tax_missing_rate' => $rule->treatment->hasARate() && $rule->rate === null,
            'tax_missing_reason' => $rule->state === TaxRuleState::DoesNotApply && blank($rule->reason),
            'tax_missing_no_treatment' => $rule->state === TaxRuleState::DoesNotApply && $rule->treatment !== TaxTreatment::OutsideScope,
        ]));

        return $missing !== [] ? $missing : $this->proof->failuresOf($rule);
    }

    /** @return list<string> what was missing; approved only when nothing was */
    public function approve(OdooTaxRule $rule, Admin $by): array
    {
        $missing = $this->whatIsMissing($rule);
        if ($missing === []) {
            $this->write($rule->fill(['approved_by' => $by->id, 'approved_at' => now()]), 'odoo.taxes.rule.approved', $rule->country);
        }

        return $missing;
    }

    /** Only an approved rule is switched on. Switched off, it stops deciding from now on; what it decided stands. */
    public function switch(OdooTaxRule $rule, bool $isOn): bool
    {
        if ($isOn && $rule->approved_at === null) {
            return false;
        }
        $this->write($rule->fill(['is_on' => $isOn]), $isOn ? 'odoo.taxes.rule.on' : 'odoo.taxes.rule.off', $rule->country);

        return true;
    }

    /** The last day of a rule may be written into it once it is known, and only while no decision was made by it after that day. */
    public function end(OdooTaxRule $rule, string $lastDay): bool
    {
        $isUsedLater = OdooTaxDecision::query()->where('rule_id', $rule->id)->whereNull('corrects_id')->whereDate('tax_date', '>', $lastDay)->exists();
        if ($isUsedLater || $rule->begins_on === null || $lastDay < $rule->begins_on->format('Y-m-d')) {
            return false;
        }
        $this->write($rule->fill(['ends_on' => $lastDay]), 'odoo.taxes.rule.ended', $rule->country);

        return true;
    }

    /**
     * A new registration ends the one before it on the day before.
     *
     * @param array<string, mixed> $values
     */
    public function register(LegalEntity $entity, array $values, Admin $by): OdooTaxRegistration
    {
        return DB::transaction(function () use ($entity, $values, $by): OdooTaxRegistration {
            $kind = $values['tax_kind'] ?? TaxKind::Consumption->value;
            $of = ['legal_entity_id' => $entity->id, 'country' => $entity->country, 'tax_kind' => $kind];
            OdooTaxRegistration::query()->where($of)->whereDate('begins_on', '<', $values['begins_on'])
                ->where(static fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $values['begins_on']))
                ->update(['ends_on' => date('Y-m-d', strtotime($values['begins_on'] . ' -1 day'))]);

            $registration = OdooTaxRegistration::query()->where($of)->whereDate('begins_on', $values['begins_on'])->first() ?? new OdooTaxRegistration($of);
            $registration->fill($values + ['confirmed_by' => $by->id, 'confirmed_at' => now()])->save();
            $this->audit->recordOrFail(
                action: 'odoo.taxes.registration',
                subject: ['type' => 'legal_entity', 'id' => (string) $entity->id],
                after: array_diff_key($values, ['number' => null]),
                country: $entity->country,
            );

            return $registration;
        });
    }

    public function classGoods(LegalEntity $entity, string $subject, int $subjectId, string $class, ?string $evidence, Admin $by): void
    {
        DB::transaction(function () use ($entity, $subject, $subjectId, $class, $evidence, $by): void {
            OdooTaxGoodsClass::query()->updateOrCreate(
                ['legal_entity_id' => $entity->id, 'country' => $entity->country, 'subject' => $subject, 'subject_id' => $subjectId],
                ['goods_class' => $class, 'evidence' => $evidence, 'confirmed_by' => $by->id],
            );
            $this->audit->recordOrFail(
                action: 'odoo.taxes.goods_class',
                subject: ['type' => $subject, 'id' => (string) $subjectId],
                after: ['class' => $class, 'evidence' => $evidence],
                country: $entity->country,
            );
        });
    }

    private function nextVersionOf(OdooTaxRule $rule, int $legalEntityId): OdooTaxRule
    {
        $version = (int) OdooTaxRule::query()
            ->where(['legal_entity_id' => $legalEntityId, 'country' => $rule->country, 'code' => $rule->code])
            ->max('version');

        return $rule->replicate(['approved_by', 'approved_at'])->fill([
            'legal_entity_id' => $legalEntityId,
            'version' => $version + 1,
            'state' => TaxRuleState::Proposed->value,
            'is_on' => false,
        ]);
    }

    private function write(OdooTaxRule $rule, string $action, string $country): OdooTaxRule
    {
        return DB::transaction(function () use ($rule, $action, $country): OdooTaxRule {
            $before = $rule->exists ? array_intersect_key($rule->getOriginal(), $rule->getDirty()) : null;
            $after = $rule->getDirty();
            $rule->save();
            $this->audit->recordOrFail(
                action: $action,
                subject: ['type' => 'tax_rule', 'id' => (string) $rule->id],
                before: $before === null ? null : array_map(static fn (mixed $value): mixed => is_scalar($value) || $value === null ? $value : json_encode($value), $before),
                after: $after,
                country: $country,
            );

            return $rule;
        });
    }
}
