<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Http\Requests\Vendor\PlatformOfferAnswerRequest;
use App\Http\Requests\Vendor\StandingDiscountAgreementRequest;
use App\Models\DiscountAgreement;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\DiscountShares\DecidedBy;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\PlatformOffer;
use App\Services\DiscountShares\PlatformOffers;
use App\Services\Marketplace\SellerPrincipal;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The platform's discounts that ask this shop to pay a part, for the seller app: the same offers and the same answers as the vendor panel. */
class PlatformOfferController extends Controller
{
    private const DECISIONS_OF_A_PAGE = 20;

    private const MOST_DECISIONS_AT_ONCE = 50;

    public function __construct(
        private readonly PlatformOffers $offers,
        private readonly DiscountAgreements $agreements,
    ) {
    }

    #[ApiDoc(
        summary: 'The platform\'s discounts that ask this shop to pay, and what it answered',
        description: 'Coupons and sets on sale now or from a day to come. `shop_percent` is the part of the DISCOUNT the shop is asked for, not of the price. '
            . '`amounts` are the amounts of a coupon, written in the money of the market it is for. While '
            . '`shop_pays_now` is false the platform pays the whole of it. `is_offered` is false where the marketplace does not share discounts, and the list is empty.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function index(Request $request): JsonResponse
    {
        $isOffered = DiscountAgreements::areKept();
        $standing = $isOffered ? $this->agreements->standingOf(sellerId: $request->seller->id) : null;

        return response()->json([
            'is_offered' => $isOffered,
            'offers' => $this->offers->askedOf(sellerId: $request->seller->id)->map($this->offer(...))->all(),
            'agreed_beforehand' => $standing === null ? null : $this->decision($standing) + $standing->terms,
        ]);
    }

    #[ApiDoc(
        summary: 'Agree to pay a part of one discount of the platform\'s, or refuse',
        description: 'Send the `key` of the offer as `offer`, and `decision` as `accepted` or `refused`. The key names the exact terms: when any of them changes the key '
            . 'changes, the earlier answer no longer counts and 404 is returned for the old key. An answer holds for orders placed after it, and can be changed.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function answer(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), PlatformOfferAnswerRequest::whatAnAnswerHolds());
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $by = $this->whoDecides($request);
        if ($by === null) {
            return $this->needsAPerson();
        }

        $offer = $this->offers->findAskedOf(sellerId: $request->seller->id, key: $request['offer']);
        if ($offer === null) {
            return response()->json(['errors' => [['code' => 'offer', 'message' => translate('this_offer_ended_or_its_terms_changed_read_it_again')]]], 404);
        }

        $this->agreements->decide(terms: $offer->terms, sellerId: $request->seller->id, decision: $request['decision'], by: $by);

        return response()->json([
            'message' => translate('your_answer_is_saved_and_holds_for_orders_from_now_on'),
            'offer' => $this->offer($this->offers->findAskedOf(sellerId: $request->seller->id, key: $request['offer'])),
        ]);
    }

    #[ApiDoc(
        summary: 'Agree beforehand to share percentage discounts within bounds',
        description: 'The account holder only. `shop_percent_up_to` bounds the part of a discount the shop pays, `discount_percent_up_to` the discount itself, `until` is a '
            . 'day within a year. An answer to one offer goes before this. An amount off and a free delivery are always asked for by themselves.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function agreeBeforehand(Request $request): JsonResponse
    {
        abort_unless(DiscountAgreements::areKept(), 404);
        $validator = Validator::make($request->all(), StandingDiscountAgreementRequest::whatItBinds());
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $by = $this->whoDecides($request);
        if ($by === null) {
            return $this->needsAPerson();
        }

        $this->agreements->agreeBeforehand(sellerId: $request->seller->id, bounds: StandingDiscountAgreementRequest::boundsOf($validator->validated()), by: $by);

        return $this->index($request);
    }

    #[ApiDoc(
        summary: 'End what was agreed beforehand',
        description: 'The account holder only. Orders already placed keep the shares they were sold with.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function endTheAgreement(Request $request): JsonResponse
    {
        abort_unless(DiscountAgreements::areKept(), 404);
        $by = $this->whoDecides($request);
        if ($by === null) {
            return $this->needsAPerson();
        }

        $this->agreements->endTheStandingOf(sellerId: $request->seller->id, by: $by);

        return $this->index($request);
    }

    #[ApiDoc(
        summary: 'Every answer this shop gave about paying for the platform\'s discounts',
        description: 'The last one first, by `limit` (at most 50) and `offset`, which is the number of the page. `source` is `coupon`, `set` or `standing` for what was agreed beforehand, '
            . '`decision` is `accepted`, `refused` or `ended`. The terms are those the shop answered, whatever became of the offer since.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function history(Request $request): JsonResponse
    {
        abort_unless(DiscountAgreements::areKept(), 404);
        $history = $this->agreements->historyOf(
            sellerId: $request->seller->id,
            perPage: max(1, min(self::MOST_DECISIONS_AT_ONCE, $request->integer('limit', self::DECISIONS_OF_A_PAGE))),
            page: max(1, $request->integer('offset', 1)),
        );

        return response()->json([
            'total_size' => $history->total(),
            'limit' => $history->perPage(),
            'offset' => $history->currentPage(),
            'history' => $history->getCollection()->map($this->pastDecision(...))->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function pastDecision(DiscountAgreement $decision): array
    {
        return [
            'source' => $decision->source,
            'title' => $decision->terms['title'] ?? null,
            'code' => $decision->reference,
            'shop_percent' => $decision->shop_percent,
            'discount_percent_up_to' => $decision->terms['discount_percent_up_to'] ?? null,
            'until' => $decision->terms['until'] ?? null,
            'decision' => $decision->decision,
        ] + $this->decision($decision);
    }

    /** @return array<string, mixed> */
    private function offer(PlatformOffer $offer): array
    {
        return [
            'key' => $offer->key(),
            'source' => $offer->terms->source,
            'title' => $offer->terms->title,
            'code' => $offer->terms->reference,
            'who_is_asked_to_pay' => $offer->terms->whoPays,
            'shop_percent' => $offer->terms->shopPercent,
            'discount_percent' => $offer->terms->percentOff,
            'shop_pays_of_each_hundred_sold' => $offer->terms->theShopsPartOfAHundred(),
            'terms' => $offer->terms->details,
            'amounts' => $offer->amounts(),
            'products' => $offer->products,
            'state' => $offer->state,
            'shop_pays_now' => $offer->theShopPaysNow(),
            'answered' => $offer->decision === null ? null : $this->decision($offer->decision),
        ];
    }

    /** @return array{by: string|null, by_type: string, through: string, at: string|null} */
    private function decision(DiscountAgreement $decision): array
    {
        return [
            'by' => $decision->decided_by_name,
            'by_type' => $decision->decided_by_type,
            'through' => $decision->decided_through,
            'at' => $decision->created_at?->toIso8601String(),
        ];
    }

    private function whoDecides(Request $request): ?DecidedBy
    {
        $principal = $request->attributes->get(SellerApiAuthMiddleware::PRINCIPAL);

        return $principal instanceof SellerPrincipal ? DecidedBy::whoeverActs(principal: $principal, through: DecidedBy::APP) : null;
    }

    private function needsAPerson(): JsonResponse
    {
        return response()->json(['errors' => [['code' => 'person_only', 'message' => translate('a_person_of_the_shop_has_to_answer_this')]]], 403);
    }
}
