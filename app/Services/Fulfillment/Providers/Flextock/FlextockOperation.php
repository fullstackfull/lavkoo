<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Enums\Fulfillment\CarrierOperation;
use App\Services\Fulfillment\Providers\Entrusted\CompanyOperation;

/**
 * Every question this shop puts to Flextock (help.flextock.com/external-integration, read 2027-01-01; the pages name no version). Most of its reads are
 * POST requests. Where each stands and what is unclear about it is in {@see FlextockDocuments}.
 */
enum FlextockOperation: string implements CompanyOperation
{
    case SignIn = 'flextock_sign_in';
    case RenewToken = 'flextock_renew_token';
    case Products = 'flextock_products';
    case CreateProducts = 'flextock_create_products';
    case Stock = 'flextock_stock';
    case CreateOrder = 'flextock_create_order';
    case OrderStatus = 'flextock_order_status';
    case OrderDetails = 'flextock_order_details';
    case CancelOrder = 'flextock_cancel_order';
    case CreateReturn = 'flextock_create_return';
    case Labels = 'flextock_labels';

    public function method(): string
    {
        return $this === self::OrderDetails ? 'GET' : 'POST';
    }

    public function path(): string
    {
        return match ($this) {
            self::SignIn => '/base/auth/',
            self::RenewToken => '/base/auth/refresh/',
            self::Products => '/external-integration/list-products/',
            self::CreateProducts => '/external-integration/create-products/',
            self::Stock => '/external-integration/inventory-levels/',
            self::CreateOrder => '/external-integration/create-order/',
            self::OrderStatus => '/external-integration/order-status/',
            self::OrderDetails => '/external-integration/order-details/',
            self::CancelOrder => '/external-integration/cancel-order/',
            self::CreateReturn => '/external-integration/create-return-order/',
            // Flextock marks an order as printed when it gives the label: that is a change there, and a reading may not make one.
            self::Labels => '/external-integration/order-awb/',
        };
    }

    public function operation(): ?CarrierOperation
    {
        return match ($this) {
            self::SignIn, self::RenewToken => null,
            // What became of something already sent must stay answerable whatever is shut after it left.
            self::OrderStatus, self::OrderDetails => null,
            self::Products => CarrierOperation::ReadCatalogue,
            self::CreateProducts => CarrierOperation::WriteGoods,
            self::Stock => CarrierOperation::ReadStock,
            self::CreateOrder => CarrierOperation::OrderPreparing,
            self::CancelOrder => CarrierOperation::CancelParcel,
            self::CreateReturn => CarrierOperation::BookReturn,
            // Flextock marks an order as printed when it gives the label: that is a change there, and a reading may not make one.
            self::Labels => CarrierOperation::ChangeParcel,
        };
    }

    /** Ten in a minute for one address of the internet, on these three. */
    public function mostInAMinute(): ?int
    {
        return in_array($this, [self::OrderStatus, self::Stock, self::Labels], true) ? 10 : null;
    }
}
