<?php

namespace App\Services\Odoo\Documents\Hearing;

use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\InboundResult;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Documents\State\DocumentBook;
use Illuminate\Database\Eloquent\Builder;

/**
 * Takes back what became of a document of ours: its state, its number, what is open of it. It is written down to be shown, and nothing follows from it here: no order is
 * paid, no money given back, no parcel sent, no message written.
 */
abstract class HearsADocument implements HearsOdoo
{
    /** A document that is settled is looked at this long, for a correction a person makes in Odoo. */
    private const DAYS_AFTER_IT_IS_SETTLED = 180;

    public function __construct(private readonly DocumentBook $book)
    {
    }

    /** Only documents that are tied here. What others keep in the same books is not asked for. */
    public function where(OdooScope $scope): array
    {
        return [['company_id', '=', $scope->companyId], ['id', 'in', $this->tied(scope: $scope)->distinct()->pluck('odoo_id')->map(intval(...))->all()]];
    }

    public function alsoChangesWith(): array
    {
        return [];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->tied(scope: $scope)->where('odoo_id', $record->ref->id)->exists() ? InboundResult::Updated : InboundResult::OutOfScope;
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        $result = InboundResult::OutOfScope;
        foreach ($this->tied(scope: $scope)->where('odoo_id', $record->ref->id)->get() as $document) {
            $saw = $this->book->saw(scope: $scope, kind: $document->kind, of: new LocalRef(type: $document->ref_type, id: $document->ref_id, line: $document->ref_line), there: $record);
            $hasChanged = array_diff(array_keys($saw->getChanges()), ['read_at', 'updated_at']) !== [];
            $result = $hasChanged || $result === InboundResult::Updated ? InboundResult::Updated : InboundResult::Unchanged;
        }

        return $result;
    }

    /** @return Builder<OdooDocument> */
    private function tied(OdooScope $scope): Builder
    {
        return OdooDocument::query()->where('scope_id', $scope->id)->where('odoo_model', $this->model())->whereNotNull('odoo_id')->where(static fn (Builder $document) => $document
            ->whereIn('state', [DocumentState::Draft, DocumentState::Differs])->orWhere('amount_open', '!=', 0)->orWhere('updated_at', '>=', now()->subDays(self::DAYS_AFTER_IT_IS_SETTLED)));
    }
}
