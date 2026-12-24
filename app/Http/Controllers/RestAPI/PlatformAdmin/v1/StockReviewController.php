<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\MarketSelection;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformPagination;
use App\Services\PlatformAdmin\PlatformStockReviews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One market's stock reviews, and the asking of a new one (GCC-20 level 2, L2-2).
 *
 * The ask is a REQUEST to a seller and writes no stock. ONE market only for the read, like every drill-down; the ask takes no market at all, because
 * the market is the product's own and is checked against the grant there.
 */
class StockReviewController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformStockReviews $reviews,
        private readonly PlatformAdminActs $acts,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: "One market's stock reviews, open ones first",
        description: 'For ONE market (`market`, required), at most 50 to a page. Each row gives the product, the seller it was asked of, the company that sells it, who asked and when, the note if there was one, and whether it is still open. Nothing of the stock itself is in it: what the shelf says is the seller\'s answer and is read through `inventory` and `products`, each behind its own capability.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));

        if ($selection->requested === MarketSelection::ALL) {
            throw PlatformAdminApiException::oneMarketOnly();
        }

        $this->refuseWhileTheTableCannotAnswer();

        $pagination = PlatformPagination::fromRequest(request: $request, defaultPerPage: self::DEFAULT_PER_PAGE, maxPerPage: self::MAX_PER_PAGE);
        $page = $this->reviews->ofMarket(market: $selection->requested, offset: $pagination->offset(), limit: $pagination->perPage);

        return PlatformAdminResponses::data(data: $page['reviews'], meta: [
            'scope' => $selection->scope,
            'market' => $selection->requested,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            'page' => $pagination->page,
            'per_page' => $pagination->perPage,
            'total' => $page['total'],
            'has_more' => $pagination->offset() + $pagination->perPage < $page['total'],
        ]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Ask a seller to review the stock of one of their products',
        description: 'The body is `product_id`, and optionally a `note` of at most 2000 characters. **It writes no stock**: the row records that the platform asked, and the seller still decides what the shelf says. The MARKET IS THE PRODUCT\'S and is never sent. Refusals: `404 product_not_found`; `403 market_not_allowed` for a product of a market this operator may not see; `422 product_has_no_seller` for an in-house product or one whose seller is no longer a shop (one answer for all of it, so the state of a shop cannot be read off a phone); and `409 stock_review_already_open`, which is this action\'s rate limit -- one open ask per product, whoever asks, which needs no clock and cannot be released by emptying a cache.',
        idempotent: false,
    )]
    public function ask(Request $request): JsonResponse
    {
        $this->refuseWhileTheTableCannotAnswer();

        $principal = PlatformAdminPrincipal::fromRequest(request: $request);
        $productId = PlatformAdminBody::id(request: $request, field: 'product_id');
        $note = $request->input('note') === null || $request->input('note') === ''
            ? null
            : PlatformAdminBody::text(request: $request, field: 'note', limit: PlatformStockReviews::NOTE_LIMIT);

        return $this->acts->carryOut(request: $request, act: function () use ($principal, $productId, $note): PlatformAdminAct {
            $asked = $this->reviews->ask(principal: $principal, productId: $productId, note: $note);

            return new PlatformAdminAct(
                market: $asked['market'],
                answer: $asked,
                // An ask is refused while one is open, so whenever one is recorded there was none before it.
                before: ['open_review_id' => null],
                after: ['open_review_id' => $asked['id']],
                detail: ['review_id' => $asked['id'], 'product_id' => $asked['product_id'], 'seller_id' => $asked['seller_id']],
            );
        });
    }

    /** @throws PlatformAdminApiException */
    private function refuseWhileTheTableCannotAnswer(): void
    {
        if (!$this->reviews->isReady()) {
            throw PlatformAdminApiException::stockReviewsNotMigrated();
        }
    }
}
