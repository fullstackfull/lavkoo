<?php

namespace App\Http\Controllers\Admin\Product;

use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use App\Services\Marketplace\GoodsByNumber;
use App\Services\ProductCards\CardsInThePanel;
use App\Services\ProductCards\EqualBarcodes;
use App\Services\ProductCards\JoiningOfOffers;
use App\Services\ProductCards\OrderOfOffers;
use App\Services\ProductCards\PlacesOfOffers;
use App\Services\ProductCards\ProductCards;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Which products of several sellers are one article: a person joins them, says no, or takes them apart, and says which offer stands first. */
class ProductCardController extends Controller
{
    private const LONGEST_REASON = 250;
    private const MOST_FOUND = 12;

    public function __construct(private readonly CardsInThePanel $panel, private readonly JoiningOfOffers $joining, private readonly OrderOfOffers $order)
    {
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request $request, ProductCards $cards): View
    {
        $part = in_array($request->query('part'), CardsInThePanel::PARTS, true) ? $request->query('part') : CardsInThePanel::WAITING;
        $words = $request->string('search')->toString();
        $perPage = PagedList::sizeOrTheShopsDefault();

        return view('admin-views.product-cards.index', [
            'part' => $part,
            'counts' => $this->panel->counts(),
            'rows' => $part === CardsInThePanel::CARDS ? $this->panel->cards(words: $words, perPage: $perPage) : $this->panel->requests(part: $part, perPage: $perPage),
            'words' => $words,
            'rule' => $this->order->rule(),
            'areOn' => $cards->areOn(),
            'panel' => $this->panel,
        ]);
    }

    public function find(Request $request): JsonResponse
    {
        $words = $request->query('q');

        return response()->json(['goods' => is_string($words) ? GoodsByNumber::meantBy(words: mb_substr($words, 0, 100), most: self::MOST_FOUND) : []]);
    }

    public function propose(Request $request): RedirectResponse
    {
        $request->validate(['product_id' => ['required', 'integer'], 'with_product_id' => ['required', 'integer']]);
        $this->panel->propose(productId: $request->integer('product_id'), withProductId: $request->integer('with_product_id'));
        ToastMagic::success(translate('the_two_products_wait_for_a_decision_now'));

        return redirect()->route('admin.product-cards.index');
    }

    public function lookFor(EqualBarcodes $barcodes): RedirectResponse
    {
        $found = $barcodes->lookFor();
        ToastMagic::success($found === 0 ? translate('nothing_new_was_found') : strtr(translate('found_:pairs_to_look_at'), [':pairs' => number_format($found)]));

        return redirect()->route('admin.product-cards.index');
    }

    public function join(Request $request, ProductCardRequest $cardRequest): RedirectResponse
    {
        $request->validate(['variants' => ['nullable', 'array'], 'variants.*' => ['nullable', 'string', 'max:255']]);
        $this->joining->join(request: $cardRequest, adminId: (int) auth('admin')->id(), variants: $request->input('variants'));
        ToastMagic::success(translate('the_two_products_stand_on_one_card_now'));

        return back();
    }

    public function refuse(Request $request, ProductCardRequest $cardRequest): RedirectResponse
    {
        $this->joining->refuse(request: $cardRequest, adminId: (int) auth('admin')->id(), reason: $this->reasonOf(request: $request));
        ToastMagic::success(translate('the_two_products_stay_apart'));

        return back();
    }

    public function separate(Request $request, ProductCardOffer $offer): RedirectResponse
    {
        $this->joining->separate(offer: $offer, adminId: (int) auth('admin')->id(), reason: $this->reasonOf(request: $request));
        ToastMagic::success(translate('the_product_stands_alone_again'));

        return back();
    }

    public function changeRule(Request $request, PlacesOfOffers $places): RedirectResponse
    {
        $request->validate(['rule' => ['required', 'array', 'size:' . count(OrderOfOffers::ALL)], 'rule.*' => ['required', 'distinct', Rule::in(OrderOfOffers::ALL)]]);
        $this->order->change(rule: array_values($request->input('rule')));
        $places->refreshAll();
        ToastMagic::success(translate('the_offers_stand_in_the_new_order_now'));

        return back();
    }

    private function reasonOf(Request $request): string
    {
        return trim((string) $request->validate(['reason' => ['required', 'string', 'max:' . self::LONGEST_REASON]])['reason']);
    }
}
