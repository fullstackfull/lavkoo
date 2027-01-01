<?php

namespace App\Enums\Fulfillment;

/** How the storage a company bills for no parcel is shared out. Where the owner has not decided, none of these is taken. */
enum WayToShareStorage: string
{
    case NotShared = 'not_shared';
    case ParcelsOfTheMonth = 'parcels_of_the_month';
    case DaysOfStock = 'days_of_stock';

    public function labelKey(): string
    {
        return 'storage_shared_by_' . $this->value;
    }
}
