<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\WholesaleGroup;
use App\Services\Catalog\PriceInItsProductsMoney;
use App\Services\Marketplace\GoodsByNumber;
use App\Services\Wholesale\WholesaleOfASeller;
use App\Services\Wholesale\WholesalePriceList;
use App\Services\Wholesale\WholesaleRefusedException;
use App\Services\Wholesale\WholesaleSettings;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/** The wholesale prices of a seller's own goods, for the app of the sellers. */
class WholesalePriceController extends Controller
{
    private const MOST_FOUND = 20;

    private const LONGEST_WORDS = 100;

    public function __construct(private readonly WholesaleSettings $settings, private readonly WholesaleOfASeller $wholesale, private readonly WholesalePriceList $prices)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        return $this->settings->sellersMaySetThem() ? parent::callAction($method, $parameters) : $this->thereIsNone();
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['groups' => $this->wholesale->groups(sellerId: (int) $request->seller->id)->get()->map(static fn (WholesaleGroup $group): array => [
            'id' => $group->id,
            'name' => $group->name,
            'country' => $group->storefront_country,
            'prices' => (int) $group->own_prices_count,
        ])->values()]);
    }

    public function show(Request $request, int $group): JsonResponse
    {
        $sellerId = (int) $request->seller->id;
        $group = $this->wholesale->groups(sellerId: $sellerId)->find($group);
        if ($group === null) {
            return $this->thereIsNone();
        }
        $products = $this->prices->page(group: $group, sellerId: $sellerId, words: requestString('search'));

        return response()->json([
            'total_size' => $products->total(),
            'page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'products' => $products->map(fn (Product $product): array => $this->told(product: $product, sellerId: $sellerId))->values(),
        ]);
    }

    /** The seller's own goods that are meant by a name or a number, each with its kinds, to write a price for one. */
    public function goods(Request $request): JsonResponse
    {
        $own = $this->prices->productsOf(sellerId: (int) $request->seller->id);
        $meant = GoodsByNumber::meantBy(words: mb_substr(requestString('search'), 0, self::LONGEST_WORDS), most: self::MOST_FOUND, among: clone $own);
        $products = $own->whereKey(array_column($meant, 'id'))->with(['digitalVariation', 'clearanceSale', 'translations'])->get()->sortBy(static fn (Product $product): int => (int) array_search($product->id, array_column($meant, 'id'), true));

        return response()->json(['goods' => $products->map(fn (Product $product): array => $this->named(product: $product) + ['kinds' => $this->prices->kindsOf(product: $product)])->values()]);
    }

    public function store(Request $request, int $group): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'product_id' => ['required', 'integer'],
            'variant' => ['nullable', 'string', 'max:191'],
            'from_quantity' => ['required', 'integer', 'min:1', 'max:' . WholesalePriceList::MOST_PIECES],
            'price' => ['required', 'numeric', 'gt:0'],
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], Response::HTTP_FORBIDDEN);
        }
        $sellerId = (int) $request->seller->id;
        $group = $this->wholesale->groups(sellerId: $sellerId)->find($group);
        $product = $this->prices->productsOf(sellerId: $sellerId)->find($request->integer('product_id'));
        if ($group === null || $product === null) {
            return $this->thereIsNone();
        }

        try {
            $written = $this->prices->write(
                group: $group, product: $product, sellerId: $sellerId, variant: $request->input('variant'), fromQuantity: $request->integer('from_quantity'), price: $request->float('price'),
            );
        } catch (WholesaleRefusedException $refused) {
            return response()->json(['message' => $refused->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $written->setRelation('product', $product);

        return response()->json([
            'message' => translate(match (true) {
                $this->prices->isBelowTheCost(price: $written, sellerId: $sellerId) => 'the_price_is_written_and_it_is_below_what_the_goods_cost',
                $this->prices->isNoLowerThanForEverybody(price: $written) => 'the_price_is_written_and_everybody_pays_as_little_already',
                default => 'the_price_is_written',
            }),
            'id' => $written->id,
            'is_below_cost' => $this->prices->isBelowTheCost(price: $written, sellerId: $sellerId),
        ]);
    }

    public function delete(Request $request, int $group, int $price): JsonResponse
    {
        $sellerId = (int) $request->seller->id;
        $group = $this->wholesale->groups(sellerId: $sellerId)->find($group);
        $price = $group === null ? null : $this->prices->pricesOf(sellerId: $sellerId, group: $group)->find($price);
        if ($price === null) {
            return $this->thereIsNone();
        }
        $price->delete();

        return response()->json(['message' => translate('the_price_is_gone')]);
    }

    /** @return array<string, mixed> amounts in the money of the product, as they are typed */
    private function told(Product $product, int $sellerId): array
    {
        return $this->named(product: $product) + [
            'prices' => array_map(fn (array $step): array => [
                'id' => $step['id'], 'variant' => $step['variant'], 'from_quantity' => $step['from'],
                'price' => $this->shown(product: $product, stored: $step['price']), 'public_price' => $this->shown(product: $product, stored: $step['public']),
                'is_below_cost' => $step['is_below_cost'], 'is_no_lower' => $step['is_no_lower'],
            ], $this->prices->stairs(product: $product, sellerId: $sellerId)),
        ];
    }

    /** @return array<string, mixed> */
    private function named(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->nameForItsReader(),
            'code' => $product->code,
            'thumbnail_full_url' => $product->thumbnail_full_url,
            'currency' => withinTheMarketOfProduct(product: $product, callback: static fn (): string => (string) getCurrencyCode()),
            'public_price' => $this->shown(product: $product, stored: $this->prices->publicPriceOf(product: $product)),
        ];
    }

    private function shown(Product $product, float $stored): float
    {
        return round(PriceInItsProductsMoney::shown(product: $product, stored: $stored), productPriceDecimals($product));
    }

    private function thereIsNone(): JsonResponse
    {
        return response()->json(['message' => translate('not_found')], Response::HTTP_NOT_FOUND);
    }
}
