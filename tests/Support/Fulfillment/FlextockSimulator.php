<?php

namespace Tests\Support\Fulfillment;

/** Flextock as help.flextock.com/external-integration describes it (read 2027-01-01): most reads are POST, and a new order does not say its Flextock code. */
final class FlextockSimulator extends CompanySimulator
{
    public const ROOT = 'https://api.flextock.com';

    /** @var array<string, array<string, mixed>> by user name */
    private array $accounts = [];

    /** @var array<string, string> access token to user name */
    private array $tokens = [];

    /** @var array<string, string> renewing token to user name */
    private array $renewing = [];

    private int $number = 1;

    protected static function roots(): array
    {
        return [self::ROOT];
    }

    /** @param array<string, mixed> $facts */
    public function account(string $username, array $facts = []): void
    {
        $this->accounts[$username] = $facts + ['password' => 'sim-pass', 'key' => 'sim-key', 'orders' => [], 'products' => [], 'returns' => [], 'prints_labels' => true];
    }

    public function product(string $username, string $sku, int $available = 0, int $damaged = 0): void
    {
        $this->accounts[$username]['products'][$sku] = ['sku_code' => $sku, 'sku_name' => 'Flextock ' . $sku, 'available' => $available, 'damaged' => $damaged];
    }

    public function move(string $username, string $ours, string $status, ?string $below = null, ?string $tracking = null): void
    {
        $this->accounts[$username]['orders'][$ours] = ['status' => $status, 'below' => $below, 'tracking' => $tracking] + $this->accounts[$username]['orders'][$ours];
    }

    public function codeOf(string $username, string $ours): string
    {
        return $this->accounts[$username]['orders'][$ours]['code'];
    }

    /** @return array<string, array<string, mixed>> */
    public function held(string $username, string $what): array
    {
        return $this->accounts[$username][$what];
    }

    /** Every access token lapses now; with $renewing too, nothing but the typed keys is good any more. */
    public function expireTokens(bool $renewing = false): void
    {
        $this->tokens = [];
        $this->renewing = $renewing ? [] : $this->renewing;
    }

    protected function route(string $method, string $root, string $path, array $body, string $authorization): array
    {
        $operation = ['/base/auth' => 'signIn', '/base/auth/refresh' => 'renew'][$path] ?? lcfirst(str_replace('-', '', ucwords(substr($path, strlen('/external-integration/')), '-')));
        if (in_array($operation, ['signIn', 'renew'], true)) {
            return [$operation, $body['username'] ?? null, fn (): array => $this->{$operation}($body)];
        }
        $user = $this->tokens[substr($authorization, strlen('Bearer '))] ?? null;

        return [$operation, $user, fn (): array => $user === null ? [['detail' => 'Given token not valid for any token type'], 401] : $this->{$operation}($this->accounts[$user], $body)];
    }

    private function signIn(array $body): array
    {
        $account = $this->accounts[$body['username'] ?? ''] ?? null;
        if ($account === null || $account['password'] !== ($body['password'] ?? null) || $account['key'] !== ($body['key'] ?? null)) {
            return [['detail' => 'No active account found with the given credentials'], 401];
        }

        return [$this->issued($body['username']), 200];
    }

    private function renew(array $body): array
    {
        $user = $this->renewing[$body['refresh'] ?? ''] ?? null;

        return $user === null ? [['detail' => 'Token is invalid or expired'], 401] : [['access' => $this->issued($user)['access']], 200];
    }

    private function issued(string $user): array
    {
        $number = $this->number++;
        $this->tokens['sim-access-' . $number] = $this->renewing['sim-refresh-' . $number] = $user;

        return ['refresh' => 'sim-refresh-' . $number, 'access' => 'sim-access-' . $number];
    }

    private function createOrder(array &$account, array $body): array
    {
        foreach (['phone_number', 'country', 'city', 'area', 'address_line1'] as $field) {
            if (($body['customer_address'][$field] ?? '') === '') {
                return [["{$field} is required for customer_address"], 400];
            }
        }
        if (isset($account['orders'][$body['order_code']])) {
            return [["Order code: {$body['order_code']} already exists."], 400];
        }
        if ($body['requires_self_delivery'] && !isset($body['shipment_data']['tracking_number'], $body['shipment_data']['courier_name_code'])) {
            return [['detail' => 'Tracking number is required for self-delivery orders.'], 406];
        }
        $account['orders'][$body['order_code']] = $body + ['code' => 'FTT-OT-' . $this->number++, 'status' => 'pending', 'below' => null, 'tracking' => null];

        return [['message' => 'Order created successfully.'], 200];
    }

    private function orderStatus(array &$account, array $body): array
    {
        $show = static fn (string $ours): array => [
            'order_code' => $ours, 'courier_name' => $account['orders'][$ours]['tracking'] === null ? null : 'Flextock Express', 'order_status' => $account['orders'][$ours]['status'],
            'order_sub_status' => $account['orders'][$ours]['below'], 'tracking_number' => $account['orders'][$ours]['tracking'], 'tracking_url' => null,
        ];
        if (isset($body['order_code_array'])) {
            [$known, $unknown] = [array_intersect($body['order_code_array'], array_keys($account['orders'])), array_diff($body['order_code_array'], array_keys($account['orders']))];

            return [['successful_orders' => array_values(array_map($show, $known)), 'unsuccessful_orders' => array_values($unknown)], 200];
        }

        return isset($account['orders'][$body['order_code']]) ? [$show($body['order_code']), 200] : [['message' => 'Error order code.'], 400];
    }

    private function orderDetails(array &$account, array $body): array
    {
        $ours = $this->ofCode($account, $body['order_code'] ?? '');

        return $ours === null ? [['message' => 'Not a valid order code'], 404]
            : [['order_code' => $body['order_code'], 'sku' => array_column($account['orders'][$ours]['line_items'], 'sku_code'), 'COD' => 100.0], 200];
    }

    private function cancelOrder(array &$account, array $body): array
    {
        $ours = $this->ofCode($account, $body['order_code'] ?? '');
        if ($ours === null) {
            return [['detail' => 'Order not found'], 404];
        }
        $account['orders'][$ours]['status'] = 'canceled';

        return [['message' => 'Order cancelled successfully'], 200];
    }

    private function createReturnOrder(array &$account, array $body): array
    {
        if ($this->ofCode($account, $body['outbound_order_code'] ?? '') === null) {
            return [['detail' => 'Outbound order not found'], 404];
        }
        $account['returns'][] = $body;

        return [['message' => 'Return order created successfully.'], 201];
    }

    private function orderAwb(array &$account, array $body): array
    {
        return $account['prints_labels'] && $this->ofCode($account, $body['orders'][0]['order_code'] ?? '') !== null ? ['%PDF-1.4 label', 200] : [['detail' => 'Not allowed for this account'], 403];
    }

    private function listProducts(array &$account): array
    {
        return [array_map(static fn (array $good): array => array_intersect_key($good, ['sku_code' => 1, 'sku_name' => 1]), array_values($account['products'])), 200];
    }

    private function createProducts(array &$account, array $body): array
    {
        return [['response' => array_map(static function (array $good) use (&$account): array {
            $isThere = isset($account['products'][$good['sku_code']]);
            $account['products'][$good['sku_code']] ??= $good + ['available' => 0, 'damaged' => 0];

            return ['sku_code' => $good['sku_code'], 'message' => $isThere ? 'SKU code already exists.' : 'SKU code created successfully.'];
        }, $body['products'])], 200];
    }

    private function inventoryLevels(array &$account, array $body): array
    {
        $known = array_intersect_key($account['products'], array_flip($body['skus'] ?? array_keys($account['products'])));

        return [['skus' => array_values(array_map(static fn (array $good): array => [
            'sku_code' => $good['sku_code'], 'sellable' => ['total_quantity' => $good['available'] + 1, 'on_ground_quantity' => $good['available'], 'reserved_quantity' => 1],
            'non_sellable' => ['total_quantity' => $good['damaged'], 'damaged' => ['used' => $good['damaged'], 'repackage' => 0, 'missing_part' => 0, 'scrap' => 0]],
        ], $known)), 'not_found_skus' => array_values(array_diff($body['skus'] ?? [], array_keys($known))), 'meta' => ['returned_count' => count($known), 'remaining_unsynced_count' => 0]], 200];
    }

    private function ofCode(array $account, string $code): ?string
    {
        foreach ($account['orders'] as $ours => $held) {
            if ($held['code'] === $code) {
                return (string) $ours;
            }
        }

        return null;
    }
}
