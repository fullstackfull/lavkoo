<?php

namespace App\Services\Profiles;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Models\Translation;
use App\Utils\ProductManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The page of somebody as a small shop of its own. It holds no goods, no prices and no basket: it shows the products of the shop that are on sale here now, each at an
 * address of its own inside the small shop, and what is bought goes the one way of the shop.
 */
class ProfileStorefront
{
    /** What the page behind the address of a profile is called. */
    public const WORD = 'shop';

    private const PER_PAGE = 24;

    private const BESIDE_A_PRODUCT = 8;

    public function __construct(private readonly ProfileSettings $settings, private readonly ProfileAddresses $addresses)
    {
    }

    /** Where the shop has small shops at all, whoever looks at a draft of a profile sees its own before it opens. */
    public function isOpen(PublicProfile $profile): bool
    {
        return $this->settings->get('system.storefronts') && ($this->settings->isPreviewing($profile) || $this->settings->get('storefront.open', profile: $profile));
    }

    public function address(PublicProfile $profile, ?Product $product = null): string
    {
        return url($this->addresses->path($profile) . '/' . self::WORD . ($product === null ? '' : '/' . rawurlencode($product->slug)));
    }

    /**
     * What the head and the ways of the small shop are drawn from.
     *
     * @param array<string, mixed> $page what the page of the profile is drawn from
     * @return array<string, mixed>
     */
    public function frame(array $page, string $search = ''): array
    {
        $home = $this->address($page['profile']);

        return [
            'profile' => $page['profile'],
            'card' => $page['card'],
            'home' => $home,
            'lists' => $page['lists']->map(static fn (ProfileCollection $list): array => ['name' => $list->heading(), 'url' => "$home#list-$list->id"])->all(),
            'about' => $page['about'] ? "$home#lk-person-about" : null,
            'search' => $search,
        ];
    }

    /** @return LengthAwarePaginator<int, Product> what this profile shows and is on sale here now: the goods of its lists, and those of the shop behind it */
    public function goods(PublicProfile $profile, string $search = ''): LengthAwarePaginator
    {
        $found = $this->of($profile)->when($search !== '', static fn (Builder $goods) => self::called($goods, $search))->latest('id')->paginate(self::PER_PAGE)->withQueryString();

        return $found->setCollection($this->inside($profile, $found->getCollection()));
    }

    /** @return Collection<int, Product> the same goods without pages, the newest first */
    public function every(PublicProfile $profile, int $most): Collection
    {
        return $this->of($profile)->latest('id')->limit($most)->get();
    }

    public function find(PublicProfile $profile, string $slug): ?Product
    {
        return $this->of($profile)->where('slug', $slug)->first();
    }

    /** @return Collection<int, Product> a few more of the same small shop */
    public function beside(PublicProfile $profile, Product $product): Collection
    {
        return $this->inside($profile, $this->of($profile)->whereKeyNot($product->id)->latest('id')->limit(self::BESIDE_A_PRODUCT)->get());
    }

    /** What the person says of a product. */
    public function saysOf(PublicProfile $profile, Product $product): ?string
    {
        return $this->lines($profile)->where('line.product_id', $product->id)->whereNotNull('line.says')->value('line.says');
    }

    /**
     * The same goods, each leading to its page inside the small shop.
     *
     * @param Collection<int, Product> $goods
     * @return Collection<int, Product>
     */
    public function inside(PublicProfile $profile, Collection $goods): Collection
    {
        return $goods->each(fn (Product $product) => $product->setAttribute('address_inside', $this->address($profile, $product)));
    }

    private function of(PublicProfile $profile): Builder
    {
        return ProfileProducts::onSale(Product::query())->where(fn (Builder $either) => $either->whereIn('products.id', $this->lines($profile)->select('line.product_id'))
            ->when($profile->shop_id !== null, static fn (Builder $own) => $own->orWhere(static fn (Builder $sold) => $profile->seller_id === null
                ? $sold->where('added_by', 'admin')
                : $sold->where(['added_by' => 'seller', 'user_id' => $profile->seller_id]))));
    }

    private function lines(PublicProfile $profile): Rows
    {
        return DB::table('profile_collection_products as line')->join('profile_collections as list', 'list.id', '=', 'line.collection_id')
            ->where(['list.profile_id' => $profile->id, 'list.is_shown' => true]);
    }

    private static function called(Builder $goods, string $words): Builder
    {
        $like = '%' . addcslashes($words, '%_\\') . '%';

        return $goods->where(static fn (Builder $either) => $either->where('products.name', 'like', $like)
            ->orWhereIn('products.id', ProductManager::normalizedSearchProductIds(searchKey: $words))
            ->orWhereIn('products.id', Translation::query()->where(['translationable_type' => Product::class, 'key' => 'name'])->where('value', 'like', $like)->select('translationable_id')));
    }
}
