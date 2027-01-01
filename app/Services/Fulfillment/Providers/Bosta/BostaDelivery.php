<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\EntrustedErrand;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Entrusted\CompanyAnswer;
use App\Services\Fulfillment\Providers\Entrusted\CompanyDesk;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedAddress;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedPlanner;
use App\Services\Fulfillment\Providers\Entrusted\ParcelFacts;
use App\Services\Fulfillment\Providers\Entrusted\PrintsLabels;
use App\Services\Fulfillment\Providers\Entrusted\RunsErrands;
use App\Services\Fulfillment\Providers\Entrusted\Sighting;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/**
 * Bosta as a courier: it comes to a place of the shop and brings the parcel to the customer (docs.bosta.co/api, version 2.0.0, read 2027-01-01).
 * The number everything is asked by is its tracking number, so that is the one kept as `remote_id`.
 */
class BostaDelivery implements CompanyDesk, PrintsLabels, RunsErrands
{
    public const SIZES = ['SMALL', 'MEDIUM', 'LARGE', 'Light Bulky', 'Heavy Bulky'];

    private const DELIVER = 10;
    private const COLLECT_CASH = 15;
    private const TAKE_BACK = 25;
    private const EXCHANGE = 30;

    private const BULKY = ['Light Bulky', 'Heavy Bulky'];
    private const DESCRIPTION_LENGTH = 250;

    public function __construct(private readonly BostaClient $client)
    {
    }

    public function refusal(ProviderFulfillment $shipment, EntrustedParcel $parcel, Order $order, ProviderConfig $account): ?string
    {
        return match (true) {
            $parcel->leaves_from === null => 'entrusted_pickup_place_is_missing',
            $parcel->size_word !== null && !in_array($parcel->size_word, self::SIZES, true) => 'entrusted_size_is_not_known',
            // Bosta takes `allowToOpenPackage` only with pictures of the goods, and what pictures it takes is not written down.
            $parcel->may_be_opened === true => 'bosta_opening_needs_pictures',
            (float) $shipment->cod_amount > (float) config('fulfillment.providers.bosta.most_cash') => 'entrusted_cash_is_over_the_limit',
            default => null,
        };
    }

    public function wishesOf(ProviderConfig $account): array
    {
        // Opening is not offered: Bosta takes it only with pictures of the goods.
        return [EntrustedPlanner::SIZE, EntrustedPlanner::NOTE];
    }

    public function bodyOf(ProviderFulfillment $shipment, EntrustedParcel $parcel, Order $order, ProviderConfig $account): array
    {
        return EntrustedAddress::filled([
            'type' => self::DELIVER,
            'specs' => self::specs($parcel->size_word, $parcel->units),
            'goodsInfo' => ['amount' => (float) $shipment->items_total],
            'notes' => $parcel->courier_note,
            'dropOffAddress' => self::address($order, $parcel, $account),
            'allowToOpenPackage' => $parcel->may_be_opened,
            'businessLocationId' => $parcel->leaves_from,
            'receiver' => self::person($order, $account),
        ]) + ['cod' => (float) $shipment->cod_amount] + self::sign($parcel->our_number, $account);
    }

    public function book(ProviderFulfillment $shipment, array $body, ProviderConfig $account): CompanyAnswer
    {
        return $this->client->ask($account, BostaOperation::CreateDelivery, $body, fulfillmentId: $shipment->id);
    }

    public function bookedAs(CompanyAnswer $answer): ?ParcelFacts
    {
        $number = $answer->text('data.trackingNumber');

        return $number === null ? null : self::factsOf((array) $answer->get('data'));
    }

    /** The code of this refusal is not documented, so it is known by its words; what it costs to be wrong is one question more. */
    public function saysItIsThereAlready(CompanyAnswer $answer): bool
    {
        return $answer->kind === CompanyAnswer::REFUSED && preg_match('/business ?reference.*(unique|exist|duplicat|already)|duplicat.*reference/i', (string) $answer->message) === 1;
    }

    public function knowsOurNumber(): bool
    {
        return false;
    }

    public function look(EntrustedParcel $parcel, ProviderConfig $account): Sighting
    {
        return $this->seek($parcel->remote_id, $parcel->our_number, $account, $parcel->provider_fulfillment_id);
    }

    public function cannotCancel(EntrustedParcel $parcel): ?string
    {
        return $parcel->remote_id === null ? 'entrusted_waits_for_the_company' : null;
    }

    public function cancel(EntrustedParcel $parcel, ProviderConfig $account): CompanyAnswer
    {
        return $this->client->ask($account, BostaOperation::TerminateDelivery, about: ['number' => (string) $parcel->remote_id], fulfillmentId: $parcel->provider_fulfillment_id);
    }

    public function statusOf(string $word): ?FulfillmentStatus
    {
        return BostaStates::ofADelivery($word);
    }

    public function cannotPrint(EntrustedParcel $parcel): ?string
    {
        return match (true) {
            $parcel->remote_id === null => 'entrusted_waits_for_the_company',
            $parcel->fulfillment?->status->isTerminal() === true => 'entrusted_no_label_after_the_end',
            default => null,
        };
    }

    public function label(EntrustedParcel $parcel, ProviderConfig $account): ?string
    {
        $answer = $this->client->ask($account, BostaOperation::Labels, [
            'trackingNumbers' => (string) $parcel->remote_id,
            'requestedAwbType' => $account->string('label_size') === 'A6' ? 'A6' : 'A4',
            'lang' => $account->string('label_language') === 'en' ? 'en' : 'ar',
        ], fulfillmentId: $parcel->provider_fulfillment_id);
        $written = $answer->get('data');
        $document = $answer->ok() && is_string($written) ? base64_decode($written, true) : false;

        return is_string($document) && str_starts_with($document, '%PDF') ? $document : null;
    }

    public function errands(): array
    {
        return [StepOfAParcel::BringBack, StepOfAParcel::Exchange, StepOfAParcel::CollectCash];
    }

    public function reasons(StepOfAParcel $kind): array
    {
        return [];
    }

    public function cannotRun(StepOfAParcel $kind, EntrustedParcel $parcel): ?string
    {
        return $parcel->leaves_from === null ? 'entrusted_pickup_place_is_missing' : null;
    }

    public function run(EntrustedErrand $errand, EntrustedParcel $parcel, Order $order, ProviderConfig $account): CompanyAnswer
    {
        $door = self::address($order, $parcel, $account);
        $goods = self::specs($parcel->size_word, $errand->goods());
        $body = match ($errand->kind()) {
            StepOfAParcel::BringBack => ['type' => self::TAKE_BACK, 'pickupAddress' => $door, 'returnSpecs' => $goods],
            StepOfAParcel::Exchange => ['type' => self::EXCHANGE, 'dropOffAddress' => $door, 'returnSpecs' => $goods, 'specs' => self::specs($parcel->size_word, $errand->goods())],
            StepOfAParcel::CollectCash => ['type' => self::COLLECT_CASH, 'pickupAddress' => $door],
        };

        return $this->client->ask($account, BostaOperation::CreateDelivery, $body + [
            'cod' => $errand->step->cash, 'businessLocationId' => $parcel->leaves_from, 'receiver' => self::person($order, $account),
        ] + self::sign($errand->our_number, $account));
    }

    public function ranAs(CompanyAnswer $answer): ParcelFacts
    {
        return self::factsOf((array) $answer->get('data', []));
    }

    public function lookForErrand(EntrustedErrand $errand, ProviderConfig $account): Sighting
    {
        return $this->seek($errand->remote_id, $errand->our_number, $account, null);
    }

    public function statusOfErrand(EntrustedErrand $errand, string $word): ?FulfillmentStatus
    {
        return BostaStates::ofAnErrand($errand->kind(), $word);
    }

    /**
     * By Bosta's number where it is known, else by ours. The search is documented with an example that holds one delivery and not with the shape of none or
     * of many, so only one delivery that carries our own number is believed, and only an empty answer says that there is none.
     */
    private function seek(?string $theirs, string $ours, ProviderConfig $account, ?int $fulfillmentId): Sighting
    {
        if ($theirs !== null) {
            $answer = $this->client->ask($account, BostaOperation::ViewDelivery, about: ['number' => $theirs], fulfillmentId: $fulfillmentId);
            $facts = self::factsOf((array) $answer->get('data', []));

            return $answer->ok() && $facts->remoteId === $theirs ? Sighting::found($facts) : Sighting::unknown($answer->message);
        }

        $answer = $this->client->ask($account, BostaOperation::FindDeliveries, ['businessReference' => $ours], fulfillmentId: $fulfillmentId);
        if (!$answer->ok() || !array_key_exists('data', $answer->data)) {
            return Sighting::unknown($answer->message);
        }
        $listed = $answer->data['data'];
        $listed = is_array($listed) && is_array($listed['deliveries'] ?? null) ? $listed['deliveries'] : $listed;
        if ($listed === null || $listed === []) {
            return Sighting::absent();
        }
        $rows = is_array($listed) ? (isset($listed['trackingNumber']) ? [$listed] : array_filter($listed, is_array(...))) : [];
        $ofOurs = array_values(array_filter($rows, static fn (array $row): bool => CompanyAnswer::word($row['businessReference'] ?? null) === $ours && isset($row['trackingNumber'])));

        return count($ofOurs) === 1 ? Sighting::found(self::factsOf($ofOurs[0])) : Sighting::unknown(null);
    }

    /** @param array<string, mixed> $row */
    private static function factsOf(array $row): ParcelFacts
    {
        $fee = data_get($row, 'shipmentFees');

        return new ParcelFacts(
            remoteId: CompanyAnswer::word($row['trackingNumber'] ?? null),
            trackingNumber: CompanyAnswer::word($row['trackingNumber'] ?? null),
            carrierName: EntrustedCompanies::identity('bosta')->label(),
            word: BostaStates::wordOf($row),
            fee: is_numeric($fee) ? (float) $fee : null,
            ourNumber: CompanyAnswer::word($row['businessReference'] ?? null),
        );
    }

    /** @return array<string, mixed> */
    private static function sign(string $number, ProviderConfig $account): array
    {
        $key = $account->secret(EntrustedCompanies::WEBHOOK_KEY);

        return ['businessReference' => $number, 'uniqueBusinessReference' => $number] + ($key === null ? [] : [
            'webhookUrl' => route('fulfillment.webhooks.entrusted', ['account' => $account->string('public_key')]),
            'webhookCustomHeaders' => ['Authorization' => $key],
        ]);
    }

    /** @return array<string, mixed> */
    private static function specs(?string $size, Collection $units): array
    {
        return EntrustedAddress::filled([
            'size' => $size,
            'packageType' => in_array($size, self::BULKY, true) ? $size : 'Parcel',
            'packageDetails' => [
                'itemsCount' => (int) $units->sum('quantity'),
                'description' => mb_substr($units->map(static fn (object $unit): string => $unit->sku . ' x' . $unit->quantity)->implode(', '), 0, self::DESCRIPTION_LENGTH),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private static function address(Order $order, EntrustedParcel $parcel, ProviderConfig $account): array
    {
        $door = EntrustedAddress::of($order, $account->country);

        return EntrustedAddress::filled($parcel->place_fields + [
            'firstLine' => $door->line, 'buildingNumber' => $door->building, 'floor' => $door->floor, 'apartment' => $door->apartment,
        ]);
    }

    /** @return array<string, string> */
    private static function person(Order $order, ProviderConfig $account): array
    {
        $door = EntrustedAddress::of($order, $account->country);

        return EntrustedAddress::filled(['firstName' => $door->firstName, 'lastName' => $door->lastName, 'phone' => $door->mobile]);
    }
}
