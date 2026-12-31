<?php

namespace App\Services\Checkout;

use App\Models\Cart;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Wholesale\WholesalePrices;
use App\Utils\CartManager;
use Illuminate\Support\Collection;

/**
 * What a set takes off the lines of a basket that holds it.
 *
 * The saving is spread over the lines and added to the discount each line already carries, because that is the one figure the basket, the
 * coupon, the tax, the free delivery, the payment, the order and the refund all start from. A set is counted once for every time the ticked lines
 * hold all of it, a unit belongs to one set only, and the set that takes most off is counted first. A line at the price of a wholesale group
 * fills a set and is not lowered by it.
 */
final class BundleDiscount
{
    public function __construct(private readonly BundleOffers $offers, private readonly WholesalePrices $wholesale)
    {
    }

    /**
     * Adds the saving of a set to the lines given, which may be one shop's part of the basket: whether the set is complete is always asked of
     * the shopper's whole basket.
     *
     * @param Collection<int, Cart> $lines lines whose `discount` is that of the product alone
     * @return Collection<int, Cart> the same lines
     */
    public function addTo(Collection $lines): Collection
    {
        $anyLine = $lines->first();
        if ($anyLine === null) {
            return $lines;
        }

        $savings = $this->savingsOf(shopperId: (int) $anyLine->customer_id, isGuest: (bool) $anyLine->is_guest);
        foreach ($lines as $line) {
            $line->savingsOfItsSets = $savings[$line->id] ?? [];
            $line->bundleDiscount = (float) array_sum(array_column($line->savingsOfItsSets, 'discount'));
            if ($line->bundleDiscount > 0) {
                $line->discount += $line->bundleDiscount / $line->quantity;
            }
            $line->discount = self::aUnitsShareOfWholeCoins(line: $line);
        }

        return $lines;
    }

    /** The unit's discount whose sum over the line is whole coins, which is what the order takes off: every screen and app multiplies it by the units. */
    private static function aUnitsShareOfWholeCoins(Cart $line): float
    {
        $units = (int) $line->quantity;

        return $units > 0 ? WholeCoins::of(amount: $line->discount * $units) / $units : (float) $line->discount;
    }

    /** @param list<int|string> $cartGroupIds */
    public function takenOffTheTickedLinesOf(array $cartGroupIds): float
    {
        return (float) $this->addTo(lines: Cart::whereIn('cart_group_id', $cartGroupIds)->where('is_checked', 1)->get())
            ->sum(static fn (Cart $line): float => $line->bundleDiscount);
    }

    /** @return array<int, list<array{discount: float, terms: DiscountTerms|null}>> what each set takes off each line, by the id of the line */
    private function savingsOf(int $shopperId, bool $isGuest): array
    {
        $offers = $this->offers->onSaleTo(customerId: $isGuest ? null : $shopperId);

        return $offers === [] ? [] : $this->spread(offers: $offers, lines: $this->tickedLinesOf(shopperId: $shopperId, isGuest: $isGuest));
    }

    /** @return Collection<int, Cart> */
    private function tickedLinesOf(int $shopperId, bool $isGuest): Collection
    {
        return Cart::ownedBy(shopperId: $shopperId, byAGuest: $isGuest)
            ->where('is_checked', 1)
            ->where('quantity', '>', 0)
            ->whereHas('product', static fn ($query) => $query->active())
            ->with(['product' => static fn ($query) => $query->active()->with(['clearanceSale' => static fn ($sale) => $sale->active()])])
            ->orderBy('id')
            ->get();
    }

    /**
     * @param list<array{units: array<int, int>, percent: int, terms?: array<string, mixed>}> $offers
     * @param Collection<int, Cart> $lines
     * @return array<int, list<array{discount: float, terms: DiscountTerms|null}>>
     */
    private function spread(array $offers, Collection $lines): array
    {
        $unitsLeft = $lines->pluck('quantity', 'id')->all();
        $linesOfProduct = $lines->groupBy('product_id');
        $savings = [];

        foreach ($offers as $offer) {
            $sets = $this->completeSets(offer: $offer, linesOfProduct: $linesOfProduct, unitsLeft: $unitsLeft);
            if ($sets === 0) {
                continue;
            }

            $terms = BundleOffers::termsOf($offer);
            foreach ($offer['units'] as $productId => $unitsInASet) {
                $unitsToTake = $sets * $unitsInASet;
                foreach ($linesOfProduct->get($productId) as $line) {
                    $taken = min($unitsLeft[$line->id], $unitsToTake);
                    $unitsLeft[$line->id] -= $taken;
                    $unitsToTake -= $taken;
                    $saved = BundleOffers::isGivenOnProductsOf(seller: $line->seller_is, terms: $terms) && $this->wholesale->ofALine(line: $line) === null
                        ? WholeCoins::of(amount: $taken * $this->priceOfAUnit($line) * $offer['percent'] / 100)
                        : 0.0;
                    if ($saved > 0) {
                        $savings[$line->id][] = ['discount' => $saved, 'terms' => $terms];
                    }
                }
            }
        }

        return $savings;
    }

    /**
     * @param array{units: array<int, int>, percent: int} $offer
     * @param Collection<int, Collection<int, Cart>> $linesOfProduct
     * @param array<int, int> $unitsLeft
     */
    private function completeSets(array $offer, Collection $linesOfProduct, array $unitsLeft): int
    {
        return (int) collect($offer['units'])->map(
            static fn (int $unitsInASet, int $productId): int => intdiv(
                $linesOfProduct->get($productId, collect())->sum(static fn (Cart $line): int => $unitsLeft[$line->id]),
                $unitsInASet,
            ),
        )->min();
    }

    /** The price of the line after the product's own discount, which is the price the set is shown at before its own. */
    private function priceOfAUnit(Cart $line): float
    {
        return max(0.0, (float) $line->price - CartManager::discountOfTheProduct(line: $line));
    }
}
