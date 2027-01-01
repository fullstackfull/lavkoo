<?php

namespace App\Services\Odoo\Documents\State;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Data\GivenMoney;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\OdooAnswer;
use App\Services\OperationalCosts\Support\Money;

/** Writes down where each document stands, so that one that was never sent says why. */
class DocumentBook
{
    private const STATES = [
        'draft' => DocumentState::Draft,
        'posted' => DocumentState::Posted,
        'in_process' => DocumentState::Posted,
        'paid' => DocumentState::Posted,
        'cancel' => DocumentState::Cancelled,
        'canceled' => DocumentState::Cancelled,
        'rejected' => DocumentState::Cancelled,
    ];

    public function __construct(private readonly NamesReferences $references, private readonly OpenChoices $choices)
    {
    }

    /** Under which of its two names the money of a refund was told, or is to be: the gateway may have sent it before the desk wrote it down, or after. */
    public function nameOfTheMoney(OdooScope $scope, GivenMoney $given): LocalRef
    {
        return $given->sentAs === null || $this->isToldAs(scope: $scope, kind: DocumentKind::Refund, of: $given->ref) ? $given->ref : $given->sentAs;
    }

    public function isToldAs(OdooScope $scope, DocumentKind $kind, LocalRef $of): bool
    {
        return $this->of(scope: $scope, kind: $kind, of: $of)?->odoo_id !== null;
    }

    public function waits(OdooScope $scope, DocumentKind $kind, LocalRef $of, DocumentWaits $because, ?int $orderId = null): OdooDocument
    {
        $this->choices->note(because: $because);
        $document = $this->row(scope: $scope, kind: $kind, of: $of, orderId: $orderId);
        $isInOdoo = $document->odoo_id !== null;
        $document->fill([
            'state' => $isInOdoo ? $document->state : DocumentState::Waiting,
            'reason' => $because->reason,
            'reason_about' => $because->about === '' ? null : mb_substr($because->about, 0, 191),
        ])->save();

        return $document;
    }

    /** Takes what Odoo says of the document. Where it does not come to what the shop says, it differs, whatever its state there is. */
    public function saw(OdooScope $scope, DocumentKind $kind, LocalRef $of, RemoteRecord $there, ?Money $told = null, ?int $orderId = null): OdooDocument
    {
        $document = $this->row(scope: $scope, kind: $kind, of: $of, orderId: $orderId);
        $told ??= Money::ofNullable($document->amount_told);
        $total = OdooAnswer::money(record: $there, field: 'amount_total') ?? OdooAnswer::money(record: $there, field: 'amount');
        $state = self::STATES[OdooAnswer::text(record: $there, field: 'state') ?? ''] ?? DocumentState::Posted;
        $isAnother = $told !== null && $total !== null && !$told->equals($total) && $state !== DocumentState::Cancelled;

        $document->fill([
            'state' => $isAnother ? DocumentState::Differs : $state,
            'reason' => $isAnother ? DocumentWaits::DIFFERS_THERE : null,
            'reason_about' => $isAnother ? "{$told->toStorage()} / {$total->toStorage()}" : null,
            'odoo_model' => $there->ref->model,
            'odoo_id' => $there->ref->id,
            'number' => $state === DocumentState::Draft ? null : OdooAnswer::text(record: $there, field: 'name'),
            'payment_state' => OdooAnswer::text(record: $there, field: 'payment_state'),
            'currency' => OdooAnswer::name(record: $there, field: 'currency_id') ?? $document->currency ?? '',
            'amount_told' => $told?->toStorage(),
            'amount_total' => $total?->toStorage(),
            'amount_tax' => OdooAnswer::money(record: $there, field: 'amount_tax')?->toStorage(),
            'amount_open' => OdooAnswer::money(record: $there, field: 'amount_residual')?->toStorage(),
            'issued_on' => OdooAnswer::day(record: $there, field: 'invoice_date') ?? OdooAnswer::day(record: $there, field: 'date'),
            'due_on' => OdooAnswer::day(record: $there, field: 'invoice_date_due'),
            'read_at' => now(),
        ])->save();

        return $document;
    }

    /** A ticket and the part of a day it is told in. It is no document of its own. */
    public function places(OdooScope $scope, PaidOrder $order, string $part): void
    {
        $of = new LocalRef(type: 'order', id: (string) $order->id);
        $this->row(scope: $scope, kind: DocumentKind::TillTicket, of: $of, orderId: $order->id)->fill(['reference' => $part, 'currency' => $order->currency, 'amount_told' => $order->total->toStorage()])->save();
    }

    public function of(OdooScope $scope, DocumentKind $kind, LocalRef $of): ?OdooDocument
    {
        return OdooDocument::query()->where($this->key(scope: $scope, kind: $kind, of: $of))->first();
    }

    private function row(OdooScope $scope, DocumentKind $kind, LocalRef $of, ?int $orderId): OdooDocument
    {
        $document = OdooDocument::query()->withoutGlobalScopes()->createOrFirst($this->key(scope: $scope, kind: $kind, of: $of), [
            'legal_entity_id' => $scope->legalEntityId,
            'storefront_country' => $scope->storefrontCountry,
            'order_id' => $orderId,
            'state' => DocumentState::Waiting,
            'reference' => $this->references->referenceOf($scope, $of),
        ]);
        $document->order_id ??= $orderId;

        return $document;
    }

    /** @return array<string, int|string> */
    private function key(OdooScope $scope, DocumentKind $kind, LocalRef $of): array
    {
        return ['scope_id' => $scope->id, 'kind' => $kind->value, 'ref_type' => $of->type, 'ref_id' => $of->id, 'ref_line' => $of->line];
    }
}
