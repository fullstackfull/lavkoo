<?php

namespace App\Services\Odoo\Trade;

use App\Enums\Odoo\InboundResult;
use App\Models\Odoo\TradeQuestion;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use Illuminate\Support\Facades\DB;

/** A hearer that judges first and acts after: `plan` changes nothing, whoever asks. */
abstract class HearsByPlan implements HearsOdoo
{
    public function __construct(protected readonly TradeDoor $door)
    {
    }

    abstract protected function plan(OdooScope $scope, RemoteRecord $record): Plan;

    public function where(OdooScope $scope): array
    {
        return [];
    }

    public function alsoChangesWith(): array
    {
        return [];
    }

    final public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->judge(scope: $scope, record: $record)->result;
    }

    final public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return DB::transaction(function () use ($scope, $record): InboundResult {
            $plan = $this->judge(scope: $scope, record: $record);
            if ($plan->do !== null) {
                ($plan->do)();
            }

            return $plan->result;
        });
    }

    /** A record of another company never reaches a shop, even where the reading let it through. */
    private function judge(OdooScope $scope, RemoteRecord $record): Plan
    {
        $company = RemoteValue::id(record: $record, field: 'company_id');
        if (!$this->door->isOpen(scope: $scope, domain: $this->domain()) || ($company !== null && $company !== $scope->companyId)) {
            return Plan::nothing(InboundResult::OutOfScope);
        }

        return $this->plan(scope: $scope, record: $record);
    }

    /** @param array<string, mixed> $details */
    protected function refuse(OdooScope $scope, RemoteRecord $record, string $reason, string $label, array $details = []): Plan
    {
        return new Plan(result: InboundResult::Refused, do: fn () => $this->door->questions->ask(
            scope: $scope, domain: $this->domain(), kind: TradeQuestion::KIND_REFUSED, reason: $reason, remote: $record->ref, label: $label, details: $details,
        ));
    }

    /** @param array<string, mixed> $details */
    protected function askWhich(OdooScope $scope, RemoteRecord $record, string $reason, string $label, array $details): Plan
    {
        return new Plan(result: InboundResult::NeedsTying, do: fn () => $this->door->questions->ask(
            scope: $scope, domain: $this->domain(), kind: TradeQuestion::KIND_TIE, reason: $reason, remote: $record->ref, label: $label, details: $details,
        ));
    }

    /**
     * The end of a comparison: what was taken is written by `$write`, the agreed values are kept, conflicts are asked, and what is settled is closed.
     *
     * @param callable(array<string, string|null>): void $write
     */
    protected function settle(OdooScope $scope, RemoteRecord $record, LocalRef $local, Merged $merged, string $label, callable $write): Plan
    {
        $result = match (true) {
            $merged->conflicts !== [] => InboundResult::Conflict,
            $merged->take !== [] => InboundResult::Updated,
            default => $this->isAnEcho(scope: $scope, record: $record, local: $local, merged: $merged) ? InboundResult::Echo : InboundResult::Unchanged,
        };

        return new Plan(result: $result, do: function () use ($scope, $record, $local, $merged, $label, $write): void {
            if ($merged->take !== []) {
                $write($merged->take);
            }
            $this->door->agree(scope: $scope, local: $local, remote: $record->ref, agreed: $merged->agreed);
            if ($merged->conflicts !== []) {
                $this->door->askAboutConflicts(scope: $scope, domain: $this->domain(), merged: $merged, offers: 'odoo', remote: $record->ref, local: $local, label: $label);
            } else {
                $this->door->questions->close(scope: $scope, remote: $record->ref);
            }
        });
    }

    /** Both sides hold what they agreed on: this is our own write coming back, and no news. */
    private function isAnEcho(OdooScope $scope, RemoteRecord $record, LocalRef $local, Merged $merged): bool
    {
        $last = $this->door->links->lastAgreed(scope: $scope, local: $local, model: $record->ref->model);

        foreach ($merged->agreed as $field => $value) {
            if (($last[$field] ?? null) !== $value) {
                return false;
            }
        }

        return $merged->agreed !== [];
    }
}
