<?php

namespace App\Services\Checkout;

use App\Models\Product;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\OrderDiscountShares;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Support\Carbon;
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
     * @return list<array{units: array<int, int>, percent: int, terms?: array<string, mixed>}> the largest discount first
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
     * @return array{units: array<int, int>, percent: int, terms?: array<string, mixed>}|null `terms` where the set says who pays for it on the shops' products
     */
    public function offerOf(array $settings, ?DiscountTerms $terms = null): ?array
    {
        $percent = self::percentOf($settings);
        if ($percent === 0) {
            return null;
        }

        $products = $this->productsOf($settings);

        return $products->count() < 2 ? null : [
            'units' => $products->mapWithKeys(static fn (Product $product): array => [(int) $product->id => self::unitsOf($product)])->all(),
            'percent' => $percent,
        ] + ($terms === null ? [] : ['terms' => $terms->toArray()]);
    }

    /**
     * Who pays for the set a section describes, or null for one that takes its discount off the platform's own products alone: every set made before the question
     * was asked, and every set while the answer cannot be recorded.
     *
     * @param array<string, mixed> $section
     */
    public static function termsOfASection(array $section): ?DiscountTerms
    {
        return OrderDiscountShares::areKept() ? DiscountTerms::ofSet(
            settings: $section['settings'] ?? [],
            starts: self::asADate($section['starts_at'] ?? null),
            ends: self::asADate($section['ends_at'] ?? null),
        ) : null;
    }

    /** @param array{terms?: array<string, mixed>} $offer */
    public static function termsOf(array $offer): ?DiscountTerms
    {
        return isset($offer['terms']) ? DiscountTerms::readBack($offer['terms']) : null;
    }

    private static function asADate(mixed $moment): ?string
    {
        return $moment === null ? null : Carbon::parse($moment)->toDateTimeString();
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
     * Whether the discount of a set is taken off this seller's product. Off the platform's own always. Off a seller's only where the set says who pays for that:
     * the price of a seller's product is the seller's earning, which is not given away before it is settled who makes up for it.
     */
    public static function isGivenOnProductsOf(?string $seller, ?DiscountTerms $terms = null): bool
    {
        return $seller === self::THE_SHOP_ITSELF || $terms !== null;
    }

    /** @return list<array{units: array<int, int>, percent: int, terms?: array<string, mixed>}> */
    private function shownTo(?int $customerId): array
    {
        return collect($this->themes->publishedSectionsOfType(type: 'bundle', customerId: $customerId))
            ->map(fn (array $section): ?array => $this->offerOf(settings: $section['settings'] ?? [], terms: self::termsOfASection($section)))
            ->filter()
            ->sortByDesc('percent')
            ->values()
            ->all();
    }

    /**
     * What was kept with a payment, whose keys come back from JSON as text.
     *
     * @return list<array{units: array<int, int>, percent: int, terms?: array<string, mixed>}>
     */
    private static function readFromAPayment(array $kept): array
    {
        return array_map(static fn (array $offer): array => [
            'units' => collect($offer['units'])->mapWithKeys(static fn (mixed $units, mixed $productId): array => [(int) $productId => (int) $units])->all(),
            'percent' => (int) $offer['percent'],
        ] + array_intersect_key($offer, ['terms' => true]), array_values($kept));
    }
}
