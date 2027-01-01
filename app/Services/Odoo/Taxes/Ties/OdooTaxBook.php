<?php

namespace App\Services\Odoo\Taxes\Ties;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxMethod;
use App\Enums\Odoo\TaxRounding;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxTie;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/**
 * Which tax of Odoo carries out which rule of ours. The taxes and fiscal positions are READ and chosen by a person; none is made or changed there. A
 * tie counts only while both sides say the same: the same rate, the same way of working out, the same side of the price, the same use.
 */
class OdooTaxBook
{
    public const TAX = 'account.tax';
    public const POSITION = 'account.fiscal.position';

    /** The model that stood between a position and its taxes until release 18; from 19 on a position names its taxes directly. */
    private const POSITION_LINE = 'account.fiscal.position.tax';

    private const COMPANY = 'res.company';
    private const COMPANY_ROUNDING = 'tax_calculation_rounding_method';

    public const TAX_FIELDS = ['name', 'type_tax_use', 'amount_type', 'amount', 'price_include', 'include_base_amount', 'active', 'company_id', 'country_id'];

    public function __construct(private readonly ReadsOdoo $odoo)
    {
    }

    /** @return iterable<RemoteRecord> */
    public function taxes(OdooScope $scope): iterable
    {
        return $this->odoo->all($scope, self::TAX, [['active', '=', true]], self::TAX_FIELDS);
    }

    /** @return iterable<RemoteRecord> */
    public function positions(OdooScope $scope): iterable
    {
        return $this->odoo->all($scope, self::POSITION, [['active', '=', true]], ['name', 'company_id', 'country_id']);
    }

    /** Ties a rule to a tax as it is read now. What differs is written beside it, and a tie that differs carries nothing. */
    public function tie(OdooScope $scope, OdooTaxRule $rule, int $taxId, ?int $positionId, int $by): ?OdooTaxTie
    {
        $tax = $this->odoo->one($scope, new RemoteRef(model: self::TAX, id: $taxId), self::TAX_FIELDS);
        if ($tax === null || $scope->legalEntityId === null || $rule->legal_entity_id !== $scope->legalEntityId) {
            return null;
        }
        $position = $positionId === null ? null : $this->odoo->one($scope, new RemoteRef(model: self::POSITION, id: $positionId), ['name']);
        if ($positionId !== null && $position === null) {
            return null;
        }

        return OdooTaxTie::query()->updateOrCreate(['scope_id' => $scope->id, 'rule_id' => $rule->id], [
            'legal_entity_id' => $rule->legal_entity_id,
            'odoo_company_id' => $scope->companyId,
            'odoo_tax_id' => $taxId,
            'odoo_tax_name' => (string) $tax->values['name'],
            'odoo_fiscal_position_id' => $positionId,
            'odoo_fiscal_position_name' => $position === null ? null : (string) $position->values['name'],
            'last_read' => $tax->values,
            'differences' => $this->standingDifferences(rule: $rule, scope: $scope, tax: $tax->values),
            'read_at' => now(),
            'confirmed_by' => $by,
            'confirmed_at' => now(),
        ]);
    }

    /** Reads the taxes of a scope's ties again. A tax that is gone is a difference and removes nothing. @return Collection<int, OdooTaxTie> */
    public function readAgain(OdooScope $scope): Collection
    {
        $ties = OdooTaxTie::query()->where('scope_id', $scope->id)->get();
        foreach ($ties as $tie) {
            $tax = $this->odoo->one($scope, new RemoteRef(model: self::TAX, id: $tie->odoo_tax_id), self::TAX_FIELDS);
            $this->remember(tie: $tie, scope: $scope, tax: $tax?->values);
        }

        return $ties;
    }

    /** @param array<string, mixed>|null $tax */
    public function remember(OdooTaxTie $tie, OdooScope $scope, ?array $tax): void
    {
        $rule = OdooTaxRule::query()->find($tie->rule_id);
        $tie->fill([
            'last_read' => $tax ?? $tie->last_read,
            'differences' => $tax === null || $rule === null ? ['gone'] : $this->standingDifferences(rule: $rule, scope: $scope, tax: $tax),
            'read_at' => now(),
        ])->save();
    }

    /**
     * The tax itself and the way its company rounds: ten lines of 0.005 and one of 3.705 with 10% are 0.381 by line and 0.376 by document.
     *
     * @param array<string, mixed> $tax
     * @return list<string>
     */
    public function standingDifferences(OdooTaxRule $rule, OdooScope $scope, array $tax): array
    {
        $rounding = $rule->treatment->hasARate() ? $this->roundingOf($scope) : null;

        return [...$this->differences(rule: $rule, scope: $scope, tax: $tax), ...($rounding === null || $rounding === $rule->rounding ? [] : ['rounding'])];
    }

    /**
     * @param array<string, mixed> $tax
     * @return list<string>
     */
    public function differences(OdooTaxRule $rule, OdooScope $scope, array $tax): array
    {
        $company = is_array($tax['company_id'] ?? null) ? (int) $tax['company_id'][0] : (int) ($tax['company_id'] ?? 0);
        $rate = $rule->treatment->hasARate() ? (string) $rule->rate : '0';
        $use = $rule->direction === TaxDirection::Sale ? 'sale' : 'purchase';
        $kinds = match (true) {
            !$rule->treatment->hasARate() => ['percent', 'fixed'],
            $rule->method === TaxMethod::Fixed => ['fixed'],
            default => ['percent'],
        };

        return array_keys(array_filter([
            'company' => $company !== $scope->companyId,
            'active' => ($tax['active'] ?? true) !== true,
            'use' => ($tax['type_tax_use'] ?? null) !== $use,
            'method' => !in_array($tax['amount_type'] ?? null, $kinds, true),
            // Odoo keeps four decimals of a rate, so that is as far as the two can be compared.
            'rate' => !Money::of((string) ($tax['amount'] ?? '0'))->round(4)->equals(Money::of($rate)->round(4)),
            'next_base' => (bool) ($tax['include_base_amount'] ?? false) !== $rule->enters_next_base,
        ]));
    }

    /** What a server of this scope can tell of the ways it rounds and the taxes of its positions, by what it has and not by its release. @return array{positions_name_taxes: bool, rounding: string|null} */
    public function habits(OdooScope $scope): array
    {
        return ['positions_name_taxes' => !$this->odoo->has($scope, self::POSITION_LINE), 'rounding' => $this->roundingOf($scope)?->value];
    }

    private function roundingOf(OdooScope $scope): ?TaxRounding
    {
        if (!$this->odoo->has($scope, self::COMPANY, [self::COMPANY_ROUNDING])) {
            return null;
        }
        $company = $this->odoo->one($scope, new RemoteRef(model: self::COMPANY, id: $scope->companyId), [self::COMPANY_ROUNDING]);

        return match ($company?->values[self::COMPANY_ROUNDING] ?? null) {
            'round_per_line' => TaxRounding::Line,
            'round_globally' => TaxRounding::Document,
            default => null,
        };
    }
}
