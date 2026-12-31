<?php

namespace App\Services\Odoo\Expenses\Writes;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;

/** What an employee paid with their own money, as a draft of Odoo's own expenses. Handing it in, posting and paying it are Odoo's steps, and differ by release. */
final readonly class CreateEmployeeExpense extends ExpenseWrite
{
    public const MODEL = 'hr.expense';

    /** @param array<string, mixed> $values */
    public function __construct(OdooScope $scope, LocalRef $local, array $values)
    {
        parent::__construct(scope: $scope, local: $local, values: $values);
    }

    public function name(): string
    {
        return 'expenses.create_employee_expense';
    }

    public function model(): string
    {
        return self::MODEL;
    }

    public function mayFill(): array
    {
        return ['name', 'company_id', 'employee_id', 'product_id', 'date', 'currency_id', 'total_amount_currency', 'payment_mode', 'account_id', 'tax_ids', 'analytic_distribution', 'description', 'vendor_id'];
    }

    public function wouldBeFoundBy(): array
    {
        return [['company_id', '=', $this->scope->companyId], ['employee_id', '=', $this->values['employee_id']], ['description', '=', $this->values['description']]];
    }

    public function is(RemoteRecord $found): bool
    {
        return self::idOf($found->values['company_id'] ?? null) === $this->scope->companyId
            && self::idOf($found->values['employee_id'] ?? null) === $this->values['employee_id']
            && self::idOf($found->values['currency_id'] ?? null) === $this->values['currency_id']
            && self::isTheAmount(found: $found, field: 'total_amount_currency', amount: (string) $this->values['total_amount_currency']);
    }
}
