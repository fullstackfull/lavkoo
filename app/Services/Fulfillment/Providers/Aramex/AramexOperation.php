<?php

namespace App\Services\Fulfillment\Providers\Aramex;

/**
 * What is asked of Aramex: each by the name it has in the contracts Aramex publishes at ws.aramex.net/ShippingAPI.V2 (`?singleWsdl`, read 2027-01-01).
 *
 * The contracts name no operation that cancels a shipment, none that sends us a notice and none that reads a statement, so there is none here.
 */
enum AramexOperation: string
{
    case States = 'aramex_states';
    case Cities = 'aramex_cities';
    case IsServed = 'aramex_is_served';
    case Rate = 'aramex_rate';
    case Track = 'aramex_track';
    case IsDelivered = 'aramex_is_delivered';
    case TrackPickup = 'aramex_track_pickup';
    case ReserveNumber = 'aramex_reserve_number';
    case CreateShipment = 'aramex_create_shipment';
    case PrintLabel = 'aramex_print_label';
    case CreatePickup = 'aramex_create_pickup';
    case CancelPickup = 'aramex_cancel_pickup';

    /** The service, the operation in it, and the element its request is written in. @return array{0: string, 1: string, 2: string} */
    public function inTheContract(): array
    {
        return match ($this) {
            self::States => ['Location', 'FetchStates', 'StatesFetchingRequest'],
            self::Cities => ['Location', 'FetchCities', 'CitiesFetchingRequest'],
            self::IsServed => ['Location', 'IsAddressServiced', 'AddressServiceabilityRequest'],
            self::Rate => ['RateCalculator', 'CalculateRate', 'RateCalculatorRequest'],
            self::Track => ['Tracking', 'TrackShipments', 'ShipmentTrackingRequest'],
            self::IsDelivered => ['Tracking', 'HasShipmentBeenDelivered', 'ShipmentTrackingDeliveryRequest'],
            self::TrackPickup => ['Tracking', 'TrackPickup', 'PickupTrackingRequest'],
            self::ReserveNumber => ['Shipping', 'ReserveShipmentNumberRange', 'ReserveRangeRequest'],
            self::CreateShipment => ['Shipping', 'CreateShipments', 'ShipmentCreationRequest'],
            self::PrintLabel => ['Shipping', 'PrintLabel', 'LabelPrintingRequest'],
            self::CreatePickup => ['Shipping', 'CreatePickup', 'PickupCreationRequest'],
            self::CancelPickup => ['Shipping', 'CancelPickup', 'PickupCancelationRequest'],
        };
    }

    /** The switches any one of which lets it be asked. @return list<AramexSwitch> */
    public function switches(): array
    {
        return match ($this) {
            self::States, self::Cities, self::IsServed => [AramexSwitch::Places],
            self::Rate => [AramexSwitch::Pricing],
            // A booking whose answer was lost is looked for with it, so it comes with the booking too.
            self::Track => [AramexSwitch::Tracking, AramexSwitch::Booking, AramexSwitch::Returning],
            self::IsDelivered => [AramexSwitch::Tracking],
            self::TrackPickup, self::CreatePickup, self::CancelPickup => [AramexSwitch::Pickup],
            self::ReserveNumber, self::CreateShipment => [AramexSwitch::Booking, AramexSwitch::Returning],
            self::PrintLabel => [AramexSwitch::Printing],
        };
    }
}
