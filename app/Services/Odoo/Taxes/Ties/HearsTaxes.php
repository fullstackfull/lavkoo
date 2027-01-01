<?php

namespace App\Services\Odoo\Taxes\Ties;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooTaxRule;
use App\Models\OdooTaxTie;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use Illuminate\Support\Collection;

/** Hears that a tax changed in Odoo. It changes no rule here and no decision: it writes down what Odoo says now and stops the ties that no longer agree. */
class HearsTaxes implements HearsOdoo
{
    public function __construct(private readonly OdooTaxBook $book)
    {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Taxes;
    }

    public function model(): string
    {
        return OdooTaxBook::TAX;
    }

    public function fields(OdooScope $scope): array
    {
        return OdooTaxBook::TAX_FIELDS;
    }

    /** Archived ones too: a tax that was archived is exactly what a tie has to hear of. */
    public function where(OdooScope $scope): array
    {
        return [['active', 'in', [true, false]]];
    }

    public function alsoChangesWith(): array
    {
        return ['account.tax.repartition.line:tax_id'];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        $ties = $this->tiesOf($scope, $record);
        if ($ties->isEmpty()) {
            return InboundResult::OutOfScope;
        }
        $rules = OdooTaxRule::query()->whereKey($ties->pluck('rule_id'))->get()->keyBy('id');
        $differs = $ties->contains(fn (OdooTaxTie $tie): bool => $rules->get($tie->rule_id) === null
            || $this->book->standingDifferences(rule: $rules->get($tie->rule_id), scope: $scope, tax: $record->values) !== []);

        return match (true) {
            $differs => InboundResult::Conflict,
            $ties->every(static fn (OdooTaxTie $tie): bool => self::told($tie->last_read ?? []) == self::told($record->values)) => InboundResult::Unchanged,
            default => InboundResult::Updated,
        };
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        $result = $this->preview($scope, $record);
        foreach ($this->tiesOf($scope, $record) as $tie) {
            $this->book->remember(tie: $tie, scope: $scope, tax: $record->values);
        }

        return $result;
    }

    /** Without the time it was written: a tax that was saved again as it stood has not changed. @param array<string, mixed> $values */
    private static function told(array $values): array
    {
        return array_intersect_key($values, array_flip(OdooTaxBook::TAX_FIELDS));
    }

    /** @return Collection<int, OdooTaxTie> */
    private function tiesOf(OdooScope $scope, RemoteRecord $record): Collection
    {
        return OdooTaxTie::query()->where('scope_id', $scope->id)->where('odoo_tax_id', $record->ref->id)->get();
    }
}
