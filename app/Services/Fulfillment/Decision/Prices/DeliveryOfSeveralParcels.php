<?php

namespace App\Services\Fulfillment\Decision\Prices;

use App\Enums\Fulfillment\DeliveryShare;
use App\Services\Fulfillment\Decision\ChoicesOfTheMarkets;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Parcels\GoodsLine;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/**
 * Shares the one delivery price a customer paid among the parcels the goods leave in, by what the owner chose for the market. It only says how much of it
 * belongs to which parcel: what the customer pays is never changed.
 */
final readonly class DeliveryOfSeveralParcels
{
    public const SETTING = 'delivery_of_several_parcels';

    public function __construct(private ChoicesOfTheMarkets $choices)
    {
    }

    public function of(?string $market): DeliveryShare
    {
        return DeliveryShare::tryFrom((string) ($this->choices->of(self::SETTING, $market)['choice'] ?? '')) ?? DeliveryShare::NotDecided;
    }

    /** @throws NotAllowed where the market is not there */
    public function write(string $market, DeliveryShare $choice): void
    {
        $this->choices->write(self::SETTING, $market, ['choice' => $choice->value], action: 'shipping.delivery_of_several_parcels_chosen');
    }

    /**
     * The parts add up to the amount in the smallest coin of its currency; a coin that is left goes to the part that was cut down the most.
     *
     * @param array<string, Collection<int, GoodsLine>> $parcels the lines of each, the first parcel first
     * @return array<string, string>|null by the same keys; null where nothing is chosen, a weight is missing or the goods have no value
     */
    public function share(DeliveryShare $by, float $amount, int $decimals, array $parcels): ?array
    {
        $weights = match ($by) {
            DeliveryShare::NotDecided => [],
            DeliveryShare::ByValue => array_map(static fn (Collection $lines): float => max(0.0, (float) $lines->sum('stored')), $parcels),
            DeliveryShare::ByWeight => array_map(self::grams(...), $parcels),
            DeliveryShare::ByParcels => array_map(static fn (): int => 1, $parcels),
            DeliveryShare::OnTheFirst => [array_key_first($parcels) => 1] + array_map(static fn (): int => 0, $parcels),
        };
        if (in_array(null, $weights, true) || array_sum($weights) <= 0) {
            return null;
        }
        $whole = Money::of($amount);

        return array_map(static fn (Money $part): string => (string) $part->toFloat(), $whole->acrossParts(exactParts: $whole->allocate($weights), scale: $decimals));
    }

    /** @param Collection<int, GoodsLine> $lines @return int|null null where the weight of one product is written nowhere */
    private static function grams(Collection $lines): ?int
    {
        return $lines->contains(static fn (GoodsLine $line): bool => $line->weightGrams() === null) ? null : $lines->sum(static fn (GoodsLine $line): int => $line->weightGrams() * $line->quantity);
    }
}
