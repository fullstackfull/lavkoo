<?php

namespace App\Services\Odoo\Expenses\Writes;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;

/** A supplier bill or the credit note of one, as a draft. Posting it is an act of its own. */
final readonly class CreateSupplierBill extends ExpenseWrite
{
    public const MODEL = 'account.move';

    /** @param array<string, mixed> $values */
    public function __construct(OdooScope $scope, LocalRef $local, array $values, private string $total)
    {
        parent::__construct(scope: $scope, local: $local, values: $values);
    }

    public function name(): string
    {
        return 'expenses.create_supplier_bill';
    }

    public function model(): string
    {
        return self::MODEL;
    }

    public function mayFill(): array
    {
        return [
            'move_type', 'company_id', 'partner_id', 'journal_id', 'currency_id', 'invoice_date', 'date', 'invoice_date_due', 'ref', 'payment_reference', 'invoice_origin', 'fiscal_position_id', 'invoice_line_ids',
            'invoice_line_ids.name', 'invoice_line_ids.quantity', 'invoice_line_ids.price_unit', 'invoice_line_ids.account_id', 'invoice_line_ids.tax_ids', 'invoice_line_ids.analytic_distribution',
            // Never filled: Odoo adds it up. It is named to be read back when an earlier attempt is looked for.
            'amount_total',
        ];
    }

    public function wouldBeFoundBy(): array
    {
        return [['company_id', '=', $this->scope->companyId], ['move_type', '=', $this->values['move_type']], ['invoice_origin', '=', $this->values['invoice_origin']]];
    }

    public function is(RemoteRecord $found): bool
    {
        return self::idOf($found->values['company_id'] ?? null) === $this->scope->companyId
            && self::idOf($found->values['partner_id'] ?? null) === $this->values['partner_id']
            && self::idOf($found->values['currency_id'] ?? null) === $this->values['currency_id']
            && ($found->values['invoice_origin'] ?? null) === $this->values['invoice_origin']
            && self::isTheAmount(found: $found, field: 'amount_total', amount: $this->total);
    }
}
