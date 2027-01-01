<?php

namespace App\Services\ProductCards;

use App\Models\BusinessSetting;
use App\Models\ProductCardOffer;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Which offer of a card stands first. What can be bought now always comes before what cannot; after that the three things below count, in the order the
 * administration gave them. Nobody can pay for a place, so there is nothing here to be paid for.
 */
final readonly class OrderOfOffers
{
    public const SETTING = 'product_card_order';
    public const PRICE = 'price';
    public const RATING = 'rating';
    public const AGE = 'age';
    public const ALL = [self::PRICE, self::RATING, self::AGE];

    public function __construct(private AuditLogger $audit)
    {
    }

    /** @return list<string> what counts after "can be bought now", the weightiest first */
    public function rule(): array
    {
        $kept = getWebConfig(name: self::SETTING);
        $kept = array_values(array_intersect(is_array($kept) ? $kept : [], self::ALL));

        return [...$kept, ...array_values(array_diff(self::ALL, $kept))];
    }

    /** @param list<string> $rule */
    public function change(array $rule): void
    {
        $before = $this->rule();
        DB::transaction(function () use ($before, $rule): void {
            BusinessSetting::query()->updateOrCreate(['type' => self::SETTING], ['value' => json_encode(array_values($rule))]);
            $this->audit->recordOrFail(action: 'product_card.order_changed', before: ['order' => $before], after: ['order' => $rule]);
        });
        clearWebConfigCacheKeys();
    }

    /** Below nought where the first stands before the second. */
    public function compare(ProductCardOffer $one, ProductCardOffer $other): int
    {
        foreach ($this->rule() as $what) {
            $difference = $this->differenceIn(what: $what, one: $one, other: $other);
            if ($difference !== 0) {
                return $difference;
            }
        }

        return $one->product_id <=> $other->product_id;
    }

    /** The first thing of the rule in which the two differ. */
    public function whatDecides(ProductCardOffer $one, ProductCardOffer $other): string
    {
        foreach ($this->rule() as $what) {
            if ($this->differenceIn(what: $what, one: $one, other: $other) !== 0) {
                return $what;
            }
        }

        return self::AGE;
    }

    private function differenceIn(string $what, ProductCardOffer $one, ProductCardOffer $other): int
    {
        return match ($what) {
            self::PRICE => round($one->price + $one->delivery, 4) <=> round($other->price + $other->delivery, 4),
            self::RATING => round($other->rating, 2) <=> round($one->rating, 2),
            self::AGE => $one->product_id <=> $other->product_id,
        };
    }
}
