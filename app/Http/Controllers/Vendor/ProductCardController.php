<?php

namespace App\Http\Controllers\Vendor;

use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCardOffer;
use App\Services\ProductCards\CardsOfASeller;
use App\Services\ProductCards\OrderOfOffers;
use App\Services\ProductCards\ProductCards;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Where the products of one seller stand beside those of others, and asking to stand there. */
class ProductCardController extends Controller
{
    private const MOST_FOUND = 12;

    public function __construct(private readonly CardsOfASeller $cards, ProductCards $feature)
    {
        $this->middleware(static function (Request $request, Closure $next) use ($feature): mixed {
            abort_unless($feature->areOn(), 404);

            return $next($request);
        });
    }

    public function index(OrderOfOffers $order): View
    {
        $sellerId = (int) auth('seller')->id();
        $offers = $this->cards->offers(sellerId: $sellerId)->with(['product', 'card'])->latest('id')->paginate(PagedList::sizeOrTheShopsDefault());

        return view('vendor-views.product-cards.index', [
            'offers' => $offers,
            'standing' => $this->cards->standingOf(offers: $offers->getCollection()),
            'requests' => $this->cards->requests(sellerId: $sellerId)->with(['product', 'withProduct'])->latest('id')->limit(PagedList::sizeOrTheShopsDefault())->get(),
            'rule' => $order->rule(),
        ]);
    }

    public function find(Request $request): View
    {
        $sellerId = (int) auth('seller')->id();
        $product = $request->filled('product') ? $this->ownProduct(id: $request->integer('product')) : null;
        $words = mb_substr($request->string('words')->toString(), 0, 100);

        return view('vendor-views.product-cards.find', [
            'product' => $product,
            'words' => $words,
            'found' => $product === null
                ? $this->cards->withoutACard(sellerId: $sellerId, words: $words)->with('brand')->latest('products.id')->limit(self::MOST_FOUND)->get()
                : $this->cards->theSameElsewhere(product: $product, words: $words),
        ]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $request->validate(['product_id' => ['required', 'integer'], 'with_product_id' => ['required', 'integer']]);
        $this->cards->ask(product: $this->ownProduct(id: $request->integer('product_id')), withProductId: $request->integer('with_product_id'), sellerId: (int) auth('seller')->id());
        ToastMagic::success(translate('we_look_at_it_and_tell_you_here'));

        return redirect()->route('vendor.products.cards.index');
    }

    public function withdraw(int $id): RedirectResponse
    {
        $sellerId = (int) auth('seller')->id();
        $this->cards->withdraw(request: $this->cards->requests(sellerId: $sellerId)->findOrFail($id), sellerId: $sellerId);
        ToastMagic::success(translate('you_took_your_request_back'));

        return back();
    }

    public function leave(int $id): RedirectResponse
    {
        /** @var ProductCardOffer $offer */
        $offer = $this->cards->offers(sellerId: (int) auth('seller')->id())->findOrFail($id);
        $this->cards->leave(offer: $offer);
        ToastMagic::success(translate('the_product_stands_alone_again'));

        return back();
    }

    private function ownProduct(int $id): Product
    {
        return $this->cards->ownProducts(sellerId: (int) auth('seller')->id())->findOrFail($id);
    }
}
