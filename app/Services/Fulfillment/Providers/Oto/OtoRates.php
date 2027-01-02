<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\OtoQuote;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the carriers behind OTO ask for one parcel.
 *
 * Three questions of OTO look alike and are not (docs.tryoto.com/api-reference, fees, read 2027-01-01): `checkOTODeliveryFee` prices OTO's own
 * contracts, `checkDeliveryFee` the shop's contracts with carriers, and `getDeliveryFee` an order that already stands at OTO. Here the first two are
 * asked before there is an order, and each offer keeps whose contract it is.
 *
 * OTO names no time for which a price holds. The shop keeps one for its own number of minutes, in the scope of one order, and without a word about the
 * customer; a changed address, basket or origin is another question.
 */
class OtoRates
{
    private const DEFAULT_MINUTES = 30;
    /** What OTO's support names first for volume weight; a carrier may use another, so it is a setting of the account. */
    private const DEFAULT_DIVISOR = 5000;

    public function __construct(private readonly OtoClient $client)
    {
    }

    /**
     * @param array{origin_city: string|null, origin_country: string, pickup_code: string|null, destination_city: string, destination_country: string, weight_kg: float, length_cm: float|null, width_cm: float|null, height_cm: float|null, boxes: int, cash: float, currency: string} $parcel
     */
    public function quote(ProviderConfig $account, array $parcel, ?int $orderId, bool $anew = false): ?OtoQuote
    {
        $question = $this->question($account, $parcel);
        $key = hash('sha256', json_encode([$orderId, $question], JSON_THROW_ON_ERROR));
        $kept = OtoQuote::where('oto_account_id', $account->accountId)->where('asked_for', $key)->first();
        if (!$anew && $kept?->valid_until->isFuture()) {
            return $kept;
        }

        $offers = $this->ask($account, $question);

        return $offers === null ? null : OtoQuote::updateOrCreate(['oto_account_id' => $account->accountId, 'asked_for' => $key], [
            'order_id' => $orderId,
            'offers' => $offers->map(static fn (OtoOffer $offer): array => $offer->toArray())->all(),
            'valid_until' => $this->validFrom($account),
        ]);
    }

    /** @return Collection<int, OtoOffer> */
    public static function offersOf(OtoQuote $quote): Collection
    {
        return collect($quote->offers)->map(OtoOffer::fromArray(...))->values();
    }

    /** The greater of what a parcel weighs and what its size weighs, which is what OTO asks to be sent. */
    public static function weightToPrice(ProviderConfig $account, float $weightKg, ?float $length, ?float $width, ?float $height): float
    {
        $divisor = max(1, $account->int('volume_divisor', self::DEFAULT_DIVISOR));

        return round(max($weightKg, (float) $length * (float) $width * (float) $height / $divisor), 3);
    }

    public function validFrom(ProviderConfig $account): Carbon
    {
        return now()->addMinutes(max(1, $account->int('price_minutes', self::DEFAULT_MINUTES)));
    }

    public function forgetOld(): void
    {
        OtoQuote::where('valid_until', '<', now()->subDays(2))->limit(1000)->delete();
    }

    /** @param array<string, mixed> $parcel @return array<string, mixed> in the words of OTO */
    private function question(ProviderConfig $account, array $parcel): array
    {
        $crosses = $parcel['origin_country'] !== $parcel['destination_country'];

        return array_filter([
            'originCity' => $parcel['origin_city'],
            'pickupLocationCode' => $parcel['pickup_code'],
            'destinationCity' => $parcel['destination_city'],
            'originCountry' => $crosses ? $parcel['origin_country'] : null,
            'destinationCountry' => $crosses ? $parcel['destination_country'] : null,
            'weight' => self::weightToPrice($account, $parcel['weight_kg'], $parcel['length_cm'], $parcel['width_cm'], $parcel['height_cm']),
            'length' => $parcel['length_cm'],
            'width' => $parcel['width_cm'],
            'height' => $parcel['height_cm'],
            'packageCount' => $parcel['boxes'],
            'totalDue' => $parcel['cash'],
            'currency' => $parcel['currency'],
            'includeEstimatedDates' => true,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** @param array<string, mixed> $question @return Collection<int, OtoOffer>|null null where neither question was answered */
    private function ask(ProviderConfig $account, array $question): ?Collection
    {
        $contracts = array_intersect($account->list('contracts') ?: [OtoOffer::OF_OTO, OtoOffer::OWN], [OtoOffer::OF_OTO, OtoOffer::OWN]);
        $offers = collect();
        $answered = false;
        foreach ($contracts as $contract) {
            // `checkOTODeliveryFee` is described with a city to start from, `checkDeliveryFee` with a city or a pick-up place.
            $asked = $contract === OtoOffer::OF_OTO ? array_diff_key($question, ['pickupLocationCode' => true]) : $question;
            $answer = $this->client->ask($account->account(), $contract === OtoOffer::OF_OTO ? OtoOperation::FeesOfOto : OtoOperation::FeesOfOwnContracts, $asked);
            if ($answer->ok()) {
                $answered = true;
                $offers = $offers->concat(array_filter(array_map(static fn (array $row): ?OtoOffer => OtoOffer::read($row, $contract), $answer->rows('deliveryCompany'))));
            }
        }

        return $answered ? $offers->values() : null;
    }
}
