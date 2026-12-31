<?php

namespace App\Services\Profiles;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What profiles recommend, read through the products that are on sale here: a product that is stopped, hidden or of another market is on no page of theirs. */
class ProfileProducts
{
    /** How many people a product names. */
    private const NAMED_BESIDE_A_PRODUCT = 3;

    public function __construct(private readonly ProfileSettings $settings)
    {
    }

    /**
     * @param Collection<int, ProfileCollection>|null $written lists nobody else sees yet, for a look at them
     * @return Collection<int, ProfileCollection> the lists of a profile that hold something to buy now
     */
    public function collectionsOf(PublicProfile $profile, ?Collection $written = null): Collection
    {
        $most = $this->settings->get('content.products_max', profile: $profile);

        return ($written?->where('is_shown', true) ?? $profile->collections()->where('is_shown', true)->with(['translations', 'products' => self::onSale(...)])->get())
            ->each(static fn (ProfileCollection $list) => $list->setRelation('products', $list->products->take($most)))
            ->filter(static fn (ProfileCollection $list): bool => $list->products->isNotEmpty())
            ->values();
    }

    /** Goods that can be bought here now, with what their card shows. */
    public static function onSale(Builder|Relation $products): Builder|Relation
    {
        return $products->active()->with(['clearanceSale' => static fn ($sale) => $sale->active()])->withCount('reviews')->withAvg('reviews', 'rating');
    }

    /**
     * How many products stand behind each profile: the ones a shop sells, or the ones a person picked.
     *
     * @param Collection<int, PublicProfile> $profiles
     * @return array<int, int> id of the profile => number
     */
    public function countsOf(Collection $profiles): array
    {
        $sellers = $profiles->whereNotNull('seller_id')->whereNotNull('shop_id')->pluck('seller_id');
        $sold = $sellers->isEmpty() ? collect() : Product::query()->active()->where('added_by', 'seller')->whereIn('user_id', $sellers)
            ->toBase()->select('user_id')->selectRaw('count(*) as goods')->groupBy('user_id')->pluck('goods', 'user_id');

        $others = $profiles->whereNull('shop_id')->pluck('id');
        $picked = $others->isEmpty() ? collect() : DB::table('profile_collection_products as line')->join('profile_collections as list', 'list.id', '=', 'line.collection_id')
            ->where('list.is_shown', true)->whereIn('list.profile_id', $others)->whereIn('line.product_id', Product::query()->active()->select('products.id'))
            ->select('list.profile_id')->selectRaw('count(distinct line.product_id) as goods')->groupBy('list.profile_id')->pluck('goods', 'list.profile_id');

        return $profiles->mapWithKeys(static fn (PublicProfile $profile): array => [
            $profile->id => (int) ($profile->shop_id === null ? $picked->get($profile->id, 0) : $sold->get($profile->seller_id, 0)),
        ])->all();
    }

    /**
     * The pictures of the first products behind each profile.
     *
     * @param Collection<int, PublicProfile> $profiles
     * @return array<int, list<string>> id of the profile => pictures
     */
    public function facesOf(Collection $profiles, int $most = 3): array
    {
        return $profiles->mapWithKeys(fn (PublicProfile $profile): array => [
            $profile->id => ($profile->shop_id === null
                ? $this->collectionsOf($profile)->flatMap->products->unique('id')
                : Product::query()->active()->where(['added_by' => 'seller', 'user_id' => $profile->seller_id])->latest('id')->limit($most)->get())
                ->take($most)->map(static fn (Product $product): string => getStorageImages(path: $product->thumbnail_full_url, type: 'product'))->values()->all(),
        ])->all();
    }

    /**
     * How many people follow the shop behind each profile, a person once. Nobody follows a person of this shop yet.
     *
     * @param Collection<int, PublicProfile> $profiles
     * @return array<int, int> id of the profile => number
     */
    public function followersOf(Collection $profiles): array
    {
        $asked = $profiles->filter(fn (PublicProfile $profile): bool => $profile->shop_id !== null && $this->settings->get('directory.followers', profile: $profile));
        $counts = $asked->isEmpty() ? collect() : DB::table('shop_followers')->whereIn('shop_id', $asked->pluck('shop_id'))
            ->select('shop_id')->selectRaw('count(distinct user_id) as people')->groupBy('shop_id')->pluck('people', 'shop_id');

        return $asked->mapWithKeys(static fn (PublicProfile $profile): array => [$profile->id => (int) $counts->get($profile->shop_id, 0)])->all();
    }

    /** @return Collection<int, PublicProfile> who recommends a product, each with what they say (`says`) */
    public function whoChose(Product $product, string $surface = 'web'): Collection
    {
        $lines = static fn (Builder $lists) => $lists->where('is_shown', true)->whereHas('products', static fn (Builder $goods) => $goods->whereKey($product->id));

        return PublicProfile::query()->shown($surface)->with(['type', 'shop', 'translations'])->whereHas('collections', $lines)
            ->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')->limit(self::NAMED_BESIDE_A_PRODUCT * 4)->get()
            ->filter(fn (PublicProfile $profile): bool => $this->settings->get('content.chosen_by', profile: $profile))
            ->take(self::NAMED_BESIDE_A_PRODUCT)
            ->each(static fn (PublicProfile $profile) => $profile->setAttribute('says', DB::table('profile_collection_products as line')
                ->join('profile_collections as list', 'list.id', '=', 'line.collection_id')
                ->where(['list.profile_id' => $profile->id, 'list.is_shown' => true, 'line.product_id' => $product->id])->whereNotNull('line.says')->value('line.says')))
            ->values();
    }
}
