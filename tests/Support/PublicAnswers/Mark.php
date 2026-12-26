<?php

namespace Tests\Support\PublicAnswers;

final readonly class Mark
{
    /**
     * @param string $column `table.column`, with the key inside it for a column that holds JSON: `order_details.product_details>purchase_price`
     * @param string $owner whose row it is: one of the constants of {@see WholeShop}
     */
    public function __construct(public string $column, public string $owner)
    {
    }
}
