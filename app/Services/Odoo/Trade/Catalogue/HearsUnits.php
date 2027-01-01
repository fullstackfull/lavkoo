<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradeUnit;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\HearsByPlan;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\RemoteValue;

/**
 * Hears the units of measure. Up to 18 a unit is bigger or smaller than the reference of its category; from 19 on there are no categories, and a unit is so many of another, up to the
 * one that is measured by none.
 */
final class HearsUnits extends HearsByPlan
{
    public const MODEL = 'uom.uom';

    public function domain(): OdooDomain
    {
        return OdooDomain::Catalogue;
    }

    public function model(): string
    {
        return self::MODEL;
    }

    public function fields(OdooScope $scope): array
    {
        return $this->door->odoo->has(scope: $scope, model: self::MODEL, fields: ['category_id'])
            ? ['name', 'active', 'category_id', 'uom_type', 'factor', 'factor_inv']
            : ['name', 'active', 'factor', 'parent_path'];
    }

    public function where(OdooScope $scope): array
    {
        return [['active', 'in', [true, false]]];
    }

    protected function plan(OdooScope $scope, RemoteRecord $record): Plan
    {
        $measure = RemoteValue::came(record: $record, field: 'category_id') ? $this->byCategory($record) : $this->byTree($record);
        $name = RemoteValue::text(record: $record, field: 'name') ?? '';
        if ($measure === null || $name === '') {
            return $this->refuse(scope: $scope, record: $record, reason: 'the_measure_of_the_unit_cannot_be_read', label: $name);
        }
        $facts = $measure + ['name' => mb_substr($name, 0, 191), 'is_active' => RemoteValue::yes(record: $record, field: 'active')];
        $key = ['scope_id' => $scope->id, 'remote_id' => $record->ref->id];
        $known = TradeUnit::where($key)->first();
        $isTheSame = $known !== null && $known->name === $facts['name'] && $known->family === $facts['family'] && $known->is_active === $facts['is_active']
            && bccomp((string) $known->numerator, $facts['numerator'], 12) === 0 && bccomp((string) $known->denominator, $facts['denominator'], 12) === 0;

        return $isTheSame
            ? Plan::nothing(InboundResult::Unchanged)
            : new Plan(result: $known === null ? InboundResult::Created : InboundResult::Updated, do: static fn () => TradeUnit::updateOrCreate($key, $facts));
    }

    /** @return array{family: string, numerator: string, denominator: string}|null */
    private function byCategory(RemoteRecord $record): ?array
    {
        $category = RemoteValue::id(record: $record, field: 'category_id');
        $ratio = match (RemoteValue::text(record: $record, field: 'uom_type')) {
            'reference' => ['1', '1'],
            // The rounder of the two figures of Odoo is the one a person typed: `factor_inv` of a bigger unit, `factor` of a smaller one.
            'bigger' => [RemoteValue::amount(record: $record, field: 'factor_inv'), '1'],
            'smaller' => ['1', RemoteValue::amount(record: $record, field: 'factor')],
            default => [null, null],
        };

        return $this->measure(family: $category === null ? null : "category:{$category}", numerator: $ratio[0], denominator: $ratio[1]);
    }

    /** @return array{family: string, numerator: string, denominator: string}|null */
    private function byTree(RemoteRecord $record): ?array
    {
        $root = strstr((string) RemoteValue::text(record: $record, field: 'parent_path'), '/', true);

        return $this->measure(family: $root === false || $root === '' ? null : "reference:{$root}", numerator: RemoteValue::amount(record: $record, field: 'factor'), denominator: '1');
    }

    /** @return array{family: string, numerator: string, denominator: string}|null */
    private function measure(?string $family, ?string $numerator, ?string $denominator): ?array
    {
        return $family !== null && $numerator !== null && $denominator !== null && bccomp($numerator, '0', 12) === 1 && bccomp($denominator, '0', 12) === 1
            ? ['family' => $family, 'numerator' => $numerator, 'denominator' => $denominator]
            : null;
    }
}
