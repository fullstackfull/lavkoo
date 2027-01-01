<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Providers\Direct\DescribesItsDocuments;
use App\Services\Fulfillment\Providers\Direct\DirectService;
use App\Services\Fulfillment\Providers\Direct\DocumentedAbility;

/** What Bosta writes about itself, and what it leaves out. */
final class BostaDocuments implements DescribesItsDocuments
{
    private const READ_ON = '2027-01-01';
    private const API = 'https://docs.bosta.co/api/api.yaml';
    private const API_VERSION = '2.0.0';
    private const HOW_TO = 'https://docs.bosta.co/docs/how-to/';
    private const FULFILMENT = 'https://docs-fulfillment.bosta.co/api-reference/';

    public static function abilities(): array
    {
        $built = DocumentedAbility::BUILT;
        $unclear = DocumentedAbility::UNCLEAR;
        $missing = DocumentedAbility::MISSING;

        return [
            self::shipping('deliver', $built, self::API, 'POST /deliveries, type 10. Cash up to 30000 EGP. Opening the parcel wants pictures whose form is not described, so it is refused here.'),
            self::shipping('take_back', $built, self::API, 'POST /deliveries, type 25. Cash handed to the customer (a negative cod) is not used.'),
            self::shipping('exchange', $built, self::API, 'POST /deliveries, type 30.'),
            self::shipping('collect_cash', $built, self::API, 'POST /deliveries, type 15.'),
            self::shipping('find_by_our_number', $unclear, self::API, 'POST /deliveries/search. The specification asks for a person\'s token and the guide to keys says a key may read; the answer for none and for many is not shown.'),
            self::shipping('track', $built, self::API, 'GET /deliveries/business/{trackingNumber}.'),
            self::shipping('notices', $built, self::HOW_TO . 'get-delivery-status-via-webhook', 'Not signed; the header given with the delivery comes back. Whether a failed notice is sent again is not said, so states are also asked for.'),
            self::shipping('cancel', $built, self::API, 'DELETE /deliveries/business/{trackingNumber}/terminate. Needs a key with full access.'),
            self::shipping('label', $built, self::HOW_TO . 'print-awbs', 'POST /deliveries/mass-awb. Up to 50 answered at once; none for returns, cash collections and finished deliveries.'),
            self::shipping('pickup', $unclear, self::API, 'POST /pickups. The specification asks for a person\'s token, the guide to keys says a key may. No pickup on Fridays.'),
            self::shipping('pickup_places', $built, self::API, 'GET /pickup-locations. They are made in Bosta\'s panel, not from here.'),
            self::shipping('places', $built, self::API, 'GET /cities/getAllDistricts. No pages and no total are described.'),
            self::shipping('repeated_number', $missing, self::API, 'What is answered when uniqueBusinessReference was used before.'),
            self::shipping('rates', $missing, self::API, 'GET /pricing/* is named; its answer, currency, rounding and validity are not described.'),
            self::shipping('volumetric_weight', $missing, self::API, 'No divisor and no step: they come from the contract.'),
            self::shipping('statements', $missing, self::API, 'GET /businesses/{id}/transactions shows one sum and no deliveries: lines are read in from a file.'),
            self::shipping('test_environment', $missing, self::API, 'None is named.'),
            self::shipping('limits', $missing, self::API, 'No number of requests is named.'),
            self::fulfilment('order', $built, 'createorder/', 'POST /orders. uniqueOrderReference makes a repeated request harmless. No currency is named.'),
            self::fulfilment('find_by_our_number', $unclear, 'createorder/list-orders/', 'GET /orders?orderNumber= takes "your internal order alias/number"; the shown answer does not say under which name it comes back.'),
            self::fulfilment('track', $built, 'createorder/get-order-by-id/', 'GET /orders/{id}, with the waybill of the parcel once it is made.'),
            self::fulfilment('cancel', $built, 'createorder/cancel-order/', 'PUT /orders/{id}/cancel, while it is being made, new, or waiting for an action.'),
            self::fulfilment('take_back', $unclear, 'createorder/create-return-order/', 'POST /orders/return. It takes no number of ours, so a lost answer is settled by a person.'),
            self::fulfilment('exchange', $unclear, 'createorder/create-exchange-order/', 'POST /orders/exchange. It takes no number of ours, so a lost answer is settled by a person.'),
            self::fulfilment('notices', $unclear, 'createorder/', 'Not signed, no header, no time; whether one is sent again is not said.'),
            self::fulfilment('list_goods', $built, 'products/list-products/', 'GET /inventory/products, 100 on a page.'),
            self::fulfilment('make_goods', $built, 'products/create-product/', 'POST /inventory/products. The cost must be above 0 and below the price.'),
            self::fulfilment('stock', $built, 'products/get-product-by-sku/', 'On hand, free and reserved. Damaged, held and under inspection are not told.'),
            self::fulfilment('places', $built, 'get-zones/', 'GET /zones, at most once a day.'),
            self::fulfilment('send_goods_in', DocumentedAbility::NOT_BUILT, 'purchaseorders/create-purchase-order/', 'Purchase orders, with a time at the warehouse.'),
            self::fulfilment('label', $missing, 'Api/', 'Bosta prints it in its own warehouse.'),
            self::fulfilment('warehouses', $missing, 'Api/', 'No list of its warehouses, only a code in a notice.'),
            self::fulfilment('all_states', $missing, 'Api/', 'The names shown in the panel are listed; those the API answers are not listed whole.'),
            self::fulfilment('rates', $missing, 'Api/', 'Not described.'),
            self::fulfilment('statements', $missing, 'Api/', 'Not described: lines are read in from a file.'),
            self::fulfilment('test_environment', $missing, 'Api/', 'None is named.'),
            self::fulfilment('limits', $missing, 'Api/', '429 is named without a number.'),
        ];
    }

    private static function shipping(string $key, string $state, string $page, string $note): DocumentedAbility
    {
        return new DocumentedAbility($key, DirectService::Shipping, $state, $page, self::API_VERSION, self::READ_ON, $note);
    }

    private static function fulfilment(string $key, string $state, string $page, string $note): DocumentedAbility
    {
        return new DocumentedAbility($key, DirectService::Fulfilment, $state, self::FULFILMENT . $page, null, self::READ_ON, $note);
    }
}
