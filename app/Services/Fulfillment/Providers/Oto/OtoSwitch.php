<?php

namespace App\Services\Fulfillment\Providers\Oto;

/** What an account of OTO may be used for. Each is opened by itself, and every one of them is shut until somebody opens it. */
enum OtoSwitch: string
{
    case Reading = 'reading';
    case Matching = 'matching';
    case Pricing = 'pricing';
    case Ordering = 'ordering';
    case Booking = 'booking';
    case Printing = 'printing';
    case Tracking = 'tracking';
    case Cancelling = 'cancelling';
    case Returning = 'returning';
    case Storage = 'storage';
    case StockWriting = 'stock_writing';
    case Collecting = 'collecting';
    /** What a customer may choose at the checkout. Each needs the one before it, and none of them changes what the customer pays. */
    case CustomersChoice = 'customers_choice';
    case CustomersTime = 'customers_time';
    case CustomersPickup = 'customers_pickup';

    public function labelKey(): string
    {
        return 'oto_switch_' . $this->value;
    }

    public function helpKey(): string
    {
        return 'oto_switch_' . $this->value . '_help';
    }

    /** Whether opening this lets something be made or changed at OTO. */
    public function changesSomethingThere(): bool
    {
        return in_array($this, [self::Ordering, self::Booking, self::Cancelling, self::Returning, self::StockWriting], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $switch): string => $switch->value, self::cases());
    }
}
