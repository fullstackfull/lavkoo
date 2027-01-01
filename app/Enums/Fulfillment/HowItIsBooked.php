<?php

namespace App\Enums\Fulfillment;

/** Who starts the booking of a parcel. The stricter of what the rule and the account say counts. */
enum HowItIsBooked: string
{
    case ByItself = 'by_itself';
    case AfterApproval = 'after_approval';
    /** Nothing leaves: the account only rehearses. */
    case Rehearsed = 'rehearsed';

    public function stricterOf(self $other): self
    {
        $order = [self::Rehearsed, self::AfterApproval, self::ByItself];

        return $order[min(array_search($this, $order, true), array_search($other, $order, true))];
    }

    public static function ofMode(OperationMode $mode): ?self
    {
        return match ($mode) {
            OperationMode::ByItself => self::ByItself,
            OperationMode::AfterApproval => self::AfterApproval,
            OperationMode::Simulated => self::Rehearsed,
            default => null,
        };
    }

    public function labelKey(): string
    {
        return 'booked_' . $this->value;
    }
}
