<?php

namespace App\Services\Odoo\Documents\Invoicing;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\DocumentStep;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\OdooAnswer;
use App\Services\OperationalCosts\Support\Money;

/** The steps by which an invoice or a credit note comes to be: made as a draft, and posted. Each is an ability of its own. */
class InvoiceSteps
{
    public const MODEL = 'account.move';

    /** @var list<string> read of every document; all of them stand in 17, 18 and 19 */
    public const FIELDS = [
        'name', 'state', 'move_type', 'ref', 'company_id', 'partner_id', 'currency_id', 'amount_untaxed', 'amount_tax', 'amount_total', 'amount_residual',
        'payment_state', 'date', 'invoice_date', 'invoice_date_due', 'reversed_entry_id', 'invoice_origin',
    ];

    private const MAY_FILL = [
        'move_type', 'company_id', 'partner_id', 'currency_id', 'journal_id', 'invoice_date', 'ref', 'payment_reference', 'invoice_origin', 'reversed_entry_id', 'fiscal_position_id', 'invoice_line_ids',
        'invoice_line_ids.product_id', 'invoice_line_ids.name', 'invoice_line_ids.quantity', 'invoice_line_ids.price_unit', 'invoice_line_ids.tax_ids', 'invoice_line_ids.sale_line_ids',
        'date', 'line_ids', 'line_ids.account_id', 'line_ids.name', 'line_ids.amount_currency', 'line_ids.currency_id',
    ];

    public function __construct(private readonly ReadsOdoo $odoo, private readonly PolicyBook $policies, private readonly NamesReferences $references)
    {
    }

    /** @param array<string, mixed> $values the rest of the document: its partner, its lines, its days */
    public function draft(string $name, OdooDomain $domain, OdooScope $scope, LocalRef $of, string $type, Money $total, string $currency, array $values): DocumentStep
    {
        $currencyId = $this->currency(scope: $scope, code: $currency);
        $reference = $this->references->referenceOf($scope, $of);

        return new DocumentStep(
            name: $name,
            domain: $domain,
            model: self::MODEL,
            method: 'create',
            of: $of,
            mayFill: self::MAY_FILL,
            values: ['move_type' => $type, 'company_id' => $scope->companyId, 'currency_id' => $currencyId, 'ref' => $reference] + $values,
            foundBy: [['ref', '=', $reference], ['move_type', '=', $type], ['company_id', '=', $scope->companyId], ['state', '!=', 'cancel']],
            isThis: static fn (RemoteRecord $found): bool => OdooAnswer::text(record: $found, field: 'move_type') === $type
                && OdooAnswer::id(record: $found, field: 'company_id') === $scope->companyId
                && OdooAnswer::id(record: $found, field: 'partner_id') === ($values['partner_id'] ?? null)
                && OdooAnswer::id(record: $found, field: 'currency_id') === $currencyId
                && OdooAnswer::money(record: $found, field: 'amount_total')?->equals($total) === true,
            comparedBy: ['amount_total'],
            amount: $total,
            currency: $currency,
        );
    }

    /** The amount is the version of a posting, so an approval that was given for one amount never posts another. */
    public function post(string $name, OdooDomain $domain, OdooScope $scope, LocalRef $of, RemoteRecord $draft, Money $total, string $currency): DocumentStep
    {
        return new DocumentStep(
            name: $name,
            domain: $domain,
            model: self::MODEL,
            method: 'action_post',
            of: new LocalRef(type: $of->type, id: $of->id, line: $of->line, version: "{$total} {$currency}"),
            mayFill: [],
            values: [],
            foundBy: [['id', '=', $draft->ref->id], ['state', '=', 'posted']],
            isThis: static fn (RemoteRecord $found): bool => $found->ref->id === $draft->ref->id
                && OdooAnswer::text(record: $found, field: 'state') === 'posted'
                && OdooAnswer::money(record: $found, field: 'amount_total')?->equals($total) === true,
            comparedBy: ['state', 'amount_total'],
            amount: $total,
            currency: $currency,
            on: $draft->ref,
            approval: $this->isPostedWithoutAsking(scope: $scope, domain: $domain) ? null : $name,
        );
    }

    public function read(OdooScope $scope, RemoteRef $document): ?RemoteRecord
    {
        return $this->odoo->one($scope, $document, self::FIELDS);
    }

    /** @return list<RemoteRecord> */
    public function search(OdooScope $scope, array $where): array
    {
        return iterator_to_array($this->odoo->all($scope, self::MODEL, $where, self::FIELDS), preserve_keys: false);
    }

    public function currency(OdooScope $scope, string $code): int
    {
        foreach ($this->odoo->all($scope, 'res.currency', [['name', '=', $code]], ['name']) as $currency) {
            return $currency->ref->id;
        }

        throw new DocumentWaits(reason: DocumentWaits::CURRENCY_NOT_THERE, about: $code);
    }

    public function journal(OdooScope $scope, OdooDomain $domain, string $setting): int
    {
        $journal = (int) $this->policies->setting($scope, $domain, $setting);

        return $journal > 0 ? $journal : throw new DocumentWaits(reason: DocumentWaits::NO_JOURNAL, about: $setting);
    }

    /** Posting asks a person unless the scope says otherwise in so many words. */
    private function isPostedWithoutAsking(OdooScope $scope, OdooDomain $domain): bool
    {
        return $this->policies->setting($scope, $domain, 'post_without_asking') === true;
    }
}
