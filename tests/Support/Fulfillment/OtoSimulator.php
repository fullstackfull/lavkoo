<?php

namespace Tests\Support\Fulfillment;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * OTO as its documentation describes it, standing in for the real one: nobody here has an account there, and nothing these tests do leaves the machine.
 *
 * Every address, field, code and answer was taken from docs.tryoto.com/api-reference as read on 2027-01-01. What the documentation leaves open is
 * settled here in the way that is hardest on us, and is marked UNDOCUMENTED, so that what passes here is not taken for what was seen at OTO:
 *
 *  - a shipment is only *asked for* by `createShipment`: its number appears later, when `settle()` is called, as at OTO where a carrier answers first;
 *  - an order number is unique in one account for good, also after the order was cancelled;
 *  - an answer can be lost after the work was done (`loseAnswerOf`) or before it arrived (`dropBefore`): from outside the two look the same.
 *
 * Two accounts never see each other, and the test address and the live one are two worlds.
 */
final class OtoSimulator
{
    public const LIVE = 'https://api.tryoto.com';
    public const TEST = 'https://staging-api.tryoto.com';

    private const PLANS = ['FreePackage' => 1, 'StarterPackage' => 2, 'ScalePackage' => 3, 'ProPackage' => 4, 'EnterprisePackage' => 5];

    /** Endpoints OTO sells from a plan upwards; whatever is not named is in every plan. */
    private const NEEDS = [
        'checkDeliveryFee' => 2, 'getDeliveryOptions' => 2, 'getReturnLink' => 2, 'checkCoverage' => 2, 'availableTimeslots' => 2, 'getBrandList' => 2,
        'updateOrderStatus' => 3, 'checkOrderAvailability' => 4, 'trackShipment' => 5,
    ];

    /** @var array<string, array<string, mixed>> accounts by "base|refresh token" */
    private array $accounts = [];

    /** @var array<string, array{account: string, until: int}> */
    private array $tokens = [];

    /** @var list<array{operation: string, method: string, account: string|null, body: array<string, mixed>}> every request that arrived */
    public array $calls = [];

    /** @var array<string, int> */
    private array $lostAfter = [];

    /** @var array<string, int> */
    private array $lostBefore = [];

    /** @var array<string, list<array{0: array<string, mixed>, 1: int}>> */
    private array $scripted = [];

    /** @var array<string, Closure> */
    private array $extra = [];

    private int $number = 540000;

    public static function start(): self
    {
        $simulator = new self();
        Http::fake([
            self::LIVE . '/*' => static fn (Request $request): PromiseInterface => $simulator->answer($request, self::LIVE),
            self::TEST . '/*' => static fn (Request $request): PromiseInterface => $simulator->answer($request, self::TEST),
        ]);

        return $simulator;
    }

    /** @param array<string, mixed> $facts credit, options, own_options, cities, covered, pickup_locations, brands, automation */
    public function account(string $refreshToken, string $plan = 'EnterprisePackage', string $base = self::TEST, array $facts = []): void
    {
        $this->accounts[$base . '|' . $refreshToken] = $facts + [
            'base' => $base, 'refresh' => $refreshToken, 'plan' => $plan, 'credit' => 1000.0, 'mobile' => '966500000000', 'name' => 'Simulated shop',
            'orders' => [], 'options' => self::offers(), 'own_options' => [], 'cities' => self::places(), 'available_cities' => ['Riyadh' => 'الرياض', 'Jeddah' => 'جدة'],
            'pickup_cities' => ['Riyadh'], 'pickup_locations' => [], 'brands' => [], 'branches' => [], 'credit_transactions' => [], 'cod_transactions' => [],
            'currency' => 'SAR', 'token_seconds' => '3600', 'refuses_cancel' => false,
        ];
    }

    /** @param array<string, mixed> $facts */
    public function change(string $refreshToken, array $facts, string $base = self::TEST): void
    {
        $this->accounts[$base . '|' . $refreshToken] = array_replace($this->accounts[$base . '|' . $refreshToken], $facts);
    }

    /** What the documentation of the fee endpoints shows, shortened. @return list<array<string, mixed>> */
    public static function offers(): array
    {
        $common = ['trackingType' => 'excellent', 'currency' => 'SAR', 'maxFreeWeight' => 15, 'extraWeightPerKg' => 1];

        return [
            $common + ['serviceType' => 'express', 'deliveryOptionName' => 'SMSA Express', 'deliveryOptionId' => 2828, 'deliveryCompanyName' => 'smsa', 'deliveryType' => 'toCustomerDoorstep',
                'price' => 21, 'returnFee' => 20, 'codCharge' => 5, 'maxCODValue' => 3000, 'maxOrderValue' => 5000, 'pickupCutOffTime' => '14:00', 'avgDeliveryTime' => '1 to 3 Working Days',
                'pickupDropoff' => 'freePickup', 'estimatedPickupDate' => '2027-01-02', 'estimatedDeliveryDate' => '2027-01-05'],
            $common + ['serviceType' => 'sameDay', 'deliveryOptionName' => 'Deliver Now', 'deliveryOptionId' => 7109, 'deliveryCompanyName' => 'delivernow', 'deliveryType' => 'toCustomerDoorstep',
                'price' => 16, 'returnFee' => 16, 'codCharge' => 3, 'maxCODValue' => 3000, 'maxOrderValue' => 5000, 'pickupCutOffTime' => '12:00', 'avgDeliveryTime' => 'Same Day of Pickup Date',
                'pickupDropoff' => 'freePickup', 'estimatedPickupDate' => '2027-01-02', 'estimatedDeliveryDate' => '2027-01-02'],
            $common + ['serviceType' => 'pudo', 'deliveryOptionName' => 'Aramex PUDO', 'deliveryOptionId' => 7231, 'deliveryCompanyName' => 'aramex', 'deliveryType' => 'pickupByCustomer',
                'price' => 13, 'returnFee' => 13, 'codCharge' => 6, 'maxCODValue' => 0, 'maxOrderValue' => 7000, 'avgDeliveryTime' => '1 to 2 Working Days', 'pickupDropoff' => 'dropoffOnly',
                'estimatedPickupDate' => '2027-01-02', 'estimatedDeliveryDate' => '2027-01-04'],
        ];
    }

    /** `getCities` gives a place no number: a name, a state and a country written out. @return list<array<string, mixed>> */
    public static function places(): array
    {
        $kingdom = 'Kingdom of Saudi Arabia';

        return [
            ['country' => $kingdom, 'name' => 'Riyadh', 'state' => 'Riyadh Province', 'lat' => 24.7136, 'lon' => 46.6753],
            ['country' => $kingdom, 'name' => 'Al Kharj', 'state' => 'Riyadh Province', 'lat' => 24.1483, 'lon' => 47.305],
            ['country' => $kingdom, 'name' => "Al Wad'Een", 'state' => 'Riyadh Province'],
            ['country' => $kingdom, 'name' => 'Jeddah', 'state' => 'Makkah Province', 'lat' => 21.4858, 'lon' => 39.1925],
            ['country' => $kingdom, 'name' => 'Khulais', 'state' => 'Makkah Province'],
            ['country' => 'Kuwait', 'name' => 'Hawally', 'state' => 'Hawalli Governorate', 'lat' => 29.3328, 'lon' => 48.0286],
        ];
    }

    /** The work is done and its answer never arrives, this many times. */
    public function loseAnswerOf(string $endpoint, int $times = 1): void
    {
        $this->lostAfter[$endpoint] = $times;
    }

    /** The request is lost on the way there, and from here that looks exactly the same. */
    public function dropBefore(string $endpoint, int $times = 1): void
    {
        $this->lostBefore[$endpoint] = $times;
    }

    /** @param array<string, mixed> $body */
    public function answerOnce(string $endpoint, array $body, int $status = 200): void
    {
        $this->scripted[$endpoint][] = [$body, $status];
    }

    public function refuseOnce(string $endpoint, string $code, string $message = 'Refused by the simulator', int $status = 400): void
    {
        $this->answerOnce($endpoint, ['success' => false, 'otoErrorCode' => $code, 'otoErrorMessage' => $message], $status);
    }

    /** For a part with endpoints of its own, for example the stock of a warehouse. The closure gets the account by reference, the body and what comes after the endpoint. */
    public function on(string $endpoint, Closure $answer): void
    {
        $this->extra[$endpoint] = $answer;
    }

    /** Every access token lapses now, as at the end of its hour. */
    public function expireTokens(): void
    {
        $this->tokens = array_map(static fn (array $token): array => ['until' => 0] + $token, $this->tokens);
    }

    public function callsTo(string $endpoint): int
    {
        return count(array_filter($this->calls, static fn (array $call): bool => $call['operation'] === $endpoint));
    }

    /** @return array<string, mixed>|null the body of the last request of this kind */
    public function lastTo(string $endpoint): ?array
    {
        $calls = array_values(array_filter($this->calls, static fn (array $call): bool => $call['operation'] === $endpoint));

        return $calls === [] ? null : end($calls)['body'];
    }

    /** @return array<string, mixed>|null the order as OTO holds it */
    public function order(string $refreshToken, string $orderId, string $base = self::TEST): ?array
    {
        return $this->accounts[$base . '|' . $refreshToken]['orders'][$orderId] ?? null;
    }

    public function credit(string $refreshToken, string $base = self::TEST): float
    {
        return $this->accounts[$base . '|' . $refreshToken]['credit'];
    }

    /** How many shipments OTO has made for this order, cancelled ones too: the figure that says whether anything was sent twice. */
    public function shipmentsOf(string $refreshToken, string $orderId, string $base = self::TEST): int
    {
        return count($this->order($refreshToken, $orderId, $base)['shipments'] ?? []);
    }

    /** The carrier answers what `createShipment` asked for. @return string the shipment's number */
    public function settle(string $refreshToken, string $orderId, string $base = self::TEST): string
    {
        $order = &$this->accounts[$base . '|' . $refreshToken]['orders'][$orderId];
        if (($order['asked'] ?? null) === null) {
            throw new RuntimeException("No shipment was asked for {$orderId}.");
        }

        return $this->makeShipment($this->accounts[$base . '|' . $refreshToken], $order);
    }

    /** The carrier refuses what was asked for, which OTO tells by a `shipmentError` and not in the answer. */
    public function carrierRefuses(string $refreshToken, string $orderId, string $base = self::TEST): void
    {
        $order = &$this->accounts[$base . '|' . $refreshToken]['orders'][$orderId];
        $order['asked'] = null;
        $order['status'] = 'assignedToWarehouse';
    }

    public function move(string $refreshToken, string $orderId, string $status, ?Carbon $at = null, string $base = self::TEST): void
    {
        $order = &$this->accounts[$base . '|' . $refreshToken]['orders'][$orderId];
        $this->note($order, $status, $at);
    }

    /**
     * The body OTO posts to the shop, signed as documented: Base64(HMAC-SHA256(secret, "orderId:status:timestamp")).
     *
     * @param array<string, mixed> $with fields laid over the body after it was signed, which is how a forged one is made
     * @return array<string, mixed>
     */
    public function notification(string $refreshToken, string $orderId, string $secret, ?string $status = null, ?Carbon $at = null, array $with = [], string $base = self::TEST): array
    {
        $order = $this->order($refreshToken, $orderId, $base) ?? throw new RuntimeException("No order {$orderId}.");
        $status ??= $order['status'];
        $timestamp = (string) ($at ?? Carbon::now())->getTimestampMs();
        $shipment = end($order['shipments']) ?: [];

        return $with + [
            'orderId' => $orderId,
            'otoId' => (string) $order['otoId'],
            'status' => $status,
            'dcStatus' => 'SIM',
            'trackingNumber' => $shipment['id'] ?? null,
            'dcTrackingNumber' => $shipment['dcTrackingNumber'] ?? null,
            'trackingUrl' => $shipment === [] ? null : 'https://tracking.example.test/' . $shipment['id'],
            'printAWBURL' => $shipment === [] ? null : $base . '/print/awb?enc=' . $shipment['id'],
            'deliveryCompany' => $shipment['company'] ?? null,
            'timestamp' => $timestamp,
            'signature' => self::signature($secret, $orderId, $status, $timestamp),
        ];
    }

    public static function signature(string $secret, string $orderId, string $status, string $timestamp): string
    {
        return base64_encode(hash_hmac('sha256', "{$orderId}:{$status}:{$timestamp}", $secret, true));
    }

    private function answer(Request $request, string $base): PromiseInterface
    {
        $path = explode('/', ltrim(substr((string) parse_url($request->url(), PHP_URL_PATH), strlen('/rest/v2')), '/'), 2);
        $endpoint = $path[0];
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $body = $request->method() === 'GET' ? $query : (array) json_decode($request->body(), true);

        $bearer = substr($request->header('Authorization')[0] ?? '', strlen('Bearer '));
        $token = $this->tokens[$bearer] ?? null;
        $name = $token !== null && $token['until'] > Carbon::now()->getTimestamp() && str_starts_with($token['account'], $base . '|') ? $token['account'] : null;
        $this->calls[] = ['operation' => $endpoint, 'method' => $request->method(), 'account' => $name, 'body' => $body];

        if (($this->lostBefore[$endpoint] ?? 0) > 0) {
            $this->lostBefore[$endpoint]--;
            throw self::silence();
        }
        if ($endpoint === 'health') {
            return Http::response('OK');
        }
        if ($endpoint === 'refreshToken') {
            return $this->issue($base, (string) ($body['refresh_token'] ?? ''));
        }
        if ($name === null) {
            return Http::response(['message' => 'Jwt is expired', 'code' => 401], 401);
        }
        $account = &$this->accounts[$name];
        if (self::PLANS[$account['plan']] < (self::NEEDS[$endpoint] ?? 1)) {
            return self::refusal('OTO1150', 'Your plan does not include this API');
        }
        if (($this->scripted[$endpoint] ?? []) !== []) {
            [$answer, $status] = array_shift($this->scripted[$endpoint]);

            return Http::response($answer, $status);
        }

        $answer = isset($this->extra[$endpoint])
            ? ($this->extra[$endpoint])($account, $body, $path[1] ?? '')
            : $this->serve($account, $endpoint, $request->method(), $body, rawurldecode($path[1] ?? ''));
        if (($this->lostAfter[$endpoint] ?? 0) > 0) {
            $this->lostAfter[$endpoint]--;
            throw self::silence();
        }

        return $answer instanceof PromiseInterface ? $answer : Http::response($answer);
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body @return array<string, mixed>|PromiseInterface */
    private function serve(array &$account, string $endpoint, string $method, array $body, string $below): array|PromiseInterface
    {
        return match ("{$method} {$endpoint}") {
            'GET accountInfo' => ['remainingCredit' => $account['credit'], 'remainingFreeShipments' => 0, 'mobileNumber' => $account['mobile'], 'accountType' => 'company',
                'CRDocStatus' => 'approved', 'name' => $account['name'], 'packageName' => $account['plan'], 'email' => 'shop@example.test', 'freelanceDocStatus' => null, 'success' => true],
            'POST createOrder' => $this->createOrder($account, $body),
            'POST updateOrder' => $this->updateOrder($account, $body),
            'POST cancelOrder' => $this->cancelOrder($account, $body),
            'POST createShipment' => $this->createShipment($account, $body),
            'POST cancelShipment' => $this->cancelShipment($account, $body),
            'GET print' => $this->label($account, $below, $body),
            'GET orderDetails' => $this->details($account, $body),
            'POST orderStatus' => $this->status($account, $body),
            'POST orderHistory' => $this->history($account, $body),
            'GET orders' => $this->orders($account, $body),
            'POST checkOTODeliveryFee' => $this->fees($account['options'], $body),
            'POST checkDeliveryFee' => $this->fees($account['own_options'], $body),
            'POST getDeliveryFee' => $this->find($account, $body) === null ? self::refusal('OTO1002', 'Order is not exist') : ['success' => true, 'deliveryCompany' => [...$account['options'], ...$account['own_options']]],
            'GET getDeliveryOptions' => ['success' => true, 'options' => array_map(static fn (array $option): array => ['name' => $option['deliveryOptionName'], 'deliveryOptionId' => $option['deliveryOptionId'],
                'integrationName' => $option['deliveryCompanyName'], 'dcName' => $option['deliveryOptionName']], $account['own_options'])],
            'POST getCities' => $this->cities($account, $body),
            'POST availableCities' => $this->availableCities($account, $body),
            'POST availableCitiesForPickup' => ['cities' => $account['pickup_cities'], 'success' => true],
            'POST checkCoverage' => $this->coverage($account, $body),
            'POST dcList' => ['data' => [['Name' => 'SMSA Express', 'code' => 'smsa'], ['Name' => 'Aramex', 'code' => 'aramex'], ['Name' => 'Deliver Now', 'code' => 'delivernow']], 'success' => true],
            'POST checkDCBranchList' => ['pickupPoints' => array_values(array_filter($account['branches'], static fn (array $branch): bool => $branch['country'] === ($body['countryCode'] ?? null)
                && (!isset($body['city']) || $branch['city'] === $body['city'])))],
            'POST availableTimeslots' => ['success' => true, 'availableSlots' => array_map(static fn (int $days): array => ['times' => ['9:30AM-11:30AM', '5:30PM-7:30PM'], 'day' => Carbon::now()->addDays($days)->format('d/m/Y')], [0, 1])],
            'GET getPickupLocationList' => $this->pickupLocations($account, $body),
            'GET getBrandList' => ['success' => true, 'clientStores' => $account['brands']],
            'POST createReturnShipment' => $this->createReturn($account, $body),
            'POST getReturnDetails' => $this->returnDetails($account, $body),
            'GET creditTransactions' => $this->creditTransactions($account, $body),
            'GET shipmentTransactions' => $this->shipmentTransactions($account, $body),
            'GET codTransactions' => ['upcomingTransfer' => null, 'currentBalance' => 0, 'amountWithdrawn' => 0, 'walletTransactions' => $account['cod_transactions'], 'page' => 1, 'pageSize' => 100,
                'totalPages' => 1, 'totalItems' => count($account['cod_transactions'])],
            default => Http::response(['message' => 'Not Found', 'code' => 404], 404),
        };
    }

    private function issue(string $base, string $refreshToken): PromiseInterface
    {
        $name = $base . '|' . $refreshToken;
        if (!isset($this->accounts[$name])) {
            return Http::response(['success' => false, 'message' => 'Invalid refresh token', 'code' => 401], 401);
        }
        $token = 'sim-access-' . count($this->calls) . '-' . md5($name);
        $seconds = $this->accounts[$name]['token_seconds'];
        $this->tokens[$token] = ['account' => $name, 'until' => Carbon::now()->getTimestamp() + (int) $seconds];

        return Http::response(['access_token' => $token, 'refresh_token' => $refreshToken, 'success' => true, 'token_type' => 'Bearer', 'expires_in' => $seconds]);
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function createOrder(array &$account, array $body): array|PromiseInterface
    {
        $id = (string) ($body['orderId'] ?? '');
        $refusal = match (true) {
            $id === '' => ['OTO1001', 'Invalid or missing order Id'],
            isset($account['orders'][$id]) => ['OTO1063', 'Order id already exists'],
            !isset($body['customer']['name'], $body['customer']['mobile'], $body['customer']['address'], $body['customer']['city'], $body['customer']['country'])
                && !isset($body['destinationLocationCode']) => ['OTO1029', 'Recipient name is missing or invalid'],
            !$this->knowsCity($account, (string) ($body['customer']['city'] ?? '')) && !isset($body['destinationLocationCode']) => ['OTO1022', 'City is missing or invalid'],
            !isset($body['amount'], $body['amount_due'], $body['currency']) => ['OTO1004', 'Amount is missing or invalid'],
            ($body['items'] ?? []) === [] && !isset($body['item_description']) => ['OTO1030', 'Items are missing'],
            isset($body['pickupLocationCode']) && !in_array($body['pickupLocationCode'], array_column($account['pickup_locations'], 'code'), true) => ['OTO1070', 'Pickup location code or name is missing, invalid or not unique'],
            isset($body['pickupLocationCode'], $body['senderInformation']) => ['OTO1070', 'pickupLocationCode can not be used together with senderInformation'],
            default => null,
        };
        if ($refusal !== null) {
            return self::refusal(...$refusal);
        }

        $otoId = ++$this->number;
        $order = ['orderId' => $id, 'otoId' => $otoId, 'body' => $body, 'status' => 'new', 'history' => [], 'shipments' => [], 'asked' => null, 'created' => Carbon::now()->format('Y-m-d H:i:s')];
        $this->note($order, 'new');
        $this->note($order, 'assignedToWarehouse');
        $account['orders'][$id] = $order;
        if (filter_var($body['createShipment'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $asked = $this->createShipment($account, ['orderId' => $id] + $body);
            if ($asked instanceof PromiseInterface) {
                return ['success' => true, 'otoId' => $otoId, 'warnings' => ['shipment was not created']];
            }
        }

        return ['success' => true, 'otoId' => $otoId];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function updateOrder(array &$account, array $body): array|PromiseInterface
    {
        $id = $this->find($account, $body);
        if ($id === null) {
            return self::refusal('OTO1002', 'Order is not exist');
        }
        if ($this->hasLiveShipment($account['orders'][$id])) {
            return self::refusal('OTO1103', 'Order status is not suitable for this operation');
        }
        $account['orders'][$id]['body'] = array_replace($account['orders'][$id]['body'], $body);

        return ['success' => true];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function cancelOrder(array &$account, array $body): array|PromiseInterface
    {
        $id = $this->find($account, $body);
        if ($id === null) {
            return self::refusal('OTO1002', 'Order is not exist');
        }
        if ($this->hasLiveShipment($account['orders'][$id]) && !filter_var($body['cancelShipment'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return self::refusal('OTO1103', 'Order status is not suitable for this operation');
        }
        $this->note($account['orders'][$id], 'canceled');

        return ['success' => true];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function createShipment(array &$account, array $body): array|PromiseInterface
    {
        $id = $this->find($account, $body);
        if ($id === null) {
            return self::refusal('OTO1002', 'Order is not exist');
        }
        $order = &$account['orders'][$id];
        $options = array_column([...$account['options'], ...$account['own_options']], null, 'deliveryOptionId');
        $chosen = isset($body['deliveryOptionId']) ? ($options[(int) $body['deliveryOptionId']] ?? null) : (reset($options) ?: null);
        if ($this->hasLiveShipment($order) || $order['asked'] !== null) {
            return self::refusal('OTO1011', 'Shipment already exists');
        }
        if ($chosen === null) {
            return self::refusal('OTO1168', 'No delivery option was found');
        }
        $isOwnContract = in_array($chosen['deliveryOptionId'], array_column($account['own_options'], 'deliveryOptionId'), true);
        if (!$isOwnContract && $account['credit'] < $chosen['price']) {
            return self::refusal('OTO1006', 'Your credit is not enough');
        }
        if (!$isOwnContract) {
            $account['credit'] -= $chosen['price'];
            $account['credit_transactions'][] = ['orderID' => $id, 'amount' => -$chosen['price'], 'chargingType' => 'charge', 'transactionType' => 'dcFee', 'shipmentType' => 'forward',
                'deliveryCompanyName' => $chosen['deliveryOptionName'], 'deliveryCompanySettingsId' => $chosen['deliveryOptionId'], 'remainingAmount' => $account['credit'], 'shipmentID' => null,
                'ID' => ++$this->number, 'otoOrderID' => $order['otoId'], 'orderPaymentType' => $order['body']['payment_method'] ?? 'paid', 'status' => 'completed', 'description' => 'Delivery fee',
                'transactionDate' => Carbon::now()->format('Y-m-d\TH:i:s')];
        }
        $order['asked'] = ['option' => $chosen, 'body' => $body, 'own' => $isOwnContract];

        return ['success' => true, 'message' => 'create shipment request is received.'];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $order */
    private function makeShipment(array &$account, array &$order): string
    {
        $number = 'SIM' . ++$this->number;
        $order['shipments'][] = ['id' => $number, 'dcTrackingNumber' => 'DC' . $this->number, 'company' => $order['asked']['option']['deliveryCompanyName'], 'option' => $order['asked']['option'],
            'weight' => $order['asked']['body']['packageWeight'] ?? $order['body']['packageWeight'] ?? 1, 'canceled' => false, 'own' => $order['asked']['own']];
        $order['asked'] = null;
        foreach ($account['credit_transactions'] as &$transaction) {
            if ($transaction['orderID'] === $order['orderId'] && $transaction['shipmentID'] === null) {
                $transaction['shipmentID'] = $number;
            }
        }
        unset($transaction);
        $this->note($order, 'searchingDriver');
        $this->note($order, 'shipmentCreated');

        return $number;
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function cancelShipment(array &$account, array $body): array|PromiseInterface
    {
        $id = $this->find($account, $body);
        $at = $id === null ? null : array_key_last($account['orders'][$id]['shipments']);
        if ($id === null || $at === null || $account['orders'][$id]['shipments'][$at]['canceled'] || (isset($body['shipmentId']) && $body['shipmentId'] !== $account['orders'][$id]['shipments'][$at]['id'])) {
            return self::refusal($id === null ? 'OTO1002' : 'OTO1113', $id === null ? 'Order is not exist' : 'Shipment does not exist');
        }
        $order = &$account['orders'][$id];
        if ($account['refuses_cancel'] || !in_array($order['status'], ['searchingDriver', 'shipmentCreated', 'goingToPickup', 'arrivedPickup', 'pickupAttemted'], true)) {
            return self::refusal('OTO1082', 'Order is not allowed for cancel shipment');
        }
        $order['shipments'][$at]['canceled'] = true;
        $this->note($order, 'shipmentCanceled');
        if (!$order['shipments'][$at]['own']) {
            $account['credit'] += $order['shipments'][$at]['option']['price'];
        }

        return ['success' => true];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $query */
    private function label(array &$account, string $orderId, array $query): array|PromiseInterface
    {
        $order = $account['orders'][$orderId] ?? null;
        if ($order === null) {
            return self::refusal('OTO1002', 'Order is not exist');
        }
        $shipment = $this->hasLiveShipment($order) ? end($order['shipments']) : null;
        if ($shipment === null) {
            return self::refusal('OTO1113', 'Shipment does not exist');
        }

        return ['printAWBURL' => $account['base'] . '/print/awb?enc=' . $shipment['id'], 'trackingNumber' => $shipment['id'], 'dcTrackingNumber' => $shipment['dcTrackingNumber'], 'deliveryCompany' => $shipment['company'], 'success' => true];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $query */
    private function details(array &$account, array $query): array|PromiseInterface
    {
        $id = $this->find($account, $query);
        if ($id === null) {
            return self::refusal('OTO1002', 'Order is not exist');
        }
        $order = $account['orders'][$id];
        $body = $order['body'];
        $shipment = end($order['shipments']) ?: null;

        return ['success' => true, 'orderId' => $id, 'id' => $order['otoId'], 'status' => $order['status'], 'amount' => $body['amount'], 'amountDue' => $body['amount_due'], 'currency' => $body['currency'],
            'paymentMethod' => $body['payment_method'] ?? 'paid', 'packageCount' => $body['packageCount'] ?? 1, 'packageWeight' => $shipment['weight'] ?? $body['packageWeight'] ?? 1, 'orderDate' => $order['created'],
            'pickupLocation' => $body['pickupLocationCode'] ?? null, 'customer' => $body['customer'] ?? [], 'items' => $body['items'] ?? [], 'statusHistory' => $order['history'], 'orderDocs' => []]
            + ($shipment === null ? [] : ['shipmentId' => $shipment['id'], 'dcName' => $shipment['option']['deliveryOptionName'], 'deliveryOptionId' => $shipment['option']['deliveryOptionId'],
                'trackingURL' => 'https://tracking.example.test/' . $shipment['id']]);
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function status(array &$account, array $body): array|PromiseInterface
    {
        $id = $this->find($account, $body);
        if ($id === null) {
            return self::refusal('OTO1002', 'Order is not exist');
        }
        $order = $account['orders'][$id];
        $shipment = end($order['shipments']) ?: null;
        $last = end($order['history']);

        return ['success' => true, 'date' => str_replace('T', ' ', $last['date']), 'orderId' => $id, 'otoId' => (string) $order['otoId'], 'status' => $order['status'], 'totalValue' => $order['body']['amount'],
            'customerName' => $order['body']['customer']['name'] ?? '', 'customerAddress' => $order['body']['customer']['address'] ?? '', 'shipmentId' => $shipment['id'] ?? '',
            'dcTrackingNumber' => $shipment['dcTrackingNumber'] ?? '', 'deliveryCompany' => $shipment['company'] ?? '', 'trackingUrl' => $shipment === null ? '' : 'https://tracking.example.test/' . $shipment['id'],
            'printAWBURL' => $shipment === null ? '' : $account['base'] . '/print/awb?enc=' . $shipment['id']];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function history(array &$account, array $body): array
    {
        $items = [];
        foreach ((array) ($body['orderIds'] ?? []) as $id) {
            $order = $account['orders'][(string) $id] ?? null;
            if ($order !== null) {
                $items[] = ['orderId' => $order['orderId'], 'otoId' => $order['otoId'], 'status' => $order['status'], 'history' => $order['history'], 'returnOrderIds' => $order['returns'] ?? [],
                    'amount_due' => $order['body']['amount_due'], 'currency' => $order['body']['currency'], 'payment_method' => $order['body']['payment_method'] ?? 'paid'];
            }
        }

        return ['success' => true, 'items' => $items];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $query */
    private function orders(array &$account, array $query): array
    {
        $perPage = min(100, max(1, (int) ($query['perPage'] ?? 100)));
        $page = max(1, (int) ($query['page'] ?? 1));
        $rows = array_map(static fn (array $order): array => ['id' => (string) $order['otoId'], 'orderId' => $order['orderId'], 'status' => $order['status'], 'currency' => $order['body']['currency'],
            'totalDue' => $order['body']['amount_due'], 'shipmentNumber' => (end($order['shipments']) ?: [])['id'] ?? ''], array_values($account['orders']));

        return ['success' => true, 'perPage' => $perPage, 'totalPage' => (int) ceil(count($rows) / $perPage), 'orders' => array_slice($rows, ($page - 1) * $perPage, $perPage)];
    }

    /** The greater of weight and volume is the caller's to send (documented); this prices what it is given. @param list<array<string, mixed>> $options @param array<string, mixed> $body */
    private function fees(array $options, array $body): array|PromiseInterface
    {
        if (!isset($body['originCity']) && !isset($body['pickupLocationCode']) || !isset($body['destinationCity'], $body['weight'])) {
            return self::refusal('OTO1022', 'City is missing or invalid');
        }
        $offered = [];
        foreach ($options as $option) {
            $takesCash = (float) ($body['totalDue'] ?? 0) <= (float) ($option['maxCODValue'] ?? 0) || (float) ($body['totalDue'] ?? 0) === 0.0;
            $goesThere = !isset($option['cities']) || in_array($body['destinationCity'], $option['cities'], true);
            if ($takesCash && $goesThere && (!isset($body['serviceType']) || $option['serviceType'] === $body['serviceType'])) {
                unset($option['cities']);
                $offered[] = ['price' => $option['price'] + max(0, (float) $body['weight'] - $option['maxFreeWeight']) * $option['extraWeightPerKg']] + $option;
            }
        }

        return ['traceId' => 'sim-trace', 'success' => true, 'deliveryCompany' => $offered];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function cities(array &$account, array $body): array|PromiseInterface
    {
        if (!isset($body['country'])) {
            return Http::response(['success' => false, 'errorMsg' => 'country is null'], 409);
        }
        $countries = ['SA' => 'Kingdom of Saudi Arabia', 'KW' => 'Kuwait', 'AE' => 'United Arab Emirates'];
        $perPage = min(500, max(1, (int) ($body['perPage'] ?? 100)));
        $rows = array_values(array_filter($account['cities'], static fn (array $city): bool => $city['country'] === ($countries[$body['country']] ?? $body['country'])
            && (!isset($body['state']) || $city['state'] === $body['state'])));

        return ['success' => true, 'getCities' => ['totalCount' => count($rows), 'perPage' => $perPage, 'Cities' => array_slice($rows, (max(1, (int) ($body['page'] ?? 1)) - 1) * $perPage, $perPage)]];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function availableCities(array &$account, array $body): array
    {
        $limit = max(1, (int) ($body['limit'] ?? 100));
        $page = max(1, (int) ($body['page'] ?? 1));
        $rows = [];
        foreach ($account['available_cities'] as $name => $arabic) {
            $rows[] = ['city' => $name, 'city_ar' => $arabic];
        }

        return ['success' => true, 'limit' => $limit, 'page' => $page, 'orders' => array_slice($rows, ($page - 1) * $limit, $limit)];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function coverage(array &$account, array $body): array|PromiseInterface
    {
        if (!isset($body['lat'], $body['lon'])) {
            return self::refusal('OTO1098', 'Lat and Lon is missing or invalid');
        }
        $served = isset($account['available_cities'][$body['city'] ?? '']);

        return ['branchCoverage' => $served, 'courierDelivery' => $served, 'success' => true, 'bulletDelivery' => false];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $query */
    private function pickupLocations(array &$account, array $query): array
    {
        $wanted = array_values(array_filter($account['pickup_locations'], static fn (array $place): bool => !isset($query['pickupLocationCode']) || $place['code'] === $query['pickupLocationCode']));
        $bare = static fn (array $place): array => array_diff_key($place, ['type' => true]);

        return ['success' => true,
            'warehouses' => array_map($bare, array_values(array_filter($wanted, static fn (array $place): bool => ($place['type'] ?? 'warehouse') === 'warehouse'))),
            'branches' => array_map($bare, array_values(array_filter($wanted, static fn (array $place): bool => ($place['type'] ?? 'warehouse') === 'branch')))];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function createReturn(array &$account, array $body): array|PromiseInterface
    {
        $id = $this->find($account, $body);
        if ($id === null) {
            return self::refusal('OTO1002', 'Order is not exist');
        }
        $order = &$account['orders'][$id];
        if ($order['status'] !== 'delivered') {
            return self::refusal('OTO1103', 'Order status is not suitable for this operation');
        }
        $sold = [];
        foreach ($order['body']['items'] as $item) {
            $sold[$item['sku']] = ($sold[$item['sku']] ?? 0) + (int) $item['quantity'];
        }
        $wanted = [];
        foreach ($body['items'] ?? $order['body']['items'] as $item) {
            $wanted[$item['sku']] = ($wanted[$item['sku']] ?? 0) + (int) $item['quantity'];
        }
        foreach ($wanted as $sku => $quantity) {
            $left = ($sold[$sku] ?? 0) - ($order['returned'][$sku] ?? 0);
            if (!isset($sold[$sku])) {
                return self::refusal('OTO1188', 'Item is not found');
            }
            if ($left <= 0) {
                return self::refusal('OTO1187', 'Item(s) have already been returned.');
            }
            if ($quantity > $left) {
                return self::refusal('OTO1179', 'Return quantity is more than ordered');
            }
        }
        foreach ($wanted as $sku => $quantity) {
            $order['returned'][$sku] = ($order['returned'][$sku] ?? 0) + $quantity;
        }
        $returnId = $id . '-R' . (count($order['returns'] ?? []) + 1);
        $order['returns'][] = $returnId;
        $approval = $body['approvalStatus'] ?? 'approved';
        $items = array_map(static fn (string|int $sku, int $quantity): array => ['sku' => (string) $sku, 'quantity' => $quantity], array_keys($wanted), $wanted);
        $return = ['orderId' => $returnId, 'otoId' => ++$this->number, 'body' => ['items' => $items, 'amount_due' => 0] + $order['body'], 'status' => 'new', 'history' => [], 'shipments' => [], 'asked' => null,
            'created' => Carbon::now()->format('Y-m-d H:i:s'), 'parent' => $id, 'approval' => $approval, 'location' => $body['pickupLocationCode'] ?? null];
        $this->note($return, $approval === 'rejected' ? 'canceledReturn' : ($approval === 'approved' ? 'returnProcessing' : 'new'));
        $account['orders'][$returnId] = $return;
        if ($approval === 'approved') {
            $options = array_column([...$account['options'], ...$account['own_options']], null, 'deliveryOptionId');
            $account['orders'][$returnId]['asked'] = ['option' => $options[(int) ($body['deliveryOptionId'] ?? 0)] ?? reset($options), 'body' => $body, 'own' => false];
        }

        return ['success' => true, 'returnOrderId' => $returnId, 'approvalStatus' => $approval, 'returnSource' => 'oto-rest-api', 'message' => 'A new return order is created for return shipment'];
    }

    /** UNDOCUMENTED: how several returns are laid out when only `parentOrderId` is sent; the page shows one. They are listed under `returns` here. */
    private function returnDetails(array &$account, array $body): array|PromiseInterface
    {
        $one = static fn (array $return): array => ['orderId' => $return['orderId'], 'returnLocationCode' => $return['location'], 'returnReason' => '', 'returnStatus' => $return['approval'],
            'approvalStatus' => $return['approval'], 'returnSource' => 'oto-rest-api', 'status' => $return['status'],
            'items' => array_map(static fn (array $item): array => ['sku' => $item['sku'], 'quantityOrdered' => $item['quantity']], $return['body']['items'])];
        if (isset($body['orderId'])) {
            $return = $account['orders'][(string) $body['orderId']] ?? null;

            return $return === null || !isset($return['parent']) ? self::refusal('OTO1002', 'Order is not exist') : $one($return);
        }
        $returns = array_values(array_filter($account['orders'], static fn (array $order): bool => ($order['parent'] ?? null) === ($body['parentOrderId'] ?? '')));

        return ['success' => true, 'returns' => array_map($one, $returns)];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $query */
    private function creditTransactions(array &$account, array $query): array|PromiseInterface
    {
        if (!isset($query['page'], $query['perPage'])) {
            return self::refusal('OTO1142', 'perPage and page parameters are required');
        }
        $rows = array_values(array_filter($account['credit_transactions'], static fn (array $row): bool => !isset($query['orderId']) || $row['orderID'] === $query['orderId']));

        return ['success' => true, 'transactions' => array_slice($rows, ((int) $query['page'] - 1) * (int) $query['perPage'], (int) $query['perPage'])];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $query */
    private function shipmentTransactions(array &$account, array $query): array
    {
        $rows = [];
        foreach ($account['orders'] as $order) {
            foreach ($order['shipments'] as $shipment) {
                if ((!isset($query['orderId']) || $query['orderId'] === $order['orderId']) && (!isset($query['shipmentNumber']) || $query['shipmentNumber'] === $shipment['id'])) {
                    $rows[] = ['shipmentNumber' => $shipment['id'], 'orderId' => $order['orderId'], 'shipmentCreationDate' => str_replace(' ', 'T', $order['created']), 'deliveryCompanyName' => $shipment['company'],
                        'dcConnectionName' => $shipment['option']['deliveryOptionName'], 'shipmentType' => isset($order['parent']) ? 'Return Shipment' : 'Forward Shipment', 'dcCharge' => $shipment['option']['price'],
                        'currency' => $account['currency'], 'originalWeight' => $shipment['weight'], 'dcUpdatedWeight' => $shipment['weight'], 'status' => $order['status'], 'dcInvoiceNumber' => null];
                }
            }
        }

        return ['success' => true, 'shipments' => $rows];
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $body */
    private function find(array $account, array $body): ?string
    {
        foreach ($account['orders'] as $id => $order) {
            if ((isset($body['orderId']) && (string) $body['orderId'] === (string) $id)
                || (!isset($body['orderId']) && isset($body['otoId']) && (string) $body['otoId'] === (string) $order['otoId'])
                || (!isset($body['orderId']) && !isset($body['otoId']) && isset($body['ref1']) && $body['ref1'] === ($order['body']['ref1'] ?? null))) {
                return (string) $id;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $account */
    private function knowsCity(array $account, string $name): bool
    {
        return in_array($name, array_column($account['cities'], 'name'), true);
    }

    /** @param array<string, mixed> $order */
    private function hasLiveShipment(array $order): bool
    {
        $last = end($order['shipments']);

        return $last !== false && !$last['canceled'];
    }

    /** @param array<string, mixed> $order */
    private function note(array &$order, string $status, ?Carbon $at = null): void
    {
        $shipment = end($order['shipments']) ?: null;
        $order['status'] = $status;
        $order['history'][] = ['date' => ($at ?? Carbon::now())->format('Y-m-d\TH:i:s'), 'id' => ++$this->number, 'status' => $status, 'description' => 'Simulated']
            + ($shipment === null ? [] : ['shipmentId' => $shipment['id'], 'deliveryCompany' => $shipment['company']]);
    }

    private static function refusal(string $code, string $message, int $status = 400): PromiseInterface
    {
        return Http::response(['success' => false, 'otoErrorCode' => $code, 'otoErrorMessage' => $message], $status);
    }

    private static function silence(): ConnectionException
    {
        return new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received');
    }
}
