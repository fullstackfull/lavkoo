<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Services\Fulfillment\Providers\Direct\DescribesItsDocuments;
use App\Services\Fulfillment\Providers\Direct\DirectService;
use App\Services\Fulfillment\Providers\Direct\DocumentedAbility;

/** What Flextock writes about itself, and what it leaves out. */
final class FlextockDocuments implements DescribesItsDocuments
{
    private const READ_ON = '2027-01-01';
    private const PAGES = 'https://help.flextock.com/external-integration/';

    public static function abilities(): array
    {
        $built = DocumentedAbility::BUILT;
        $missing = DocumentedAbility::MISSING;

        return [
            self::one('sign_in', DocumentedAbility::UNCLEAR, 'getting-started.md', 'POST /base/auth/. How long a token lives and the shape of a renewed one are not said: it is used until refused.'),
            self::one('list_goods', $built, 'products.md', 'POST list-products/, all at once.'),
            self::one('make_goods', $built, 'products.md', 'POST create-products/. 200 whatever became of each product. A picture is required.'),
            self::one('stock', $built, 'inventory.md', 'POST inventory-levels/ by SKU, 10 in a minute. Free, reserved, and damaged by reason.'),
            self::one('order', $built, 'orders.md', 'POST create-order/. Its answer does not name Flextock\'s own code of the order, which a person copies from the portal.'),
            self::one('find_by_our_number', $built, 'orders.md', 'POST order-status/, up to 100 numbers, 10 in a minute.'),
            self::one('track', $built, 'orders.md', 'POST order-status/.'),
            self::one('cancel', $built, 'orders.md', 'POST cancel-order/, by Flextock\'s code.'),
            self::one('label', $built, 'orders.md', 'POST order-awb/, by Flextock\'s code, 10 in a minute, for accounts of delivery or shipment alone. It marks the order as printed.'),
            self::one('take_back', $built, 'orders.md', 'POST create-return-order/, by Flextock\'s code. Its answer names no number, so a return cannot be followed from here.'),
            self::one('notices', $missing, 'orders.md', 'None: states are asked for.'),
            self::one('exchange', $missing, 'orders.md', 'The word is named as a kind of order, and no way to make one.'),
            self::one('change_order', $missing, 'orders.md', 'No way to change an order that is made.'),
            self::one('pickup', $missing, 'orders.md', 'Not described.'),
            self::one('held_stock', $missing, 'inventory.md', 'Goods held back and goods under inspection are not told.'),
            self::one('places', $missing, 'orders.md', 'City and area in Flextock\'s spelling, whose list its account manager sends: it is read in from a file.'),
            self::one('courier_codes', $missing, 'orders.md', 'The codes of couriers for an order the shop sends itself come from the account manager.'),
            self::one('rates', $missing, 'getting-started.md', 'Not described.'),
            self::one('volumetric_weight', $missing, 'getting-started.md', 'Not described: from the contract.'),
            self::one('statements', $missing, 'getting-started.md', 'Not described: lines are read in from a file.'),
            self::one('test_environment', $missing, 'getting-started.md', 'None is named.'),
        ];
    }

    private static function one(string $key, string $state, string $page, string $note): DocumentedAbility
    {
        return new DocumentedAbility($key, DirectService::Fulfilment, $state, self::PAGES . $page, null, self::READ_ON, $note);
    }
}
