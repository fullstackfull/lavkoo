<?php

namespace App\Exceptions;

use RuntimeException;

/** The money of a basket was taken and its order cannot be written as it was paid for. The payment then stands in the list of the administration under this reason. */
class PaidBasketCannotBeOrderedException extends RuntimeException
{
    /** A product of the basket is not in the shop any more, so nothing says what would be sold. */
    public const PRODUCT_GONE = 'a_product_of_the_basket_is_not_in_the_shop_any_more';

    /** The customer has ordered the same basket another way since the payment began. */
    public const ORDERED_ANOTHER_WAY = 'the_same_basket_was_ordered_another_way';

    public function __construct(public readonly string $reason)
    {
        parent::__construct(message: "A paid basket cannot be ordered: $reason.");
    }
}
