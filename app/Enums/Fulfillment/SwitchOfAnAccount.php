<?php

namespace App\Enums\Fulfillment;

/** The operations of an account, in the heaps a person switches by: each heap is opened and closed without touching another. */
enum SwitchOfAnAccount: string
{
    case Reading = 'reading';
    case Sending = 'sending';
    case Cancelling = 'cancelling';
    case Statements = 'statements';

    public static function of(CarrierOperation $operation): self
    {
        return match ($operation) {
            CarrierOperation::ReadStatements => self::Statements,
            CarrierOperation::CancelParcel, CarrierOperation::CancelPickup => self::Cancelling,
            default => $operation->isWrite() ? self::Sending : self::Reading,
        };
    }

    /** @return list<CarrierOperation> */
    public function operations(): array
    {
        return array_values(array_filter(CarrierOperation::cases(), fn (CarrierOperation $operation): bool => self::of($operation) === $this));
    }

    public function labelKey(): string
    {
        return 'operations_of_' . $this->value;
    }

    public function helpKey(): string
    {
        return 'operations_of_' . $this->value . '_help';
    }
}
