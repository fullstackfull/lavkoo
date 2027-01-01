<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Category;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\HearsByPlan;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\RemoteValue;

/**
 * Hears a category of Odoo, only to tie it. The menu of the shop is the shop's: no category is made, renamed or moved from there. One that is needed by an article and is not tied is
 * proposed with the categories here of the same name.
 */
final class HearsCategories extends HearsByPlan
{
    public function domain(): OdooDomain
    {
        return OdooDomain::Catalogue;
    }

    public function model(): string
    {
        return 'product.category';
    }

    public function fields(OdooScope $scope): array
    {
        return ['name', 'complete_name', 'parent_id'];
    }

    protected function plan(OdooScope $scope, RemoteRecord $record): Plan
    {
        if ($this->door->links->localOf(scope: $scope, remote: $record->ref, type: 'category') !== null) {
            return Plan::nothing(InboundResult::Unchanged);
        }
        $name = RemoteValue::text(record: $record, field: 'name') ?? '';
        $candidates = Category::withoutGlobalScopes()->where('name', $name)->orderBy('id')->limit(20)->get()
            ->map(static fn (Category $category): array => ['category_id' => $category->id, 'name' => (string) $category->getRawOriginal('name')])->all();
        $details = ['candidates' => $candidates];
        $reason = $candidates === [] ? 'no_category_here_has_its_name' : 'a_category_here_has_its_name';
        if ($this->door->questions->whatToDoWith(scope: $scope, remote: $record->ref, local: null, reason: $reason, details: $details) === 'apart') {
            return Plan::nothing(InboundResult::OutOfScope);
        }

        return $this->askWhich(scope: $scope, record: $record, reason: $reason, label: RemoteValue::text(record: $record, field: 'complete_name') ?? $name, details: $details);
    }
}
