<?php

namespace App\Enums\Expenses;

enum ExpenseCategory: string
{
    case Goods = 'goods';
    case Services = 'services';
    case Advertising = 'advertising';
    case Influencers = 'influencers';
    case Shipping = 'shipping';
    case CustomsClearance = 'customs_clearance';
    case CustomsDuties = 'customs_duties';
    case Packaging = 'packaging';
    case Warehousing = 'warehousing';
    case Rent = 'rent';
    case Software = 'software';
    case Subscriptions = 'subscriptions';
    case BankFees = 'bank_fees';
    case Telecoms = 'telecoms';
    case DamagedGoods = 'damaged_goods';
    case PettyCash = 'petty_cash';
    case EmployeeClaims = 'employee_claims';
    case Payroll = 'payroll';
    case Other = 'other';

    /**
     * Whether the cost ledger of the sales may already hold the same money, order by order. Such an expense lowers a profit only once a person has said that it is not
     * in the ledger, or tied it to the invoice that is.
     */
    public function mayBeInTheCostOfSales(): bool
    {
        return in_array($this, [self::Goods, self::Shipping, self::CustomsClearance, self::CustomsDuties, self::Packaging, self::Warehousing, self::DamagedGoods, self::BankFees], true);
    }

    public function isMarketing(): bool
    {
        return $this === self::Advertising || $this === self::Influencers;
    }

    public function label(): string
    {
        return translate('expense_category_' . $this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Goods, self::DamagedGoods => 'bottle',
            self::Advertising, self::Influencers => 'marketing',
            self::Shipping => 'truck',
            self::CustomsClearance, self::CustomsDuties => 'shield',
            self::Packaging => 'gift',
            self::Warehousing => 'warehouse',
            self::Rent => 'building',
            self::Software => 'code',
            self::Subscriptions => 'repeat',
            self::BankFees => 'bank',
            self::Telecoms => 'phone',
            self::PettyCash => 'coins',
            self::EmployeeClaims => 'user',
            self::Payroll => 'users',
            default => 'receipt',
        };
    }
}
