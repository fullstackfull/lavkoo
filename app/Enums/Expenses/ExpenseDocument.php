<?php

namespace App\Enums\Expenses;

enum ExpenseDocument: string
{
    case Bill = 'bill';
    case Receipt = 'receipt';
    case CreditNote = 'credit_note';
    case PlatformStatement = 'platform_statement';
    case CardSlip = 'card_slip';
    case BankDeduction = 'bank_deduction';
    case Claim = 'claim';

    /** A credit note gives back; everything else takes. */
    public function sign(): int
    {
        return $this === self::CreditNote ? -1 : 1;
    }

    public function label(): string
    {
        return translate('expense_document_' . $this->value);
    }
}
