<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use App\Services\ProductCards\CardsOfASeller;
use App\Services\ProductCards\OrderOfOffers;
use App\Services\ProductCards\ProductCards;
use App\Utils\Helpers;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/** The shared cards for the app of a seller: where their offers stand and why, what they asked for, asking, taking back, leaving. */
class ProductCardController extends Controller
{
    private const MOST = 50;

    public function __construct(private readonly CardsOfASeller $cards, private readonly ProductCards $feature)
    {
    }

    public function index(Request $request, OrderOfOffers $order): JsonResponse
    {
        if (!$this->feature->areOn()) {
            return response()->json(['is_on' => false, 'total_size' => 0, 'order' => [], 'offers' => []]);
        }
        $offers = $this->pageOf(request: $request, rows: $this->cards->offers(sellerId: (int) $request->seller->id)->with(['product', 'card']));
        $standing = $this->cards->standingOf(offers: $offers->getCollection());

        return response()->json([
            'is_on' => true,
            'total_size' => $offers->total(),
            'limit' => $offers->perPage(),
            'offset' => $offers->currentPage(),
            'order' => $order->rule(),
            'offers' => $offers->getCollection()->map(fn (ProductCardOffer $offer): array => [
                'id' => $offer->id,
                'card' => ['id' => $offer->product_card_id, 'name' => $offer->card?->name],
                'product' => $this->told(product: $offer->product),
                'price' => $offer->price,
                'delivery' => $offer->delivery,
                'sellers' => $standing[$offer->id]['sellers'],
                'place' => $standing[$offer->id]['place'],
                'why' => $standing[$offer->id]['why'],
            ])->values(),
        ]);
    }

    public function requests(Request $request): JsonResponse
    {
        $this->refuseWhileOff();
        $requests = $this->pageOf(request: $request, rows: $this->cards->requests(sellerId: (int) $request->seller->id)->with(['product', 'withProduct']));

        return response()->json([
            'total_size' => $requests->total(),
            'limit' => $requests->perPage(),
            'offset' => $requests->currentPage(),
            'requests' => $requests->getCollection()->map(fn (ProductCardRequest $asked): array => $this->toldOfARequest(asked: $asked))->values(),
        ]);
    }

    /** The products of the seller that stand on no card yet, or, for one of them, the articles of others it may be. */
    public function find(Request $request): JsonResponse
    {
        $this->refuseWhileOff();
        $words = mb_substr($request->string('words')->toString(), 0, 100);
        $found = $request->filled('product_id')
            ? $this->cards->theSameElsewhere(product: $this->ownProduct(request: $request), words: $words)
            : $this->cards->withoutACard(sellerId: (int) $request->seller->id, words: $words)->with('brand')->latest('products.id')->limit(self::MOST)->get();

        return response()->json(['products' => $found->map(fn (Product $product): array => $this->told(product: $product))->values()]);
    }

    public function ask(Request $request): JsonResponse
    {
        $this->refuseWhileOff();
        $validator = Validator::make($request->all(), ['product_id' => ['required', 'integer'], 'with_product_id' => ['required', 'integer']]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], Response::HTTP_FORBIDDEN);
        }
        $asked = $this->cards->ask(product: $this->ownProduct(request: $request), withProductId: $request->integer('with_product_id'), sellerId: (int) $request->seller->id);

        return response()->json(['message' => translate('we_look_at_it_and_tell_you_here'), 'request' => $this->toldOfARequest(asked: $asked->load(['product', 'withProduct']))]);
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $this->refuseWhileOff();
        $sellerId = (int) $request->seller->id;
        $this->cards->withdraw(request: $this->cards->requests(sellerId: $sellerId)->findOrFail($id), sellerId: $sellerId);

        return response()->json(['message' => translate('you_took_your_request_back')]);
    }

    public function leave(Request $request, int $id): JsonResponse
    {
        $this->refuseWhileOff();
        /** @var ProductCardOffer $offer */
        $offer = $this->cards->offers(sellerId: (int) $request->seller->id)->findOrFail($id);
        $this->cards->leave(offer: $offer);

        return response()->json(['message' => translate('the_product_stands_alone_again')]);
    }

    private function refuseWhileOff(): void
    {
        abort_unless($this->feature->areOn(), Response::HTTP_NOT_FOUND);
    }

    private function ownProduct(Request $request): Product
    {
        return $this->cards->ownProducts(sellerId: (int) $request->seller->id)->findOrFail($request->integer('product_id'));
    }

    private function pageOf(Request $request, Builder $rows): LengthAwarePaginator
    {
        return $rows->latest('id')->paginate(perPage: max(1, min(self::MOST, $request->integer('limit', 10))), page: max(1, $request->integer('offset', 1)));
    }

    /** @return array<string, mixed> */
    private function toldOfARequest(ProductCardRequest $asked): array
    {
        return [
            'id' => $asked->id,
            'status' => $asked->status,
            'reason' => (string) $asked->reason,
            'asked_at' => $asked->created_at?->toIso8601String(),
            'decided_at' => $asked->decided_at?->toIso8601String(),
            'product' => $this->told(product: $asked->product),
            'with_product' => $this->told(product: $asked->withProduct),
        ];
    }

    /** @return array<string, mixed>|null what every customer reads of a product, whoever sells it */
    private function told(?Product $product): ?array
    {
        return $product === null ? null : [
            'id' => $product->id,
            'name' => $product->nameForItsReader(),
            'barcode' => (string) $product->barcode,
            'brand' => (string) $product->brand?->name,
            'thumbnail_full_url' => $product->thumbnail_full_url,
        ];
    }
}
