<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\ProductReview\ProductChangeReview;
use App\Services\Marketplace\ProductReview\TheChangeAsItsSellerReadsIt;
use App\Utils\Helpers;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stands before every address by which a seller changes a product that exists ({@see ProductChangeReview}), and says in the answer what waits.
 *
 * `on` marks an address that changes one picture of the product and nothing else: it always goes on from what already waits, so that a second picture does not
 * undo the first. A form goes on from it only when it says it showed it, which an older app does not.
 */
class HoldWhatAShopLooksAt
{
    /** The field in which a form names the waiting change it was filled with. */
    public const FIELD = 'waiting_change';

    public function __construct(private readonly ProductChangeReview $review, private readonly TheChangeAsItsSellerReadsIt $told)
    {
    }

    public function handle(Request $request, Closure $next, ?string $on = null): Response
    {
        $productId = (int) ($request->route('id') ?? $request->input('id'));
        $isAnApp = $request->is('api/*');
        $sellerId = (int) ($isAnApp ? $this->sellerOfTheApp($request) : auth('seller')->id());
        if ($productId <= 0 || $sellerId <= 0) {
            return $next($request);
        }

        $before = $this->review->waitingFor($productId);
        $answer = $this->review->saving(
            productId: $productId,
            sellerId: $sellerId,
            source: $isAnApp ? 'app' : 'panel',
            from: $on === 'on' ? $before : $this->review->openTo(productId: $productId, changeId: $request->integer(self::FIELD)),
            save: static fn (): Response => $next($request),
        );

        $waiting = $answer->isSuccessful() || $answer->isRedirection() ? $this->review->waitingFor($productId) : null;
        if ($waiting === null || $waiting->seller_id !== $sellerId) {
            return $answer;
        }
        if (!$isAnApp && $waiting->sent_at != $before?->sent_at) {
            ToastMagic::info(translate('your_change_waits_for_the_administration_customers_see_the_product_as_it_was_until_then'));
        }
        if ($isAnApp && $answer instanceof JsonResponse && is_array($body = $answer->getData(true)) && !array_is_list($body) && !isset($body['errors'])) {
            $answer->setData($body + ['waiting_change' => $this->told->of($waiting)]);
        }

        return $answer;
    }

    private function sellerOfTheApp(Request $request): ?int
    {
        $seller = $request['seller'] ?? null;
        if (!is_object($seller)) {
            $found = Helpers::get_seller_by_token($request);
            $seller = ($found['success'] ?? 0) == 1 ? $found['data'] : null;
        }

        return $seller === null ? null : (int) $seller['id'];
    }
}
