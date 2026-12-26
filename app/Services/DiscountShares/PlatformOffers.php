<?php

namespace App\Services\DiscountShares;

use App\Contracts\Repositories\DiscountAgreementRepositoryInterface;
use App\Models\Coupon;
use App\Models\DiscountAgreement;
use App\Models\Product;
use App\Models\Seller;
use App\Models\ThemeSection;
use App\Services\Checkout\BundleOffers;
use App\Services\Staff\StaffCountryScope;
use App\Services\Theme\SectionRegistry;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The platform's discounts that ask a shop to pay for them, on sale now or from a day to come: its coupons, and the sets of the published themes.
 *
 * A shop reads here what it is asked for and what it said; the platform reads what each shop said. What is not in this list asks nobody for anything.
 */
class PlatformOffers
{
    public function __construct(
        private readonly DiscountAgreements $agreements,
        private readonly DiscountAgreementRepositoryInterface $decisions,
        private readonly SectionRegistry $sections,
        private readonly StaffCountryScope $staff,
    ) {
    }

    /** @return Collection<int, PlatformOffer> those that wait for an answer first */
    public function askedOf(int $sellerId): Collection
    {
        if (!DiscountAgreements::areKept()) {
            return collect();
        }

        $products = $this->productsInTheSets();
        $coupons = $this->coupons()->filter(fn (Coupon $coupon): bool => in_array((int) $coupon->seller_id, [0, $sellerId], true))
            ->map(fn (Coupon $coupon): array => ['terms' => DiscountTerms::ofCoupon($coupon), 'coupon' => $coupon]);
        $sets = $this->sets()
            ->map(fn (DiscountTerms $terms): array => ['terms' => $terms, 'products' => $this->productsOf($terms, $products)->where('user_id', $sellerId)])
            ->filter(fn (array $set): bool => $set['products']->isNotEmpty());
        $standing = $this->agreements->standingOf(sellerId: $sellerId);
        $offers = $coupons->concat($sets);
        $said = $this->decisions->lastOnEachOfTheTerms($offers->map(fn (array $offer): string => $offer['terms']->hash())->values()->all(), $sellerId)->keyBy('terms_hash');

        return $offers
            ->map(fn (array $offer): PlatformOffer => $this->offerTo(
                terms: $offer['terms'], said: $said->get($offer['terms']->hash()), standing: $standing, products: $offer['products'] ?? collect(), coupon: $offer['coupon'] ?? null,
            ))
            ->sortBy(fn (PlatformOffer $offer): int => $offer->state === PlatformOffer::WAITING ? 0 : 1)
            ->values();
    }

    public function findAskedOf(int $sellerId, string $key): ?PlatformOffer
    {
        return $this->askedOf(sellerId: $sellerId)->first(fn (PlatformOffer $offer): bool => $offer->key() === $key);
    }

    /**
     * Every such offer with the answer of each shop it names, for the platform's own screen. An offer to all shops lists those that answered or agreed beforehand:
     * any other has said nothing, and the platform pays for it there.
     *
     * @return Collection<int, array{terms: DiscountTerms, coupon: Coupon|null, to_all_shops: bool, shops: Collection<int, array{seller: Seller, offer: PlatformOffer}>}>
     */
    public function withTheAnswersOfTheShops(): Collection
    {
        if (!DiscountAgreements::areKept()) {
            return collect();
        }

        $products = $this->productsInTheSets();
        $offers = $this->coupons()->map(fn (Coupon $coupon): array => [
            'terms' => DiscountTerms::ofCoupon($coupon), 'coupon' => $coupon, 'to_all_shops' => (int) $coupon->seller_id === 0,
            'asked' => collect([(int) $coupon->seller_id])->filter(), 'products' => collect(),
        ])->concat($this->sets()->map(fn (DiscountTerms $terms): array => [
            'terms' => $terms, 'coupon' => null, 'to_all_shops' => false,
            'asked' => $this->productsOf($terms, $products)->pluck('user_id')->unique()->values(), 'products' => $this->productsOf($terms, $products),
        ])->filter(fn (array $set): bool => $set['asked']->isNotEmpty()));

        $said = $this->decisions->lastOnEachOfTheTerms($offers->map(fn (array $offer): string => $offer['terms']->hash())->values()->all())->groupBy('terms_hash');
        $standing = $this->standing();
        $sellers = Seller::query()->with('shop')
            ->whereIn('id', $offers->pluck('asked')->flatten()->merge($said->flatten()->pluck('seller_id'))->merge($standing->keys())->unique())->get()->keyBy('id');

        return $offers->map(function (array $offer) use ($said, $standing, $sellers): array {
            $answers = ($said->get($offer['terms']->hash()) ?? collect())->keyBy('seller_id');
            $asked = $offer['to_all_shops'] ? $answers->keys()->merge($standing->keys())->unique() : $offer['asked'];

            return [
                'terms' => $offer['terms'],
                'coupon' => $offer['coupon'],
                'to_all_shops' => $offer['to_all_shops'],
                'shops' => $asked->filter(fn (int $id): bool => $sellers->has($id))->map(fn (int $id): array => [
                    'seller' => $sellers[$id],
                    'offer' => $this->offerTo(
                        terms: $offer['terms'], said: $answers->get($id), standing: $standing->get($id), products: $offer['products']->where('user_id', $id), coupon: $offer['coupon'],
                    ),
                ])->reject(fn (array $shop): bool => $offer['to_all_shops'] && $shop['offer']->state === PlatformOffer::WAITING)->values(),
            ];
        })->values();
    }

    /** Every answer of every shop, for whoever works with every market: an old answer does not say which one its set was sold in. */
    public function historyOfTheAnswers(int $perPage = 20): ?LengthAwarePaginator
    {
        return $this->staff->restricts() ? null : $this->decisions->historyOfAll(perPage: $perPage);
    }

    /** @return Collection<int, DiscountAgreement> what shops agreed to beforehand and is in force, by shop */
    public function standing(): Collection
    {
        return $this->decisions->shopsWithADecisionFrom(source: DiscountTerms::STANDING)
            ->filter(fn (int $sellerId): bool => $this->staff->coversEverySeller([$sellerId]))
            ->mapWithKeys(fn (int $sellerId): array => [$sellerId => $this->agreements->standingOf(sellerId: $sellerId)])
            ->filter();
    }

    /** @param Collection<int, Product> $products */
    private function offerTo(DiscountTerms $terms, ?DiscountAgreement $said, ?DiscountAgreement $standing, Collection $products, ?Coupon $coupon): PlatformOffer
    {
        $beforehand = $said === null && $standing !== null && DiscountAgreements::covers(standing: $standing, terms: $terms);

        return new PlatformOffer(
            terms: $terms,
            state: match (true) {
                $beforehand => PlatformOffer::AGREED_BEFOREHAND,
                $said === null => PlatformOffer::WAITING,
                $said->decision === DiscountAgreement::ACCEPTED => PlatformOffer::AGREED,
                default => PlatformOffer::REFUSED,
            },
            decision: $beforehand ? $standing : $said,
            products: $products->map(fn (Product $product): array => ['id' => (int) $product->id, 'name' => (string) $product->name])->values()->all(),
            coupon: $coupon,
        );
    }

    /** @return Collection<int, Coupon> */
    private function coupons(): Collection
    {
        return Coupon::query()->with('seller.shop')
            ->where(['added_by' => 'admin', 'status' => 1])
            ->whereNotNull('seller_id')
            ->whereIn('coupon_bearer', [DiscountTerms::BEARER_OF[DiscountTerms::SHOP], DiscountTerms::BEARER_OF[DiscountTerms::SHARED]])
            ->whereDate('expire_date', '>=', today())
            ->latest('id')->get()->toBase()
            ->filter(fn (Coupon $coupon): bool => DiscountTerms::ofCoupon($coupon)->asksTheShopToPay())->values();
    }

    /** @return Collection<int, DiscountTerms> one for each set of terms, however many pages show it */
    private function sets(): Collection
    {
        if (!Schema::hasTable('theme_sections')) {
            return collect();
        }

        return ThemeSection::query()->with('version')
            ->where(['type' => 'bundle', 'is_visible' => true])
            ->whereHas('version', fn (Builder $version) => $version->published()->whereHas('theme', fn (Builder $theme) => $theme->where('is_active', true)))
            ->get()->toBase()
            ->reject(fn (ThemeSection $section): bool => $section->ends_at?->isPast() ?? false)
            ->filter(fn (ThemeSection $section): bool => $this->staff->coversEveryTheme([$section->version->theme_id]))
            ->map(fn (ThemeSection $section): ?DiscountTerms => BundleOffers::termsOfASection([
                'settings' => $this->sections->normalizeSettings($section->type, $section->settings ?? []),
                'starts_at' => $section->starts_at, 'ends_at' => $section->ends_at,
            ]))
            ->filter(fn (?DiscountTerms $terms): bool => $terms !== null && $terms->asksTheShopToPay() && $terms->percentOff > 0)
            ->unique(fn (DiscountTerms $terms): string => $terms->hash())
            ->values();
    }

    /** @return Collection<int, Product> the shops' goods in the sets */
    private function productsInTheSets(): Collection
    {
        $ids = $this->sets()->flatMap(fn (DiscountTerms $terms): array => $terms->details['product_ids'])->unique();

        return $ids->isEmpty() ? collect() : Product::query()->whereIn('id', $ids)->where('added_by', 'seller')->get(['id', 'name', 'user_id'])->toBase();
    }

    /**
     * @param Collection<int, Product> $products
     * @return Collection<int, Product>
     */
    private function productsOf(DiscountTerms $terms, Collection $products): Collection
    {
        return $products->whereIn('id', $terms->details['product_ids']);
    }
}
