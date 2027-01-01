<?php

namespace App\Services\Fulfillment\Support;

/**
 * Every operation the integration can send to a provider, and what it does THERE.
 *
 * The transport (`ProviderHttp`) consults this before anything leaves the host. The rule is fail-closed: an
 * operation that is not listed, or that is listed but is being sent with a method it is not allowed to use, is
 * treated as a WRITE and refused while external writes are off. A developer who adds a new call and forgets to
 * register it therefore cannot make it reach a provider by accident, and a test (`ExternalWriteGuardTest`) fails
 * until it is classified.
 *
 *  READ   asks a question; nothing changes at the provider.
 *  AUTH   a login that only returns a token (it changes nothing a customer or the warehouse can see).
 *  WRITE  creates, changes or cancels something at the provider: an order, a product, a package.
 */
final class ExternalOperations
{
    public const READ = 'read';
    public const AUTH = 'auth';
    public const WRITE = 'write';

    /** @var array<string, array{0: string, 1: list<string>}> operation => [kind, allowed HTTP methods] */
    private const REGISTRY = [
        // M5AZN
        'login' => [self::AUTH, ['POST']],
        'catalog_list' => [self::READ, ['GET']],
        'my_products' => [self::READ, ['GET']],
        'product_details' => [self::READ, ['GET']],
        'qty_changed' => [self::READ, ['GET']],
        'categories' => [self::READ, ['GET']],
        'order_list' => [self::READ, ['GET']],
        'order_details' => [self::READ, ['GET']],
        'create_order' => [self::WRITE, ['POST']],

        // Torod Point: Fulfillment API v5
        'fulfillment_product_list' => [self::READ, ['GET']],
        'fulfillment_product_categories' => [self::READ, ['GET']],
        'fulfillment_order_list' => [self::READ, ['GET']],
        'fulfillment_villages' => [self::READ, ['GET']],
        'fulfillment_product_upsert' => [self::WRITE, ['POST']],
        'fulfillment_order_create' => [self::WRITE, ['POST']],

        // Torod Point: Lastmile API v2
        'lastmile_cities' => [self::READ, ['GET']],
        'lastmile_package_status' => [self::READ, ['GET']],
        // Documented as asking for the URL of an air waybill that already exists, but it is a POST and its effect at LogesTechs has
        // not been observed. Read-only mode promises that nothing but GET requests and the sign-in leaves this host, so it waits with the writes.
        'lastmile_awb' => [self::WRITE, ['POST']],
        'lastmile_package_cancel' => [self::WRITE, ['PUT']],
        // OTO: REST v2 (docs.tryoto.com/api-reference, read 2027-01-01). Many of its questions are POST requests, so each is named here as what it is.
        'oto_refresh_token' => [self::AUTH, ['POST']],
        'oto_health' => [self::READ, ['GET']],
        'oto_account_info' => [self::READ, ['GET']],
        'oto_orders' => [self::READ, ['GET']],
        'oto_order_details' => [self::READ, ['GET']],
        'oto_pickup_locations' => [self::READ, ['GET']],
        'oto_brands' => [self::READ, ['GET']],
        'oto_delivery_options' => [self::READ, ['GET']],
        'oto_label' => [self::READ, ['GET']],
        'oto_credit_transactions' => [self::READ, ['GET']],
        'oto_shipment_transactions' => [self::READ, ['GET']],
        'oto_cod_transactions' => [self::READ, ['GET']],
        'oto_order_status' => [self::READ, ['POST']],
        'oto_order_history' => [self::READ, ['POST']],
        'oto_carriers' => [self::READ, ['POST']],
        'oto_carrier_branches' => [self::READ, ['POST']],
        'oto_cities' => [self::READ, ['POST']],
        'oto_available_cities' => [self::READ, ['POST']],
        'oto_available_cities_for_pickup' => [self::READ, ['POST']],
        'oto_coverage' => [self::READ, ['POST']],
        'oto_fees_of_oto' => [self::READ, ['POST']],
        'oto_fees_of_own_contracts' => [self::READ, ['POST']],
        'oto_fees_of_an_order' => [self::READ, ['POST']],
        'oto_timeslots' => [self::READ, ['POST']],
        'oto_return_details' => [self::READ, ['POST']],
        'oto_create_order' => [self::WRITE, ['POST']],
        'oto_update_order' => [self::WRITE, ['POST']],
        'oto_cancel_order' => [self::WRITE, ['POST']],
        'oto_create_shipment' => [self::WRITE, ['POST']],
        'oto_cancel_shipment' => [self::WRITE, ['POST']],
        'oto_product_list' => [self::READ, ['POST']],
        'oto_product_create' => [self::WRITE, ['POST']],
        'oto_box_create' => [self::WRITE, ['POST']],
        'oto_stock_of_a_place' => [self::READ, ['GET']],
        'oto_stock_of_the_account' => [self::READ, ['GET']],
        'oto_stock_set' => [self::WRITE, ['POST']],
        'oto_inventory_order_create' => [self::WRITE, ['POST']],
        'oto_packing_orders' => [self::READ, ['POST']],
        'oto_packing_status' => [self::WRITE, ['POST']],
        'oto_pickup_branches' => [self::READ, ['POST']],
        'oto_expected_prices' => [self::READ, ['POST']],
        'oto_create_return' => [self::WRITE, ['POST']],
        // Bosta shipping: docs.bosta.co/api, version 2.0.0, read 2027-01-01.
        'bosta_create_delivery' => [self::WRITE, ['POST']],
        'bosta_find_deliveries' => [self::READ, ['POST']],
        'bosta_view_delivery' => [self::READ, ['GET']],
        'bosta_terminate_delivery' => [self::WRITE, ['DELETE']],
        'bosta_labels' => [self::READ, ['POST']],
        'bosta_locations' => [self::READ, ['GET']],
        'bosta_districts' => [self::READ, ['GET']],
        'bosta_ask_pickup' => [self::WRITE, ['POST']],
        'bosta_find_pickups' => [self::READ, ['GET']],
        'bosta_delete_pickup' => [self::WRITE, ['DELETE']],
        // Bosta fulfilment: docs-fulfillment.bosta.co, read 2027-01-01.
        'bosta_create_order' => [self::WRITE, ['POST']],
        'bosta_find_orders' => [self::READ, ['GET']],
        'bosta_view_order' => [self::READ, ['GET']],
        'bosta_cancel_order' => [self::WRITE, ['PUT']],
        'bosta_create_return' => [self::WRITE, ['POST']],
        'bosta_create_exchange' => [self::WRITE, ['POST']],
        'bosta_zones' => [self::READ, ['GET']],
        'bosta_products' => [self::READ, ['GET']],
        'bosta_product' => [self::READ, ['GET']],
        'bosta_create_product' => [self::WRITE, ['POST']],
        // Flextock: help.flextock.com/external-integration, read 2027-01-01. Most of its questions are POST requests.
        'flextock_sign_in' => [self::AUTH, ['POST']],
        'flextock_renew_token' => [self::AUTH, ['POST']],
        'flextock_products' => [self::READ, ['POST']],
        'flextock_create_products' => [self::WRITE, ['POST']],
        // Asked by SKU only. Without SKUs Flextock marks what it answered as received, and that would be a change there.
        'flextock_stock' => [self::READ, ['POST']],
        'flextock_create_order' => [self::WRITE, ['POST']],
        'flextock_order_status' => [self::READ, ['POST']],
        'flextock_order_details' => [self::READ, ['GET']],
        'flextock_cancel_order' => [self::WRITE, ['POST']],
        'flextock_create_return' => [self::WRITE, ['POST']],
        // Flextock marks the orders as printed when it answers their labels, so it waits with the writes.
        'flextock_labels' => [self::WRITE, ['POST']],
    ];

    /** Operations that answer a document. It names the receiver where no redaction can reach, so of its content nothing is kept in the log. */
    private const ANSWERS_A_DOCUMENT = ['bosta_labels', 'flextock_labels'];

    /** Operations whose answers are catalogues or reference data (products, categories, cities): no person is in them. */
    private const ABOUT_THINGS = [
        'catalog_list', 'my_products', 'product_details', 'qty_changed', 'categories',
        'fulfillment_product_list', 'fulfillment_product_categories', 'fulfillment_villages', 'fulfillment_product_upsert', 'lastmile_cities',
        'oto_health', 'oto_carriers', 'oto_cities', 'oto_available_cities', 'oto_available_cities_for_pickup', 'oto_delivery_options',
        'bosta_districts', 'bosta_zones', 'bosta_products', 'bosta_product', 'bosta_create_product', 'flextock_products', 'flextock_create_products', 'flextock_stock',
    ];

    /**
     * Whether what goes to, or comes back from, this operation may describe a person: a login, an order, a package. Everything
     * that is not a known catalogue or reference call does, so a new operation is redacted strictly until someone says otherwise.
     */
    public static function describesPeople(string $operation): bool
    {
        return !in_array($operation, self::ABOUT_THINGS, true);
    }

    public static function answersADocument(string $operation): bool
    {
        return in_array($operation, self::ANSWERS_A_DOCUMENT, true);
    }

    /** One of self::READ, self::AUTH or self::WRITE. Unknown operations and unexpected methods are WRITE. */
    public static function kindOf(string $operation, string $method): string
    {
        $entry = self::REGISTRY[$operation] ?? null;
        if ($entry === null || !in_array(strtoupper($method), $entry[1], true)) {
            return self::WRITE;
        }

        return $entry[0];
    }

    public static function isWrite(string $operation, string $method): bool
    {
        return self::kindOf($operation, $method) === self::WRITE;
    }

    /** @return list<string> the HTTP methods a registered operation may use (none for an unknown operation) */
    public static function methodsOf(string $operation): array
    {
        return self::REGISTRY[$operation][1] ?? [];
    }

    /** @return list<string> every registered operation name */
    public static function registered(): array
    {
        return array_keys(self::REGISTRY);
    }

    /** @return list<string> the operations classified as the given kind */
    public static function operationsOfKind(string $kind): array
    {
        return array_keys(array_filter(self::REGISTRY, static fn (array $entry): bool => $entry[0] === $kind));
    }
}
