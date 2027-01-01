<?php

namespace App\Enums\Fulfillment;

/**
 * What can be asked of a company, in our words and not in those of its interface. Each is opened by itself for an account and a service
 * ({@see OperationMode}); the calls that carry one out are named by the connector and classed in `ExternalOperations`.
 */
enum CarrierOperation: string
{
    case CheckAccount = 'check_account';
    case ReadCatalogue = 'read_catalogue';
    case ReadStock = 'read_stock';
    case ReadPlaces = 'read_places';
    case ReadPrices = 'read_prices';
    case Track = 'track';
    /** The label of a parcel that is booked already. It never books one. */
    case ReadLabel = 'read_label';
    case ReadStatements = 'read_statements';
    /** What the company sends us by itself. */
    case ReceiveEvents = 'receive_events';

    case WriteGoods = 'write_goods';
    /** Goods of ours that are on their way to a store of the company. */
    case AnnounceGoods = 'announce_goods';
    /** An order the company prepares from goods it holds, its own or ours. Where the service delivers as well, this is the booking. */
    case OrderPreparing = 'order_preparing';
    case BookParcel = 'book_parcel';
    case ChangeParcel = 'change_parcel';
    case CancelParcel = 'cancel_parcel';
    case AskPickup = 'ask_pickup';
    case CancelPickup = 'cancel_pickup';
    case BookReturn = 'book_return';
    case BookExchange = 'book_exchange';

    public function isWrite(): bool
    {
        return match ($this) {
            self::WriteGoods, self::AnnounceGoods, self::OrderPreparing, self::BookParcel, self::ChangeParcel, self::CancelParcel,
            self::AskPickup, self::CancelPickup, self::BookReturn, self::BookExchange => true,
            default => false,
        };
    }

    /** Does it make a new thing at the company that somebody pays for? Such an operation stops first, and what is on the road is followed on. */
    public function makesABooking(): bool
    {
        return in_array($this, self::bookings(), true);
    }

    /** @return list<self> */
    public static function bookings(): array
    {
        return [self::OrderPreparing, self::BookParcel, self::AskPickup, self::BookReturn, self::BookExchange];
    }

    /** @return list<OperationMode> what it can be set to at all */
    public function modes(): array
    {
        return $this->isWrite()
            ? [OperationMode::Closed, OperationMode::Simulated, OperationMode::AfterApproval, OperationMode::ByItself]
            : [OperationMode::Closed, OperationMode::ReadOnly];
    }

    public function labelKey(): string
    {
        return 'carrier_operation_' . $this->value;
    }
}
