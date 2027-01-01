<?php

namespace App\Enums\Expenses;

enum ExpenseSource: string
{
    case Hand = 'hand';
    case File = 'file';
    case Import = 'import';
    case Contract = 'contract';
    case Odoo = 'odoo';
    case Phone = 'phone';

    public function label(): string
    {
        return translate('expense_source_' . $this->value);
    }
}
