<?php

namespace Tests\Support;

/**
 * The one list of the customer v1 answers whose SHAPE is a committed contract, and where that contract lives.
 *
 * It is here rather than in a test because two suites drive it: the answers of an order, a cart and a customer need
 * the six-storefront CHECKOUT world, and `/api/v1/config` and `/api/v1/app-health` need the CONFIG world, whose
 * builder creates tables the checkout world has already made. Composing the two builders means dropping and
 * refilling eight reference tables mid-way and then patching one column the other builder shapes differently --
 * which is a fixture arguing with a fixture, not a contract. So each suite uses the builder it was written for, and
 * the list, the directory and the regeneration switch are named once, here, where a third test can hold the whole
 * set to its manifest.
 *
 * @see \Tests\Feature\CustomerApi\AnswerShapesTest the answers of the checkout world
 * @see \Tests\Feature\CustomerApi\ConfigAnswerShapeTest the two answers of the config world
 * @see \Tests\Feature\CustomerApi\TheRecordedShapesAreCurrentTest the manifest and the orphans, over the whole set
 */
final class CustomerV1Shapes
{
    public const DIRECTORY = 'docs/gcc/customer-v1-shapes';

    /** Set it to regenerate, and only on the engine the platform runs on. */
    public const UPDATE = 'CUSTOMER_V1_SHAPES_UPDATE';

    /** The market the shapes are recorded on: the default one, so what is committed is the Saudi baseline's own answer. */
    public const MARKET = 'SA';

    /** Replaced with the id of an order a real checkout placed. */
    public const ORDER = '{order}';

    /**
     * The answers of an order, a cart, a customer and their lists: everything that needs a checkout to have happened.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}> case name => [file name, method, uri, signed in]
     */
    public static function ofTheCheckoutWorld(): array
    {
        $signedIn = static fn (string $name, string $uri): array => [$name, 'get', $uri, true];

        return [
            'the markets the app may offer' => ['storefronts', 'get', '/api/v1/storefronts', false],
            'the customer and the balances of the market' => $signedIn('customer-info', '/api/v1/customer/info'),
            'the order history' => $signedIn('order-list', '/api/v1/customer/order/list?limit=10&offset=1'),
            'one order' => $signedIn('order-details', '/api/v1/customer/order/details?order_id=' . self::ORDER),
            'one order by its id' => $signedIn('order-by-id', '/api/v1/customer/order/get-order-by-id?order_id=' . self::ORDER),
            'one order, tracked' => $signedIn('order-track', '/api/v1/order/track?order_id=' . self::ORDER),
            'the cart' => $signedIn('cart', '/api/v1/cart'),
            'the address book' => $signedIn('address-list', '/api/v1/customer/address/list'),
            // `limit` and `offset` are REQUIRED by both controllers and are validated before anything is read, so an
            // address without them answers 200 with an `errors` body -- which is what these two files recorded the
            // first time, and is why the suite now refuses a shape that is nothing but a refusal.
            'the wallet' => $signedIn('wallet-list', '/api/v1/customer/wallet/list?limit=10&offset=1'),
            'the points' => $signedIn('loyalty-list', '/api/v1/customer/loyalty/list?limit=10&offset=1'),
            'the notifications' => $signedIn('notifications', '/api/v1/notifications'),
        ];
    }

    /**
     * The answer an app asks for before it has a customer, a cart or an order.
     *
     * `/api/v1/app-health` is deliberately NOT here although the app calls it: it is a write beacon that always
     * answers 204 with no body, so it has no shape for an app to be written against. A contract over it would be a
     * file saying nothing.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public static function ofTheConfigWorld(): array
    {
        return [
            'what the app is told about the market it chose' => ['config', 'get', '/api/v1/config', false],
        ];
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> */
    public static function all(): array
    {
        return [...self::ofTheCheckoutWorld(), ...self::ofTheConfigWorld()];
    }

    /** @return list<string> the file each recorded shape lives in */
    public static function files(): array
    {
        $files = array_map(static fn (array $case): string => $case[0] . '.json', array_values(self::all()));
        sort($files);

        return $files;
    }
}
