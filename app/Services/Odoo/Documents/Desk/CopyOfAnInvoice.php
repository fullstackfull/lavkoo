<?php

namespace App\Services\Odoo\Documents\Desk;

use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\AuditLogger;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;

/**
 * The paper of an invoice as Odoo itself printed it. It is read when a person asks, is not kept here, and the asking is written into the trail.
 * Nothing is printed for it: where Odoo has made no paper yet, there is none.
 */
class CopyOfAnInvoice
{
    private const PAPER = 'invoice_pdf_report_file';
    private const SETTING = 'copies';
    private const BEGINS_AS_A_PDF = '%PDF-';

    public function __construct(
        private readonly Scopes $scopes,
        private readonly PolicyBook $policies,
        private readonly ReadsOdoo $odoo,
        private readonly AuditLogger $audit,
    ) {
    }

    public function mayBeAskedFor(OdooDocument $document): bool
    {
        if ($document->state !== DocumentState::Posted || $document->odoo_model !== InvoiceSteps::MODEL || $document->odoo_id === null) {
            return false;
        }
        $scope = $this->scopes->byId($document->scope_id);

        return $scope !== null && $this->policies->setting($scope, OdooDomain::Invoicing, self::SETTING) === true;
    }

    /** @return string|null the file itself; null where Odoo has no paper of it */
    public function of(OdooDocument $document): ?string
    {
        $scope = $this->scopes->byId($document->scope_id);
        $there = $this->odoo->one($scope, new RemoteRef(model: InvoiceSteps::MODEL, id: $document->odoo_id), ['company_id', 'state', self::PAPER]);
        $paper = base64_decode((string) ($there?->values[self::PAPER] ?? ''), strict: true);
        if ($paper === false || !str_starts_with($paper, self::BEGINS_AS_A_PDF)) {
            return null;
        }
        $this->audit->recordOrFail(action: 'odoo.documents.copy', subject: ['type' => 'odoo_document', 'id' => (string) $document->id], country: $document->storefront_country ?: null);

        return $paper;
    }
}
