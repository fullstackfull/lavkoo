<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Providers\Direct\CompanyOperation;
use App\Services\Fulfillment\Providers\Direct\DirectSwitch;

/**
 * Every question this shop puts to Bosta. Shipping: docs.bosta.co/api, version 2.0.0; fulfilment: docs-fulfillment.bosta.co, which names no version.
 * Both read 2027-01-01. Where each stands and what is unclear about it is in {@see BostaDocuments}.
 */
enum BostaOperation: string implements CompanyOperation
{
    case CreateDelivery = 'bosta_create_delivery';
    case FindDeliveries = 'bosta_find_deliveries';
    case ViewDelivery = 'bosta_view_delivery';
    case TerminateDelivery = 'bosta_terminate_delivery';
    case Labels = 'bosta_labels';
    case Locations = 'bosta_locations';
    case Districts = 'bosta_districts';
    case AskPickup = 'bosta_ask_pickup';
    case FindPickups = 'bosta_find_pickups';
    case DeletePickup = 'bosta_delete_pickup';

    case CreateOrder = 'bosta_create_order';
    case FindOrders = 'bosta_find_orders';
    case ViewOrder = 'bosta_view_order';
    case CancelOrder = 'bosta_cancel_order';
    case CreateReturn = 'bosta_create_return';
    case CreateExchange = 'bosta_create_exchange';
    case Zones = 'bosta_zones';
    case Products = 'bosta_products';
    case Product = 'bosta_product';
    case CreateProduct = 'bosta_create_product';

    public function method(): string
    {
        return match ($this) {
            self::CreateDelivery, self::FindDeliveries, self::Labels, self::AskPickup, self::CreateOrder, self::CreateReturn, self::CreateExchange, self::CreateProduct => 'POST',
            self::CancelOrder => 'PUT',
            self::TerminateDelivery, self::DeletePickup => 'DELETE',
            default => 'GET',
        };
    }

    public function path(): string
    {
        return match ($this) {
            self::CreateDelivery => '/deliveries?apiVersion=1',
            self::FindDeliveries => '/deliveries/search',
            self::ViewDelivery => '/deliveries/business/{number}',
            self::TerminateDelivery => '/deliveries/business/{number}/terminate',
            self::Labels => '/deliveries/mass-awb',
            self::Locations => '/pickup-locations',
            self::Districts => '/cities/getAllDistricts',
            self::AskPickup => '/pickups',
            self::FindPickups => '/pickups/search',
            self::DeletePickup => '/pickups/{number}',
            self::CreateOrder, self::FindOrders => '/orders',
            self::ViewOrder => '/orders/{number}',
            self::CancelOrder => '/orders/{number}/cancel',
            self::CreateReturn => '/orders/return',
            self::CreateExchange => '/orders/exchange',
            self::Zones => '/zones',
            self::Products, self::CreateProduct => '/inventory/products',
            self::Product => '/inventory/products/{number}',
        };
    }

    public function switch(): ?DirectSwitch
    {
        return match ($this) {
            // What became of something already sent must stay answerable whatever is switched off after it left.
            self::FindDeliveries, self::ViewDelivery, self::FindOrders, self::ViewOrder, self::FindPickups => null,
            // Both are also what a person's "check the connection" asks.
            self::Locations, self::Products => null,
            self::CreateDelivery, self::CreateOrder => DirectSwitch::Booking,
            self::TerminateDelivery, self::CancelOrder => DirectSwitch::Cancelling,
            self::Labels => DirectSwitch::Printing,
            self::Districts, self::Zones => DirectSwitch::Matching,
            self::AskPickup, self::DeletePickup => DirectSwitch::PickingUp,
            self::CreateReturn => DirectSwitch::TakingBack,
            self::CreateExchange => DirectSwitch::Exchanging,
            self::Product => DirectSwitch::Stock,
            self::CreateProduct => DirectSwitch::Listing,
        };
    }

    public function mostInAMinute(): ?int
    {
        return null;
    }
}
