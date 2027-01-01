<?php

namespace Tests\Support\Fulfillment;

use App\Services\Fulfillment\Support\SoapBody;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Aramex as its published contracts describe it (ws.aramex.net/ShippingAPI.V2, `?singleWsdl`, read 2027-01-01), standing in for the real one: nobody here has
 * an account there, and nothing these tests do leaves the machine.
 *
 * The names of the operations and the fields are from the contracts. What they leave open is settled here in the way that is hardest on us, and is
 * UNDOCUMENTED, so that what passes here is not taken for what was seen at Aramex:
 *
 *  - a shipment asked for twice under one number is refused the second time, and one asked for without a number is made every time;
 *  - a shipment nobody has touched yet shows no step of tracking, and its number is among those that do not exist;
 *  - every code of an error or of a step is made up and says so;
 *  - an answer can be lost after the work was done (`loseAnswerOf`) or before it arrived (`dropBefore`): from outside the two look the same.
 */
final class AramexSimulator
{
    public const LIVE = 'https://ws.aramex.net/ShippingAPI.V2';
    public const TEST = 'https://sandbox.simulated.aramex.net/ShippingAPI.V2';

    public const SECRETS = ['user_name' => 'sim-user@example.test', 'password' => 'sim-password', 'account_pin' => 'sim-pin'];

    private const SPACE = 'http://ws.aramex.net/ShippingAPI/v1/';

    private const ANSWERS = [
        'FetchStates' => 'StatesFetchingResponse', 'FetchCities' => 'CitiesFetchingResponse', 'IsAddressServiced' => 'AddressServiceabilityResponse', 'CalculateRate' => 'RateCalculatorResponse',
        'TrackShipments' => 'ShipmentTrackingResponse', 'HasShipmentBeenDelivered' => 'ShipmentTrackingDeliveryResponse', 'TrackPickup' => 'PickupTrackingResponse',
        'ReserveShipmentNumberRange' => 'ReserveRangeResponse', 'CreateShipments' => 'ShipmentCreationResponse', 'PrintLabel' => 'LabelPrintingResponse',
        'CreatePickup' => 'PickupCreationResponse', 'CancelPickup' => 'PickupCancelationResponse',
    ];

    /** @var list<array{operation: string, account: string, url: string, body: array<string, mixed>, xml: string}> every request that arrived */
    public array $calls = [];

    /** @var array<string, array<string, mixed>> by account number */
    private array $accounts = [];

    /** @var array<string, int> */
    private array $lostAfter = [];

    /** @var array<string, int> */
    private array $lostBefore = [];

    /** @var array<string, int> */
    private array $refused = [];

    /** What the shop writes in its account. The words only an agreement gives are the simulator's own, and no word of Aramex. @return array<string, mixed> */
    public static function settings(string $country, string $number): array
    {
        return [
            'account_number' => $number, 'account_entity' => 'CAI', 'account_country_code' => $country, 'dispatch_enabled' => true, 'auto_dispatch' => true, 'dry_run' => false,
            'product_group' => 'SIM-DOM', 'product_type' => 'SIM-DAY', 'return_product_type' => 'SIM-BACK', 'payment_type' => 'SIM-P', 'weight_unit' => 'SIM-KG', 'length_unit' => 'SIM-CM',
            'volume_unit' => 'SIM-CM3', 'cash_service_code' => 'SIM-CASH', 'label_report_id' => 1, 'label_report_type' => 'SIM-URL', 'pickup_package_type' => 'SIM-BOX', 'volumetric_divisor' => 5000,
            'roads' => ["{$country}:{$country}"], 'cod_supported' => true, 'cod_verified' => true,
            'status_map' => ['SIM-GOES' => 'in_transit', 'SIM-DOOR' => 'out_for_delivery', 'SIM-DONE' => 'delivered', 'SIM-BACK' => 'returned'],
            'pickup_places' => [
                ['code' => 'MAIN', 'is_used' => true, 'contact' => 'Store', 'company' => 'Shop', 'phone' => '01000000000', 'line1' => 'Industrial zone 4', 'city' => 'Cairo', 'country' => $country],
                ['code' => 'HALL', 'is_used' => true, 'packed_by_another' => true, 'contact' => 'Hall', 'phone' => '01000000001', 'line1' => 'Hall 2', 'city' => 'Cairo', 'country' => $country],
            ],
        ];
    }

    public static function start(): self
    {
        $simulator = new self();
        Http::fake(['*.aramex.net/*' => static fn (Request $request): PromiseInterface => $simulator->answer($request)]);

        return $simulator;
    }

    /** Every account counts from the same first number, as two accounts of a real courier may. @param array<string, mixed> $facts */
    public function account(string $number, array $facts = []): void
    {
        $this->accounts[$number] = $facts + [
            'pin' => 'sim-pin', 'next' => 44000000001, 'shipments' => [], 'pickups' => [], 'price' => 85.5, 'currency' => 'EGP', 'charged' => '2.5',
            'states' => [['Code' => 'C', 'Name' => 'Cairo'], ['Code' => 'GZ', 'Name' => 'Giza']],
            'cities' => ['C' => ['Cairo', 'El Salam'], 'GZ' => ['Giza', 'El Salam']],
            'serviced' => true, 'number_given' => false,
        ];
    }

    /** @param array<string, mixed> $facts */
    public function change(string $number, array $facts): void
    {
        $this->accounts[$number] = array_replace($this->accounts[$number], $facts);
    }

    /** As where another shop on the same account made a shipment under this number. */
    public function takenByAnother(string $account, string $waybill, string $reference): void
    {
        $this->accounts[$account]['shipments'][$waybill] = ['asked' => ['Reference1' => $reference], 'steps' => []];
    }

    public function loseAnswerOf(string $operation, int $times = 1): void
    {
        $this->lostAfter[$operation] = $times;
    }

    public function dropBefore(string $operation, int $times = 1): void
    {
        $this->lostBefore[$operation] = $times;
    }

    public function refuseOnce(string $operation): void
    {
        $this->refused[$operation] = 1;
    }

    public function callsTo(string $operation): int
    {
        return count(array_filter($this->calls, static fn (array $call): bool => $call['operation'] === $operation));
    }

    /** @return array<string, mixed>|null */
    public function lastTo(string $operation): ?array
    {
        return collect($this->calls)->where('operation', $operation)->last()['body'] ?? null;
    }

    /** How many shipments stand there: the figure that says whether anything was sent twice. @return array<string, array<string, mixed>> */
    public function shipments(string $account): array
    {
        return $this->accounts[$account]['shipments'];
    }

    /** @param string $code made up: the contracts list none */
    public function step(string $account, string $waybill, string $code, string $at, string $text = 'Simulated step'): void
    {
        $this->accounts[$account]['shipments'][$waybill]['steps'][] = ['UpdateCode' => $code, 'UpdateDescription' => $text, 'UpdateDateTime' => $at];
    }

    private function answer(Request $request): PromiseInterface
    {
        $operation = (string) preg_replace('/^"?.*\/|"$/', '', $request->header('SOAPAction')[0] ?? '');
        $read = SoapBody::read($request->body());
        $body = (array) reset($read);
        $number = (string) data_get($body, 'ClientInfo.AccountNumber');
        $this->calls[] = ['operation' => $operation, 'account' => $number, 'url' => $request->url(), 'body' => $body, 'xml' => $request->body()];

        if ($this->used($this->lostBefore, $operation)) {
            throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received');
        }
        $account = $this->accounts[$number] ?? null;
        if ($account === null || data_get($body, 'ClientInfo.AccountPin') !== $account['pin']) {
            return $this->said($operation, ['HasErrors' => true], 'SIM-ACCOUNT');
        }
        if ($this->used($this->refused, $operation)) {
            return $this->said($operation, ['HasErrors' => true], 'SIM-REFUSED');
        }

        $fields = match ($operation) {
            'FetchStates' => ['States' => ['State' => $account['states']]],
            'FetchCities' => ['Cities' => ['string' => $account['cities'][$body['State'] ?? ''] ?? []]],
            'IsAddressServiced' => ['IsServiced' => $account['serviced']],
            'CalculateRate' => $this->rate($account),
            'ReserveShipmentNumberRange' => $this->reserve($number, $account),
            'CreateShipments' => $this->create($number, $account, (array) data_get($body, 'Shipments.Shipment')),
            'TrackShipments' => $this->track($account, (string) data_get($body, 'Shipments.string')),
            'HasShipmentBeenDelivered' => ['IsDelivered' => false],
            'PrintLabel' => $this->label($account, (string) $body['ShipmentNumber']),
            'CreatePickup' => $this->pickup($number, $account, (array) $body['Pickup']),
            'CancelPickup' => $this->callOff($number, (string) $body['PickupGUID']),
            'TrackPickup' => $this->trackPickup($account, (string) $body['Reference']),
            default => throw new RuntimeException("The contracts of Aramex have no operation '{$operation}'."),
        };
        if ($this->used($this->lostAfter, $operation)) {
            throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received');
        }

        return $fields === null ? $this->said($operation, ['HasErrors' => true], 'SIM-UNKNOWN') : $this->said($operation, ['HasErrors' => false] + $fields);
    }

    private function rate(array $account): ?array
    {
        return $account['price'] === null ? null : [
            'TotalAmount' => ['CurrencyCode' => $account['currency'], 'Value' => $account['price']],
            'RateDetails' => ['Amount' => $account['price'] - 10.5, 'OtherAmount1' => 0, 'OtherAmount2' => 0, 'OtherAmount3' => 0, 'OtherAmount4' => 0, 'OtherAmount5' => 0, 'TotalAmountBeforeTax' => $account['price'] - 10.5, 'TaxAmount' => 10.5],
        ];
    }

    private function reserve(string $number, array $account): array
    {
        $this->accounts[$number]['next']++;

        return ['FromWaybill' => (string) $account['next'], 'ToWaybill' => (string) $account['next']];
    }

    private function create(string $number, array $account, array $asked): ?array
    {
        $waybill = (string) ($asked['Number'] ?? '');
        if (isset($account['shipments'][$waybill])) {
            return null;
        }
        if ($waybill === '') {
            $waybill = (string) $this->accounts[$number]['next']++;
        }
        $this->accounts[$number]['shipments'][$waybill] = ['asked' => $asked, 'steps' => []];

        return ['Shipments' => ['ProcessedShipment' => [
            'ID' => $waybill, 'Reference1' => $asked['Reference1'], 'Reference2' => $asked['Reference2'], 'Reference3' => null, 'ForeignHAWB' => null, 'HasErrors' => false, 'Notifications' => '',
            'ShipmentLabel' => null, 'ShipmentDetails' => ['ChargeableWeight' => ['Unit' => 'SIM', 'Value' => $account['charged']]],
        ]]];
    }

    private function track(array $account, string $waybill): array
    {
        $shipment = $account['shipments'][$waybill] ?? null;
        if ($shipment === null || $shipment['steps'] === []) {
            return ['TrackingResults' => '', 'NonExistingWaybills' => ['string' => $waybill]];
        }

        return ['TrackingResults' => ['KeyValueOfstringArrayOfTrackingResultmFAkxlpY' => ['Key' => $waybill, 'Value' => ['TrackingResult' => array_map(static fn (array $step): array => ['WaybillNumber' => $waybill] + $step + [
            'UpdateLocation' => 'Simulated place', 'Comments' => '', 'ProblemCode' => '', 'GrossWeight' => '1', 'ChargeableWeight' => $account['charged'], 'WeightUnit' => 'SIM', 'UpdateTimeZone' => '',
            'ShipmentReference1' => $shipment['asked']['Reference1'],
        ], $shipment['steps'])]]], 'NonExistingWaybills' => ''];
    }

    private function label(array $account, string $waybill): ?array
    {
        return isset($account['shipments'][$waybill]) ? ['ShipmentNumber' => $waybill, 'ShipmentLabel' => ['LabelURL' => "https://ws.aramex.net/simulated/{$waybill}.pdf", 'LabelFileContents' => null]] : null;
    }

    private function pickup(string $number, array $account, array $asked): array
    {
        $id = 'SIMP' . (count($account['pickups']) + 1);
        $this->accounts[$number]['pickups'][$asked['Reference1']] = ['ID' => $id, 'GUID' => "sim-guid-{$id}", 'state' => 'asked', 'asked' => $asked];

        return ['ProcessedPickup' => ['ID' => $id, 'GUID' => "sim-guid-{$id}", 'Reference1' => $asked['Reference1'], 'Reference2' => null, 'ProcessedShipments' => null]];
    }

    private function callOff(string $number, string $guid): ?array
    {
        foreach ($this->accounts[$number]['pickups'] as $reference => $pickup) {
            if ($pickup['GUID'] === $guid) {
                $this->accounts[$number]['pickups'][$reference]['state'] = 'called_off';

                return ['Message' => 'Simulated'];
            }
        }

        return null;
    }

    private function trackPickup(array $account, string $reference): ?array
    {
        $pickup = $account['pickups'][$reference] ?? collect($account['pickups'])->firstWhere('ID', $reference);

        return $pickup === null ? null : ['Entity' => 'CAI', 'Reference' => $reference, 'LastStatus' => 'SIM-P', 'LastStatusDescription' => 'Simulated'];
    }

    /** @param array<string, mixed> $fields */
    private function said(string $operation, array $fields, ?string $error = null): PromiseInterface
    {
        $notices = $error === null ? '' : ['Notification' => ['Code' => $error, 'Message' => 'Refused by the simulator']];
        $xml = SoapBody::write(self::ANSWERS[$operation], self::SPACE, ['Notifications' => $notices] + $fields, ['string' => 'http://schemas.microsoft.com/2003/10/Serialization/Arrays']);

        return Http::response($xml, 200, ['Content-Type' => 'text/xml; charset=utf-8']);
    }

    /** @param array<string, int> $counted */
    private function used(array &$counted, string $operation): bool
    {
        if (($counted[$operation] ?? 0) < 1) {
            return false;
        }
        $counted[$operation]--;

        return true;
    }
}
