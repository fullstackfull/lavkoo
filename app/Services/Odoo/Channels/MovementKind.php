<?php

namespace App\Services\Odoo\Channels;

use App\Enums\OperationalCosts\CostComponent;

/** What one line of a statement is. A line nobody can name has no kind at all: there is no general one to put it under. */
enum MovementKind: string
{
    case Sale = 'sale';
    case SaleTax = 'sale_tax';
    case ShippingPaidByCustomer = 'shipping_paid_by_customer';
    case CashCollected = 'cash_collected';
    case Discount = 'discount';
    case Refund = 'refund';
    case Commission = 'commission';
    case Collection = 'collection';
    case Instalment = 'instalment';
    case Shipping = 'shipping';
    case Fulfilment = 'fulfilment';
    case Packaging = 'packaging';
    case Storage = 'storage';
    case Removal = 'removal';
    case ReturnHandling = 'return_handling';
    case Subscription = 'subscription';
    case Advertising = 'advertising';
    case Penalty = 'penalty';
    case RefundFee = 'refund_fee';
    case DisputeFee = 'dispute_fee';
    case TransferFee = 'transfer_fee';
    case ConversionFee = 'conversion_fee';
    case FeeTax = 'fee_tax';
    case TaxWithheld = 'tax_withheld';
    case Reimbursement = 'reimbursement';
    case Dispute = 'dispute';
    case Adjustment = 'adjustment';
    case BroughtForward = 'brought_forward';
    case Hold = 'hold';
    case Release = 'release';
    case Transfer = 'transfer';

    public function group(): MovementGroup
    {
        return match ($this) {
            self::Sale, self::SaleTax, self::ShippingPaidByCustomer, self::CashCollected => MovementGroup::Sale,
            self::Discount => MovementGroup::Discount,
            self::Refund => MovementGroup::Refund,
            self::FeeTax, self::TaxWithheld => MovementGroup::Tax,
            self::Reimbursement, self::Dispute, self::Adjustment, self::BroughtForward => MovementGroup::Correction,
            self::Hold, self::Release => MovementGroup::Held,
            self::Transfer => MovementGroup::Transfer,
            default => MovementGroup::Fee,
        };
    }

    public function isFee(): bool
    {
        return $this->group() === MovementGroup::Fee;
    }

    /** Charged for a time and not for an order. The channel's paper may still name an order beside it. */
    public function isOfThePeriod(): bool
    {
        return in_array($this, [self::Storage, self::Removal, self::Subscription, self::Advertising], true);
    }

    /** Where the ledger of the running costs puts it; null for what is no cost. The finer kind goes along beside it. */
    public function costComponent(SourceKind $source): ?CostComponent
    {
        return match ($this) {
            self::Commission => $source === SourceKind::Marketplace ? CostComponent::MarketplaceCommission : CostComponent::PaymentGateway,
            self::Instalment => CostComponent::PaymentGateway,
            self::RefundFee, self::DisputeFee, self::TransferFee, self::ConversionFee => match ($source) {
                SourceKind::Marketplace => CostComponent::MarketplaceServiceFee,
                SourceKind::Gateway => CostComponent::PaymentGateway,
                SourceKind::Carrier => CostComponent::CodCollection,
            },
            self::Collection => $source === SourceKind::Gateway ? CostComponent::PaymentGateway : CostComponent::CodCollection,
            self::Shipping => $source === SourceKind::Marketplace ? CostComponent::MarketplaceShipping : CostComponent::Shipping,
            self::Fulfilment => $source === SourceKind::Marketplace ? CostComponent::FbaFulfillment : CostComponent::OrderProcessing,
            self::Packaging => CostComponent::PackagingMaterial,
            self::Storage => $source === SourceKind::Marketplace ? CostComponent::FbaStorage : CostComponent::StorageMonthly,
            self::Removal, self::Subscription, self::Advertising => CostComponent::MarketplaceServiceFee,
            self::ReturnHandling => $source === SourceKind::Marketplace ? CostComponent::FbaReturn : CostComponent::ReturnFee,
            self::Penalty, self::Reimbursement => CostComponent::MarketplaceAdjustment,
            default => null,
        };
    }

    public function inWords(): string
    {
        return translate('money_kind_' . $this->value);
    }

    /** @return list<self> */
    public static function fees(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $kind): bool => $kind->isFee()));
    }
}
