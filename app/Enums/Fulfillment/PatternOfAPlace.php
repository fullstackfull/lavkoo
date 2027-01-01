<?php

namespace App\Enums\Fulfillment;

/** What a place of a shipping company is to the shop: where a parcel is only picked up, or where its goods stand. */
enum PatternOfAPlace: string
{
    /** The shop's own warehouse. The company sends from it and holds nothing. */
    case OwnWarehouse = 'own_warehouse';
    /** A branch of the shop that sends parcels out. */
    case SentFromABranch = 'sent_from_a_branch';
    /** A branch of the shop where the customer takes the goods. */
    case PickUpInABranch = 'pick_up_in_a_branch';
    /** A warehouse of another company the shop has a contract with. */
    case ContractedWarehouse = 'contracted_warehouse';
    /** A place whose shelves are kept in the company's own system for warehouses. */
    case WarehouseSystem = 'warehouse_system';

    /** Only where somebody else keeps the shelves is there a count of theirs to read. */
    public function mayHoldTheGoods(): bool
    {
        return in_array($this, [self::ContractedWarehouse, self::WarehouseSystem], true);
    }

    public function needsAContract(): bool
    {
        return $this === self::ContractedWarehouse;
    }

    public function labelKey(): string
    {
        return 'place_pattern_' . $this->value;
    }
}
