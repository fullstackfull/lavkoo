<?php

namespace App\Enums\Fulfillment;

/** Which warehouse sends goods that lie in several of them. */
enum WarehouseChoice: string
{
    case NotDecided = 'not_decided';
    case NearestToTheCustomer = 'nearest';
    case HoldsAllTheGoods = 'holds_all';
    case InTheOwnersOrder = 'in_order';

    public function labelKey(): string
    {
        return 'warehouse_choice_' . $this->value;
    }
}
