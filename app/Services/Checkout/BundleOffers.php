<?php

namespace App\Services\Checkout;

use App\Models\Product;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Support\Collection;

/**
 * The sets that are on sale: which products, how many units of each, and how many per cent the set takes off.
 *
 * A set is a section of the theme, so what is on sale is what the website shows this shopper now: the published version, inside its dates, for
 * their market and their audience. Nothing here reads the request, because a shopper names products and quantities and never a price.
 *
 * A payment is settled in a request that may come from a gateway, later than the price was agreed. It is therefore settled on the sets that
 * were on sale when it STARTED, which are kept with it, and on no other: a set that ended or changed in between moves neither figure.
 */
final class BundleOffers
{
    public const KEPT_WITH_A_PAYMENT_AS = 'bundle_offers';

    /** The seller of the shop's own products, as a cart line and a product name it. */
    private const THE_SHOP_ITSELF = 'admin';

    private const MOST_PER_CENT = 90;

    private const REMEMBERED_AS = 'checkout.bundle_offers.';

    public function __construct(
        private readonly StorefrontThemeRenderer $themes,
        private readonly SectionDataResolver $sections,
    ) {
    }

    /**
     * @param int|null $customerId the registered customer whose basket it is, null for a guest
     * @return list<array{units: array<int, int>, percent: int}> the largest discount first
     */
    public function onSaleTo(?int $customerId): array
    {
        $settlement = PaymentSettlementScope::current();
        if ($settlement !== null) {
            return self::readFromAPayment(kept: $settlement->bundleOffers);
        }

        $attributes = request()->attributes;
        $key = self::REMEMBERED_AS . ($customerId ?? 'guest');
        if (!$attributes->has($key)) {
            $attributes->set($key, $this->shownTo(customerId: $customerId));
        }

        return $attributes->get($key);
    }

    /**
     * The set a section describes, or null where it is no offer: no discount, or fewer than two products on sale.
     *
     * @param array<string, mixed> $settings
     * @return array{units: array<int, int>, percent: int}|null
     */
    public function offerOf(array $settings): ?array
    {
        $percent = self::percentOf($settings);
        if ($percent === 0) {
            return null;
        }

        $products = $this->productsOf($settings);

        return $products->count() < 2 ? null : [
            'units' => $products->mapWithKeys(static fn (Product $product): array => [(int) $product->id => self::unitsOf($product)])->all(),
            'percent' => $percent,
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @return Collection<int, Product> the products of the set that can be bought today, in the order they were picked
     */
    public function productsOf(array $settings): Collection
    {
        return $this->sections->pickedProducts($settings['product_ids'] ?? null, SectionDataResolver::BUNDLE_LIMIT);
    }

    /** @param array<string, mixed> $settings */
    public static function percentOf(array $settings): int
    {
        return max(0, min(self::MOST_PER_CENT, (int) ($settings['discount'] ?? 0)));
    }

    /** One set holds the fewest units of a product the shop sells, which is what the button of the set puts in the basket. */
    public static function unitsOf(Product $product): int
    {
        return max(1, (int) $product->minimum_order_qty);
    }

    /**
     * Whether the discount of a set is taken off this seller's product. Only off the shop's own: a set is made by the shop, and the price of a
     * seller's product is the seller's earning, which nobody asked the seller to give away.
     */
    public static function isGivenOnProductsOf(?string $seller): bool
    {
        return $seller === self::THE_SHOP_ITSELF;
    }

    /** @return list<array{units: array<int, int>, percent: int}> */
    private function shownTo(?int $customerId): array
    {
        return collect($this->themes->publishedSectionsOfType(type: 'bundle', customerId: $customerId))
            ->map(fn (array $section): ?array => $this->offerOf($section['settings'] ?? []))
            ->filter()
            ->sortByDesc('percent')
            ->values()
            ->all();
    }

    /**
     * What was kept with a payment, whose keys come back from JSON as text.
     *
     * @return list<array{units: array<int, int>, percent: int}>
     */
    private static function readFromAPayment(array $kept): array
    {
        return array_map(static fn (array $offer): array => [
            'units' => collect($offer['units'])->mapWithKeys(static fn (mixed $units, mixed $productId): array => [(int) $productId => (int) $units])->all(),
            'percent' => (int) $offer['percent'],
        ], array_values($kept));
    }
}
