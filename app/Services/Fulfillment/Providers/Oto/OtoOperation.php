<?php

namespace App\Services\Fulfillment\Providers\Oto;

/**
 * Every question this shop puts to OTO, by its own name: the address, the switch it waits for and the plan OTO sells it under.
 *
 * Several of OTO's reads are POST requests, so the method says nothing about what a call does. What may leave a host that only reads is decided by
 * this name in `ExternalOperations`, and an operation that is not written here is never called.
 *
 * Plans: docs.tryoto.com/plan-based-api-access, read 2027-01-01. Addresses: docs.tryoto.com/api-reference, read the same day.
 */
enum OtoOperation: string
{
    case Health = 'oto_health';
    case RefreshToken = 'oto_refresh_token';
    case AccountInfo = 'oto_account_info';
    case Orders = 'oto_orders';
    case OrderDetails = 'oto_order_details';
    case OrderStatus = 'oto_order_status';
    case OrderHistory = 'oto_order_history';
    case PickupLocations = 'oto_pickup_locations';
    case Brands = 'oto_brands';
    case Carriers = 'oto_carriers';
    case CarrierBranches = 'oto_carrier_branches';
    case Cities = 'oto_cities';
    case AvailableCities = 'oto_available_cities';
    case AvailableCitiesForPickup = 'oto_available_cities_for_pickup';
    case Coverage = 'oto_coverage';
    case FeesOfOto = 'oto_fees_of_oto';
    case FeesOfOwnContracts = 'oto_fees_of_own_contracts';
    case FeesOfAnOrder = 'oto_fees_of_an_order';
    case DeliveryOptions = 'oto_delivery_options';
    case Timeslots = 'oto_timeslots';
    case CreateOrder = 'oto_create_order';
    case UpdateOrder = 'oto_update_order';
    case CancelOrder = 'oto_cancel_order';
    case CreateShipment = 'oto_create_shipment';
    case CancelShipment = 'oto_cancel_shipment';
    case Label = 'oto_label';
    case CreateReturn = 'oto_create_return';
    case ReturnDetails = 'oto_return_details';
    case CreditTransactions = 'oto_credit_transactions';
    case ShipmentTransactions = 'oto_shipment_transactions';
    case CodTransactions = 'oto_cod_transactions';
    case ProductList = 'oto_product_list';
    case ProductCreate = 'oto_product_create';
    case BoxCreate = 'oto_box_create';
    case StockOfAPlace = 'oto_stock_of_a_place';
    case StockOfTheAccount = 'oto_stock_of_the_account';
    case StockSet = 'oto_stock_set';
    case InventoryOrderCreate = 'oto_inventory_order_create';
    case PackingOrders = 'oto_packing_orders';
    case PackingStatus = 'oto_packing_status';
    case PickupBranches = 'oto_pickup_branches';
    case ExpectedPrices = 'oto_expected_prices';

    public function method(): string
    {
        return match ($this) {
            self::Health, self::AccountInfo, self::Orders, self::OrderDetails, self::PickupLocations, self::Brands, self::DeliveryOptions,
            self::Label, self::CreditTransactions, self::ShipmentTransactions, self::CodTransactions, self::StockOfAPlace, self::StockOfTheAccount => 'GET',
            default => 'POST',
        };
    }

    public function path(): string
    {
        return '/rest/v2/' . match ($this) {
            self::Health => 'health',
            self::RefreshToken => 'refreshToken',
            self::AccountInfo => 'accountInfo',
            self::Orders => 'orders',
            self::OrderDetails => 'orderDetails',
            self::OrderStatus => 'orderStatus',
            self::OrderHistory => 'orderHistory',
            self::PickupLocations => 'getPickupLocationList',
            self::Brands => 'getBrandList',
            self::Carriers => 'dcList',
            self::CarrierBranches => 'checkDCBranchList',
            self::Cities => 'getCities',
            self::AvailableCities => 'availableCities',
            self::AvailableCitiesForPickup => 'availableCitiesForPickup',
            self::Coverage => 'checkCoverage',
            self::FeesOfOto => 'checkOTODeliveryFee',
            self::FeesOfOwnContracts => 'checkDeliveryFee',
            self::FeesOfAnOrder => 'getDeliveryFee',
            self::DeliveryOptions => 'getDeliveryOptions',
            self::Timeslots => 'availableTimeslots',
            self::CreateOrder => 'createOrder',
            self::UpdateOrder => 'updateOrder',
            self::CancelOrder => 'cancelOrder',
            self::CreateShipment => 'createShipment',
            self::CancelShipment => 'cancelShipment',
            self::Label => 'print',
            self::CreateReturn => 'createReturnShipment',
            self::ReturnDetails => 'getReturnDetails',
            self::CreditTransactions => 'creditTransactions',
            self::ShipmentTransactions => 'shipmentTransactions',
            self::CodTransactions => 'codTransactions',
            self::ProductList => 'productList',
            self::ProductCreate => 'createProduct',
            self::BoxCreate => 'addBox',
            self::StockOfAPlace => 'checkInventoryStock',
            self::StockOfTheAccount => 'checkGlobalStock',
            self::StockSet => 'updateStockQuantity',
            self::InventoryOrderCreate => 'createInventoryOrder',
            self::PackingOrders => 'getPackingOrders',
            self::PackingStatus => 'updatePackingStatus',
            self::PickupBranches => 'availableStoresForPickup',
            self::ExpectedPrices => 'getShippingPriceTransactionsList',
        };
    }

    /** The switch this waits for; null for the two calls a person's own "check the connection" makes. */
    public function switch(): ?OtoSwitch
    {
        return match ($this) {
            self::Health, self::RefreshToken, self::AccountInfo => null,
            // What became of a parcel already sent must stay answerable whatever is switched off after it left.
            self::OrderDetails => null,
            self::Cities, self::AvailableCities, self::AvailableCitiesForPickup, self::Coverage => OtoSwitch::Matching,
            self::FeesOfOto, self::FeesOfOwnContracts, self::FeesOfAnOrder, self::DeliveryOptions, self::Timeslots => OtoSwitch::Pricing,
            self::CreateOrder, self::UpdateOrder => OtoSwitch::Ordering,
            self::CreateShipment => OtoSwitch::Booking,
            self::CancelOrder, self::CancelShipment => OtoSwitch::Cancelling,
            self::Label => OtoSwitch::Printing,
            self::OrderStatus, self::OrderHistory => OtoSwitch::Tracking,
            self::CreateReturn, self::ReturnDetails => OtoSwitch::Returning,
            self::CreditTransactions, self::ShipmentTransactions, self::CodTransactions => OtoSwitch::Collecting,
            self::ProductList => OtoSwitch::Reading,
            self::ProductCreate, self::BoxCreate, self::StockSet, self::InventoryOrderCreate, self::PackingStatus => OtoSwitch::StockWriting,
            self::StockOfAPlace, self::StockOfTheAccount, self::PackingOrders, self::PickupBranches => OtoSwitch::Storage,
            self::ExpectedPrices => OtoSwitch::Collecting,
            self::Orders, self::PickupLocations, self::Brands, self::Carriers, self::CarrierBranches => OtoSwitch::Reading,
        };
    }

    public function plan(): OtoPlan
    {
        return match ($this) {
            self::FeesOfOwnContracts, self::DeliveryOptions, self::Coverage, self::Timeslots, self::Brands,
            self::StockOfAPlace, self::StockOfTheAccount, self::StockSet, self::InventoryOrderCreate, self::PackingOrders, self::PackingStatus, self::PickupBranches, self::ExpectedPrices => OtoPlan::Starter,
            default => OtoPlan::Free,
        };
    }

    /** Whether what OTO answers here is a list, so that "nothing came" is not "it does not exist". */
    public function isAQuestion(): bool
    {
        return !in_array($this, [self::CreateOrder, self::UpdateOrder, self::CancelOrder, self::CreateShipment, self::CancelShipment, self::CreateReturn, self::ProductCreate, self::BoxCreate, self::StockSet, self::InventoryOrderCreate, self::PackingStatus], true);
    }
}
