<?php

namespace Tests\Support\Fulfillment;

/**
 * Bosta as its two documentations describe it (docs.bosta.co/api 2.0.0 and docs-fulfillment.bosta.co, read 2027-01-01). Two systems: a key of one is a
 * stranger to the other. What the pages leave open is played the careful way: nothing found is an empty answer, and a number used twice is refused.
 */
final class BostaSimulator extends CompanySimulator
{
    public const SHIPPING = 'https://app.bosta.co/api/v2';
    public const FULFILMENT = 'https://api-fulfillment.bosta.co/api/v1';

    /** @var array<string, array<string, mixed>> by "root|key" */
    private array $accounts = [];

    private int $number = 7000000;

    protected static function roots(): array
    {
        return [self::SHIPPING, self::FULFILMENT];
    }

    /** @param array<string, mixed> $facts */
    public function account(string $root, string $key, array $facts = []): void
    {
        $this->accounts[$root . '|' . $key] = $facts + ['deliveries' => [], 'orders' => [], 'pickups' => [], 'products' => [], 'places' => self::places()];
    }

    /** The same name stands in two governorates. @return list<array<string, mixed>> */
    public static function places(): array
    {
        $district = static fn (string $id, string $en, string $ar, bool $served = true): array => [
            'zoneId' => 'zone-' . $id, 'zoneName' => $en, 'zoneOtherName' => $ar, 'districtId' => $id, 'districtName' => $en, 'districtOtherName' => $ar, 'pickupAvailability' => $served, 'dropOffAvailability' => $served,
        ];

        return [
            ['cityId' => 'cai', 'cityName' => 'Cairo', 'cityOtherName' => 'القاهره', 'cityCode' => 'EG-01', 'districts' => [$district('cai-heliopolis', 'Heliopolis', 'مصر الجديده'), $district('cai-salam', 'El Salam', 'السلام')]],
            ['cityId' => 'ism', 'cityName' => 'Ismailia', 'cityOtherName' => 'الاسماعيليه', 'cityCode' => 'EG-19', 'districts' => [$district('ism-salam', 'El Salam', 'السلام'), $district('ism-far', 'Serabium', 'سرابيوم', false)]],
        ];
    }

    /** @param array<string, mixed> $facts */
    public function product(string $key, string $sku, array $facts = []): void
    {
        $this->accounts[self::FULFILMENT . '|' . $key]['products'][$sku] = $facts + [
            'id' => 'prod-' . $sku, 'name' => 'Bosta ' . $sku, 'skuCode' => $sku, 'price' => 100, 'itemValue' => 50, 'quantityOnHand' => 0, 'quantityReserved' => 0, 'availableQuantity' => 0, 'isActive' => true,
        ];
    }

    /** @param array{code: int, value: string} $state */
    public function move(string $key, string $tracking, array $state, string $type = 'SEND'): void
    {
        $this->accounts[self::SHIPPING . '|' . $key]['deliveries'][$tracking] = ['state' => $state, 'type' => ['code' => 10, 'value' => $type]] + $this->accounts[self::SHIPPING . '|' . $key]['deliveries'][$tracking];
    }

    /** @param array<string, mixed> $facts */
    public function changeOrder(string $key, string $id, array $facts): void
    {
        $this->accounts[self::FULFILMENT . '|' . $key]['orders'][$id] = array_replace_recursive($this->accounts[self::FULFILMENT . '|' . $key]['orders'][$id], $facts);
    }

    /** @return array<string, array<string, mixed>> */
    public function held(string $root, string $key, string $what): array
    {
        return $this->accounts[$root . '|' . $key][$what];
    }

    protected function route(string $method, string $root, string $path, array $body, string $authorization): array
    {
        $account = $root . '|' . $authorization;
        $isKnown = isset($this->accounts[$account]);
        $operation = match (true) {
            $root === self::SHIPPING && $path === '/deliveries' => 'createDelivery',
            $path === '/deliveries/search' => 'searchDeliveries',
            $path === '/deliveries/mass-awb' => 'labels',
            str_ends_with($path, '/terminate') => 'terminate',
            str_starts_with($path, '/deliveries/business/') => 'viewDelivery',
            $path === '/pickup-locations' => 'locations',
            $path === '/cities/getAllDistricts', $path === '/zones' => 'districts',
            $path === '/pickups/search' => 'searchPickups',
            $path === '/pickups' => 'createPickup',
            str_starts_with($path, '/pickups/') => 'deletePickup',
            $path === '/orders' => $method === 'POST' ? 'createOrder' : 'listOrders',
            $path === '/orders/return' => 'createReturn',
            $path === '/orders/exchange' => 'createExchange',
            str_ends_with($path, '/cancel') => 'cancelOrder',
            str_starts_with($path, '/orders/') => 'viewOrder',
            $path === '/inventory/products' => $method === 'POST' ? 'createProduct' : 'listProducts',
            default => 'viewProduct',
        };
        $number = rawurldecode((string) (explode('/', str_replace(['/deliveries/business/', '/inventory/products/', '/pickups/', '/orders/'], '', $path))[0]));

        return [$operation, $isKnown ? $authorization : null, fn (): array => $isKnown
            ? $this->{$operation}($this->accounts[$account], $body, $number)
            : [['success' => false, 'message' => 'Unauthorized', 'errorCode' => 1007], 401]];
    }

    private function createDelivery(array &$account, array $body): array
    {
        $place = $body['dropOffAddress'] ?? $body['pickupAddress'] ?? [];
        if (!isset($body['type'], $body['cod'], $body['receiver']['firstName'], $body['receiver']['phone'], $place['districtId']) || mb_strlen($place['firstLine'] ?? '') <= 5) {
            return [['success' => false, 'message' => 'Invalid data', 'errorCode' => 1000], 400];
        }
        foreach ($account['deliveries'] as $held) {
            if ($held['uniqueBusinessReference'] === $body['uniqueBusinessReference']) {
                return [['success' => false, 'message' => 'uniqueBusinessReference must be unique', 'errorCode' => 3009], 400];
            }
        }
        $tracking = (string) $this->number++;
        $account['deliveries'][$tracking] = $body + ['_id' => 'd' . $tracking, 'trackingNumber' => $tracking, 'state' => ['code' => 10, 'value' => 'Pickup requested'], 'shipmentFees' => 63.949];

        return [['success' => true, 'message' => 'Delivery created successfully.', 'data' => self::shown($account['deliveries'][$tracking], ['_id', 'trackingNumber', 'businessReference', 'state'])], 200];
    }

    private function searchDeliveries(array &$account, array $body): array
    {
        $found = array_values(array_filter($account['deliveries'], static fn (array $held): bool => $held['businessReference'] === ($body['businessReference'] ?? null)));

        return [['success' => true, 'message' => 'done', 'data' => $found === [] ? [] : self::seen($found[0])], 200];
    }

    private function viewDelivery(array &$account, array $body, string $number): array
    {
        return isset($account['deliveries'][$number]) ? [['success' => true, 'message' => 'done', 'data' => self::seen($account['deliveries'][$number])], 200]
            : [['success' => false, 'message' => 'Delivery not found', 'errorCode' => 1066], 404];
    }

    private function terminate(array &$account, array $body, string $number): array
    {
        if (($account['deliveries'][$number]['state']['code'] ?? 0) !== 10) {
            return [['success' => false, 'message' => 'Delivery can not be terminated', 'errorCode' => 1066], 404];
        }
        $account['deliveries'][$number]['state'] = ['code' => 48, 'value' => 'Terminated'];

        return [['success' => true, 'message' => 'done', 'data' => ['_id' => $account['deliveries'][$number]['_id']]], 200];
    }

    private function labels(array &$account, array $body): array
    {
        return isset($account['deliveries'][$body['trackingNumbers']]) ? [['success' => true, 'message' => 'done', 'data' => base64_encode('%PDF-1.4 label of ' . $body['trackingNumbers'])], 200]
            : [['success' => false, 'message' => 'not found', 'errorCode' => 1066], 404];
    }

    private function locations(array &$account): array
    {
        return [['success' => true, 'data' => ['total' => 1, 'list' => [['_id' => 'loc-1', 'locationName' => 'Main warehouse', 'isDefault' => true]], 'page' => 1, 'limit' => 50, 'pages' => 1]], 200];
    }

    private function districts(array &$account, array $body): array
    {
        return [['success' => true, 'message' => 'done', 'data' => $account['places']], 200];
    }

    private function createPickup(array &$account, array $body): array
    {
        $id = 'p' . $this->number++;
        $account['pickups'][$id] = ['_id' => $id, 'scheduledDate' => $body['scheduledDate'], 'businessLocationId' => $body['businessLocationId'], 'state' => 'Requested'];

        return [['success' => true, 'data' => $account['pickups'][$id]], 200];
    }

    private function searchPickups(array &$account, array $body): array
    {
        return [['success' => true, 'data' => ['total' => count($account['pickups']), 'list' => array_values($account['pickups']), 'page' => 1, 'limit' => 50, 'pages' => 1]], 200];
    }

    private function deletePickup(array &$account, array $body, string $number): array
    {
        unset($account['pickups'][$number]);

        return [['success' => true, 'message' => 'done'], 200];
    }

    private function createOrder(array &$account, array $body): array
    {
        foreach ($account['orders'] as $id => $held) {
            if (($held['uniqueOrderReference'] ?? null) === $body['uniqueOrderReference']) {
                return [['success' => true, 'message' => 'Order created successfully', 'data' => ['order' => ['id' => $id]]], 201];
            }
        }
        foreach ($body['items'] as $item) {
            if (!isset($account['products'][$item['skuCode']])) {
                return [['success' => false, 'message' => 'Invalid data provided', 'errors' => []], 400];
            }
        }
        $id = 'B' . $this->number++;
        $account['orders'][$id] = $body + ['id' => $id, 'orderNumber' => $body['orderAlias'], 'status' => 'PENDING', 'displayStatus' => 'New Order', 'trackingNumber' => null, 'shipment' => []];

        return [['success' => true, 'message' => 'Order created successfully', 'data' => ['order' => ['id' => $id]]], 201];
    }

    private function listOrders(array &$account, array $body): array
    {
        $found = array_values(array_filter($account['orders'], static fn (array $held): bool => $held['orderNumber'] === ($body['orderNumber'] ?? null)));

        return [['success' => true, 'data' => $found, 'meta' => ['pagination' => ['totalItems' => count($found), 'totalPages' => 1, 'currentPage' => 1, 'limit' => 10, 'nextPage' => null]]], 200];
    }

    private function viewOrder(array &$account, array $body, string $number): array
    {
        return isset($account['orders'][$number]) ? [['success' => true, 'data' => $account['orders'][$number]], 200] : [['success' => false, 'message' => 'Order not found'], 404];
    }

    private function cancelOrder(array &$account, array $body, string $number): array
    {
        if (!in_array($account['orders'][$number]['displayStatus'] ?? null, ['Creating', 'New Order', 'Awaiting Action'], true)) {
            return [['success' => 'false', 'message' => 'Cannot cancel order in current status'], 400];
        }
        $account['orders'][$number]['displayStatus'] = 'Cancelled';

        return [['success' => 'true', 'message' => 'Order cancelled successfully'], 200];
    }

    private function createReturn(array &$account, array $body): array
    {
        return $this->second($account, $body, 'RETURN');
    }

    private function createExchange(array &$account, array $body): array
    {
        return $this->second($account, $body, 'EXCHANGE');
    }

    private function second(array &$account, array $body, string $type): array
    {
        if (!isset($account['orders'][$body['referenceOrderId'] ?? ''])) {
            return [['success' => false, 'message' => 'Order not found'], 404];
        }
        $id = 'B' . $this->number++;
        $account['orders'][$id] = $body + ['id' => $id, 'orderNumber' => $id, 'type' => $type, 'status' => 'PENDING', 'trackingNumber' => (string) $this->number++];

        return [['success' => true, 'message' => 'created', 'data' => ['order' => self::shown($account['orders'][$id], ['id', 'orderNumber', 'type', 'status', 'trackingNumber'])]], 201];
    }

    private function listProducts(array &$account, array $body): array
    {
        $limit = (int) ($body['limit'] ?? 10);

        return [['success' => true, 'data' => array_slice(array_values($account['products']), ((int) ($body['page'] ?? 1) - 1) * $limit, $limit), 'meta' => ['total' => count($account['products'])]], 200];
    }

    private function viewProduct(array &$account, array $body, string $number): array
    {
        return isset($account['products'][$number]) ? [['success' => true, 'data' => $account['products'][$number]], 200] : [['success' => false, 'message' => 'Product not found'], 404];
    }

    private function createProduct(array &$account, array $body): array
    {
        if (isset($account['products'][$body['skuCode']])) {
            return [['success' => false, 'message' => 'Product with this SKU code already exists.'], 400];
        }
        $account['products'][$body['skuCode']] = $body + ['quantityOnHand' => 0, 'quantityReserved' => 0, 'availableQuantity' => 0];

        return [['success' => true, 'message' => 'Product created successfully', 'data' => ['id' => 'prod_1', 'skuCode' => $body['skuCode']]], 201];
    }

    private static function seen(array $held): array
    {
        return self::shown($held, ['_id', 'trackingNumber', 'businessReference', 'state', 'cod', 'shipmentFees']) + ['type' => is_array($held['type']) ? $held['type'] : ['code' => $held['type'], 'value' => 'SEND']];
    }

    /** @param list<string> $fields */
    private static function shown(array $held, array $fields): array
    {
        return array_intersect_key($held, array_flip($fields));
    }
}
