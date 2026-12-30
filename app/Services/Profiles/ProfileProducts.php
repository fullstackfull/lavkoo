<?php

namespace App\Services\Profiles;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use Illuminate\Database\Eloquent\Builder;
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

    /** @return Collection<int, ProfileCollection> the lists of a profile that hold something to buy now */
    public function collectionsOf(PublicProfile $profile): Collection
    {
        $most = $this->settings->get('content.products_max', profile: $profile);

        return $profile->collections()->where('is_shown', true)
            ->with(['products' => static fn ($products) => $products->active()->with(['clearanceSale' => static fn ($sale) => $sale->active()])->withCount('reviews')->withAvg('reviews', 'rating')])
            ->get()
            ->each(static fn (ProfileCollection $list) => $list->setRelation('products', $list->products->take($most)))
            ->filter(static fn (ProfileCollection $list): bool => $list->products->isNotEmpty())
            ->values();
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

    /** @return Collection<int, PublicProfile> who recommends a product, each with what they say (`says`) */
    public function whoChose(Product $product): Collection
    {
        $lines = static fn (Builder $lists) => $lists->where('is_shown', true)->whereHas('products', static fn (Builder $goods) => $goods->whereKey($product->id));

        return PublicProfile::query()->shown()->with(['type', 'shop'])->whereHas('collections', $lines)
            ->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')->limit(self::NAMED_BESIDE_A_PRODUCT * 4)->get()
            ->filter(fn (PublicProfile $profile): bool => $this->settings->get('content.chosen_by', profile: $profile))
            ->take(self::NAMED_BESIDE_A_PRODUCT)
            ->each(static fn (PublicProfile $profile) => $profile->setAttribute('says', DB::table('profile_collection_products as line')
                ->join('profile_collections as list', 'list.id', '=', 'line.collection_id')
                ->where(['list.profile_id' => $profile->id, 'list.is_shown' => true, 'line.product_id' => $product->id])->whereNotNull('line.says')->value('line.says')))
            ->values();
    }
}
