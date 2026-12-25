<?php

namespace App\Services\Payments\Bnpl;

/**
 * One line of what is being bought, in the currency of the payment (D2-09).
 *
 * The lines do not have to add up to the payment: what is left over is the delivery charge and its tax, less whatever is taken off the
 * basket as a whole -- a coupon, free delivery. An adapter whose provider wants a row for that derives it from the payment's own amount,
 * which is the only figure anybody is charged.
 */
final readonly class BnplPurchaseLine
{
    /**
     * @param string $name what the customer saw it called when it was put in the basket
     * @param string $unitAmount one unit after the product's own discount, as a decimal string at the currency's own decimals
     * @param string $taxAmount the tax of the whole line, on what is left of it after its share of the basket's discounts
     * @param bool $taxIsIncluded whether that tax is already inside the unit amount, or comes on top of it
     * @param string $reference what the shop knows the product by: its code, or its number where it has none
     * @param string|null $category the product's category, null where it is in none
     * @param bool $isDelivered whether it is sent to an address, or handed over as a file or a code
     */
    public function __construct(
        public string $name,
        public int $quantity,
        public string $unitAmount,
        public string $taxAmount,
        public bool $taxIsIncluded,
        public string $reference = '',
        public ?string $category = null,
        public bool $isDelivered = true,
    ) {
    }
}
