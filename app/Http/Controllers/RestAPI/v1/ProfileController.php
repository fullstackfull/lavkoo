<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Profiles\AlikeProfiles;
use App\Services\Profiles\BesideAProduct;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileCard;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Profiles\ProfileFollowing;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileProducts;
use App\Services\Profiles\ProfilesInTheApp;
use App\Services\Profiles\ProfileStorefront;
use App\Services\Profiles\ProfileSystem;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The people and shops of this shop for the customer app. While the app shows none, none of these addresses is there. */
class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileSystem $system,
        private readonly ProfileDirectory $directory,
        private readonly ProfileCard $cards,
        private readonly ProfilesInTheApp $told,
        private readonly ProfileProducts $products,
        private readonly ProfileFollowing $following,
        private readonly BesideAProduct $beside,
    ) {
    }

    #[ApiDoc(
        summary: 'The public pages of one kind, a page at a time, or up to twelve called by a word when no kind is named',
        audience: ApiDoc::CUSTOMER_APP,
        visibility: ApiDoc::PARTNER_VISIBLE,
        stability: ApiDoc::BETA,
        since: 'v1',
    )]
    public function index(Request $request, ProfileNames $names): JsonResponse
    {
        $this->open();
        $kind = $request->query('kind');
        $search = $this->wordsOf($request);
        if (!is_string($kind)) {
            return response()->json(['profiles' => $this->told->each($this->directory->called(words: $search, most: 12, surface: 'app'), $this->cards->look(asked: 'minimal'))]);
        }

        $type = ProfileType::query()->active()->where('prefix', $kind)->whereIn('prefix', ProfileAddresses::LISTED)->firstOrFail();
        $customer = $this->following->isOn() ? auth('api')->id() : null;
        $page = $this->directory->page(type: $type, search: $search, surface: 'app', followedBy: $request->boolean('followed') ? $customer ?? 0 : null);

        return response()->json([
            ...$this->told->kind($type),
            'text' => $names->of($type, 'list_text'),
            // Told to a customer who may ask for only those they follow.
            ...($customer === null ? [] : ['followed' => $request->boolean('followed')]),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'profiles' => $this->told->each($page->getCollection(), $this->cards->look(type: $type)),
        ]);
    }

    #[ApiDoc(
        summary: 'One public page with the lists of products it recommends, and the small shop behind it while that is open',
        audience: ApiDoc::CUSTOMER_APP,
        visibility: ApiDoc::PARTNER_VISIBLE,
        stability: ApiDoc::BETA,
        since: 'v1',
    )]
    public function show(Request $request, string $slug, ProfileAddresses $addresses, AlikeProfiles $alike): JsonResponse
    {
        $profile = $this->whoIs($slug, $addresses);
        $lists = $this->products->collectionsOf($profile);
        $card = $this->cards->of(profile: $profile, goods: $lists->flatMap->products->unique('id')->count(), followers: $this->following->shownOf(collect([$profile]))[$profile->id] ?? 0);
        $goods = $this->asTheAppReadsThem($request, $lists->flatMap->products->pluck('id')->unique()->values()->all());

        return response()->json(array_filter([
            ...$this->told->card(card: $card, look: $this->cards->look(type: $profile->type, profile: $profile)),
            'share_url' => $this->told->shareAddress($profile),
            'follows' => $this->following->isOn() ? $this->following->follows($profile, auth('api')->id()) : null,
            'shop_slug' => $this->told->shopOf($profile),
            'storefront' => $this->told->smallShop($profile),
            'lists' => $lists->map(fn (ProfileCollection $list): array => array_filter([
                'title' => $list->heading(),
                'intro' => $list->said('intro'),
                'products' => $list->products->filter(static fn (Product $product): bool => isset($goods[$product->id]))->map(fn (Product $product): array => array_filter([
                    'step' => $product->pivot->step,
                    'says' => $product->pivot->says,
                    'beside' => $this->beside->of($product),
                    'product' => $goods[$product->id],
                ]))->values()->all(),
            ]))->all(),
            'alike' => $this->told->each($alike->of($profile, 'app'), $this->cards->look(type: $profile->type)) ?: null,
        ], static fn (mixed $said): bool => $said !== null));
    }

    #[ApiDoc(
        summary: 'The signed-in customer follows somebody (`follow` 1) or does so no longer (`follow` 0). 404 while the shop lets nobody be followed',
        audience: ApiDoc::CUSTOMER_APP,
        visibility: ApiDoc::PARTNER_VISIBLE,
        stability: ApiDoc::BETA,
        since: 'v1',
    )]
    public function follow(Request $request, string $slug, ProfileAddresses $addresses): JsonResponse
    {
        $profile = $this->whoIs($slug, $addresses);
        abort_unless($this->following->isOn(), 404);
        $this->following->set(profile: $profile, customerId: (int) $request->user()->id, follows: $request->boolean('follow'));

        return response()->json(array_filter([
            'follows' => $this->following->follows($profile, (int) $request->user()->id),
            'followers' => ($this->following->shownOf(collect([$profile]))[$profile->id] ?? 0) ?: null,
        ], static fn (mixed $said): bool => $said !== null));
    }

    #[ApiDoc(
        summary: 'The products of the small shop of somebody, a page at a time, or those a word finds in it. 404 while it is closed',
        audience: ApiDoc::CUSTOMER_APP,
        visibility: ApiDoc::PARTNER_VISIBLE,
        stability: ApiDoc::BETA,
        since: 'v1',
    )]
    public function goods(Request $request, string $slug, ProfileAddresses $addresses, ProfileStorefront $storefronts): JsonResponse
    {
        $profile = $this->whoIs($slug, $addresses);
        abort_unless($storefronts->isOpen($profile), 404);
        $page = $storefronts->goods($profile, $this->wordsOf($request));
        $goods = $this->asTheAppReadsThem($request, $page->getCollection()->modelKeys());

        return response()->json([
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'products' => $page->getCollection()->map(static fn (Product $product): mixed => $goods[$product->id] ?? null)->filter()->values()->all(),
        ]);
    }

    #[ApiDoc(
        summary: 'Who recommends a product on a public page of their own, with what they say about it',
        audience: ApiDoc::CUSTOMER_APP,
        visibility: ApiDoc::PARTNER_VISIBLE,
        stability: ApiDoc::BETA,
        since: 'v1',
    )]
    public function whoChose(int $product): JsonResponse
    {
        $this->open();
        $people = $this->products->whoChose(product: Product::query()->active()->findOrFail($product), surface: 'app');
        $look = $this->cards->look(asked: 'minimal');

        return response()->json(['profiles' => $people->map(fn (PublicProfile $profile): array => array_filter([
            ...$this->told->card(card: $this->cards->of(profile: $profile), look: $look),
            'says' => $profile->getAttribute('says'),
        ], static fn (mixed $said): bool => $said !== null))->all()]);
    }

    private function open(): void
    {
        abort_unless($this->system->isShownOn('app'), 404);
    }

    /** The person or shop at this address, or no such page. */
    private function whoIs(string $slug, ProfileAddresses $addresses): PublicProfile
    {
        $this->open();
        $named = $addresses->find($slug);
        $profile = $named === null ? null : $this->directory->shown('app')->find($named->id);
        abort_if($profile === null, 404);

        return $profile;
    }

    private function wordsOf(Request $request): string
    {
        return is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
    }

    /**
     * Products in the shape every list of the app reads.
     *
     * @param list<int> $ids
     * @return array<int, mixed> id => product
     */
    private function asTheAppReadsThem(Request $request, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $customer = Helpers::getCustomerInformation($request);
        $products = Product::active()->whereIn('id', $ids)
            ->with(['brand:id,name,slug', 'category:id,name', 'rating', 'clearanceSale' => static fn ($sale) => $sale->active()])
            ->withCount(['reviews', 'wishList' => static fn ($wishes) => $wishes->where('customer_id', $customer === 'offline' ? 0 : $customer->id)])
            ->get();

        return collect(Helpers::product_data_formatting($products, true))->keyBy('id')->all();
    }
}
