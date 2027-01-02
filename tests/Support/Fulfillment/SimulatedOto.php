<?php

namespace Tests\Support\Fulfillment;

use App\Services\Fulfillment\Providers\Oto\AsksOto;
use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\ProviderConfig;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;

/**
 * The goods, the stock and the money of OTO as its pages of 2027-01-01 describe them, one memory for each account. It reaches nothing.
 *
 * What it does not know it refuses, so a call nobody wrote down is seen.
 */
final class SimulatedOto implements AsksOto
{
    /** @var list<array{account: string, operation: string, method: string, path: string, with: array<string, mixed>}> */
    public array $calls = [];

    /** @var array<string, array<string, array<string, mixed>>> by account and sku */
    public array $products = [];

    /** @var array<string, array<string, array<string, int>>> by account, place ('' for units that stand in none) and sku */
    public array $stock = [];

    /** @var array<string, array<string, list<array<string, mixed>>>> by account: credit, shipments, cash, expected, packing, stores */
    public array $lists = [];

    /** @var array<string, bool> accounts without the system of a warehouse */
    public array $withoutWarehouse = [];

    /** @var array<string, list<Closure|string>> by path: what happens instead of the answer, or `cut` where it is done and its answer lost */
    private array $insteadOf = [];

    public function once(string $path, Closure|string $what): void
    {
        $this->insteadOf[$path][] = $what;
    }

    public function calledTimes(string $path): int
    {
        return count(array_filter($this->calls, static fn (array $call): bool => $call['path'] === $path));
    }

    public function ask(ProviderConfig $account, string $operation, string $method, string $path, array $with = []): HttpResult
    {
        $name = $account->country;
        $this->calls[] = ['account' => $name, 'operation' => $operation, 'method' => $method, 'path' => $path, 'with' => $with];
        $this->insteadOf[$path] ??= [];
        $instead = array_shift($this->insteadOf[$path]);
        if ($instead instanceof Closure) {
            return $instead($with);
        }
        $answer = $this->answer($name, $path, $with);

        return $instead === 'cut' ? self::lost() : $answer;
    }

    public static function lost(): HttpResult
    {
        return new HttpResult(HttpResult::AMBIGUOUS, null, null, '', 'the connection was closed', 1, 'test');
    }

    /** @param array<string, mixed> $json */
    public static function says(array $json, int $status = 200): HttpResult
    {
        $kind = match (true) {
            $status < 300 => HttpResult::SUCCESS,
            $status === 429 => HttpResult::RATE_LIMITED,
            in_array($status, [401, 403], true) => HttpResult::AUTH_ERROR,
            $status >= 500 => HttpResult::SERVER_ERROR,
            default => HttpResult::REJECTED,
        };

        return new HttpResult($kind, $status, $json, (string) json_encode($json), null, 1, 'test');
    }

    public static function refuses(string $code, string $words, int $status = 400): HttpResult
    {
        return self::says(['success' => false, 'otoErrorCode' => $code, 'otoErrorMessage' => $words], $status);
    }

    /** The goods, the stock and the cash of an account beside the orders and the parcels {@see OtoSimulator} plays, so that one account answers for both. */
    public function answerBeside(OtoSimulator $oto, string $account): void
    {
        foreach (['productList', 'createProduct', 'addBox', 'checkInventoryStock', 'checkGlobalStock', 'updateStockQuantity', 'createInventoryOrder', 'getPackingOrders', 'updatePackingStatus', 'codTransactions'] as $path) {
            $oto->on($path, function (array &$ignored, array $with) use ($account, $path): PromiseInterface {
                $answer = $this->answer($account, $path, $with);

                return Http::response($answer->json, $answer->status);
            });
        }
    }

    /** @param array<string, mixed> $with */
    private function answer(string $account, string $path, array $with): HttpResult
    {
        $needsWarehouse = ['checkInventoryStock', 'checkGlobalStock', 'updateStockQuantity', 'createInventoryOrder'];
        if (in_array($path, $needsWarehouse, true) && ($this->withoutWarehouse[$account] ?? false)) {
            return self::refuses('OTO1150', 'This API is not in your plan', 403);
        }

        return match ($path) {
            'productList' => $this->productList($account, $with),
            'createProduct' => $this->createProduct($account, $with),
            'addBox' => $this->addBox($account, $with),
            'checkInventoryStock' => $this->inventory($account, $with),
            'checkGlobalStock' => $this->everywhere($account, $with),
            'updateStockQuantity' => $this->setStock($account, $with),
            'createInventoryOrder' => $this->inventoryOrder($account, $with),
            'getPackingOrders' => self::says(['success' => true, 'orders' => $this->lists[$account]['packing'][$with['warehouseCode']] ?? []]),
            'updatePackingStatus' => self::says(['success' => true]),
            'availableStoresForPickup' => ($this->lists[$account]['stores'] ?? []) === [] ? self::refuses('OTO1184', 'No stores', 404) : self::says(['success' => true, 'stores' => $this->lists[$account]['stores']]),
            'creditTransactions' => self::says(['success' => true, 'transactions' => $this->page($this->lists[$account]['credit'] ?? [], $with)]),
            'shipmentTransactions' => self::says(['success' => true, 'shipments' => $this->page($this->lists[$account]['shipments'] ?? [], $with)]),
            'codTransactions' => self::says(['success' => true, 'walletTransactions' => $this->page($this->lists[$account]['cash'] ?? [], $with)]),
            'getShippingPriceTransactionsList' => self::says(['success' => true, 'shippingTransactions' => array_values(array_filter($this->lists[$account]['expected'] ?? [], static fn (array $row): bool => $row['orderID'] === $with['orderId']))]),
            default => self::refuses('OTO0000', 'The simulator does not know ' . $path, 404),
        };
    }

    /** @param array<string, mixed> $with */
    private function productList(string $account, array $with): HttpResult
    {
        $all = array_values($this->products[$account] ?? []);

        return self::says(['success' => true, 'productCount' => count($all), 'products' => array_slice($all, ($with['currentPage'] - 1) * $with['pageSize'], $with['pageSize'])]);
    }

    /** @param array<string, mixed> $with */
    private function createProduct(string $account, array $with): HttpResult
    {
        if (!isset($with['price'], $with['taxAmount'], $with['sku'], $with['productName'])) {
            return self::refuses('OTO1003', 'A required field is missing');
        }
        $this->products[$account][$with['sku']] = ['sku' => $with['sku'], 'name' => $with['productName'], 'barcode' => $with['barcode'] ?? null];

        return self::says(['success' => true, 'productId' => 9000 + count($this->products[$account])]);
    }

    /** @param array<string, mixed> $with */
    private function addBox(string $account, array $with): HttpResult
    {
        if (isset($this->lists[$account]['boxes'][$with['name']])) {
            return self::refuses('OTO1147', 'Box name already exists');
        }
        $this->lists[$account]['boxes'][$with['name']] = [$with];

        return self::says(['success' => true]);
    }

    /** @param array<string, mixed> $with */
    private function inventory(string $account, array $with): HttpResult
    {
        $stock = [];
        foreach (explode(',', $with['sku']) as $sku) {
            foreach ($this->stock[$account] ?? [] as $place => $units) {
                if (isset($units[$sku]) && ($place === '' || $place === ($with['pickupLocationCode'] ?? $place))) {
                    $stock[$sku][] = ['sku' => $sku, 'quantityOnHand' => $units[$sku], 'quantityForecasted' => $units[$sku]] + ($place === '' ? [] : ['pickupLocationCode' => $place]);
                }
            }
        }

        return self::says(['success' => true, 'stock' => $stock]);
    }

    /** @param array<string, mixed> $with */
    private function everywhere(string $account, array $with): HttpResult
    {
        $stock = [];
        foreach (explode(',', $with['sku']) as $sku) {
            $units = array_sum(array_column($this->stock[$account] ?? [], $sku));
            $stock[$sku] = [['sku' => $sku, 'quantityOnHand' => $units, 'quantityForecasted' => $units]];
        }

        return self::says(['success' => true, 'stock' => $stock]);
    }

    /** @param array<string, mixed> $with */
    private function setStock(string $account, array $with): HttpResult
    {
        if ($with['actionType'] !== 'set') {
            return self::refuses('OTO1130', 'The simulator does not guess what adjust does');
        }
        $this->stock[$account][$with['locationCode']][$with['sku']] = $with['qty'];

        return self::says(['success' => true, 'transactionID' => 'T' . count($this->calls)]);
    }

    /** @param array<string, mixed> $with */
    private function inventoryOrder(string $account, array $with): HttpResult
    {
        $this->lists[$account]['inventory'][] = $with;

        return self::says(['success' => true, 'otoId' => 700 + count($this->lists[$account]['inventory'])]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $with
     * @return list<array<string, mixed>>
     */
    private function page(array $rows, array $with): array
    {
        return array_slice($rows, ($with['page'] - 1) * $with['perPage'], $with['perPage']);
    }
}
