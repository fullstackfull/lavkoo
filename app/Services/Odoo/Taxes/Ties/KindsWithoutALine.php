<?php

namespace App\Services\Odoo\Taxes\Ties;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxTreatment;
use App\Models\Admin;
use App\Models\OdooTaxKindWithoutALine;
use App\Models\OdooTaxRule;
use App\Services\AuditLogger;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Some books in Odoo have a tax line of 0% for what is exempt or out of scope, others have none. A person says so once for a set of books, for sales or
 * purchases and for one kind; until then a document with such a line waits. A kind with a rate always needs its tax.
 */
class KindsWithoutALine
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public static function isReady(): bool
    {
        return Schema::hasTable('odoo_tax_kinds_without_a_line');
    }

    public static function mayHaveNone(OdooTaxRule $rule): bool
    {
        return self::isReady() && !$rule->treatment->hasARate();
    }

    public static function side(TaxDirection $direction): string
    {
        return $direction->isInput() ? TaxDirection::Purchase->value : TaxDirection::Sale->value;
    }

    /** @return Collection<int, string> the kinds that were said to have none, as `kind()` writes them */
    public function of(int $scopeId): Collection
    {
        return self::isReady()
            ? OdooTaxKindWithoutALine::query()->where('scope_id', $scopeId)->get()->map(static fn (OdooTaxKindWithoutALine $row): string => $row->side . ':' . $row->treatment->value)
            : collect();
    }

    public static function kind(TaxDirection $direction, TaxTreatment $treatment): string
    {
        return self::side($direction) . ':' . $treatment->value;
    }

    public function say(OdooScope $scope, OdooTaxRule $rule, bool $hasNone, Admin $by): bool
    {
        if (!self::mayHaveNone($rule) || $scope->legalEntityId !== $rule->legal_entity_id) {
            return false;
        }
        $kind = ['scope_id' => $scope->id, 'side' => self::side($rule->direction), 'treatment' => $rule->treatment->value];
        DB::transaction(function () use ($kind, $rule, $hasNone, $by): void {
            $hasNone
                ? OdooTaxKindWithoutALine::query()->firstOrCreate($kind, ['legal_entity_id' => $rule->legal_entity_id, 'confirmed_by' => $by->id])
                : OdooTaxKindWithoutALine::query()->where($kind)->delete();
            $this->audit->recordOrFail(action: 'odoo.taxes.kind_without_a_line', subject: ['type' => 'odoo_scope', 'id' => (string) $kind['scope_id']], after: $kind + ['has_none' => $hasNone], country: $rule->country);
        });

        return true;
    }
}
