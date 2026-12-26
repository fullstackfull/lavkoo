<?php

namespace App\Http\Controllers\Vendor\Promotion;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SellerCenterContext;
use App\Http\Requests\Vendor\PlatformOfferAnswerRequest;
use App\Http\Requests\Vendor\StandingDiscountAgreementRequest;
use App\Services\DiscountShares\DecidedBy;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\PlatformOffers;
use App\Services\Marketplace\SellerPrincipal;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** The platform's discounts that ask this shop to pay a part, and what the shop says to each. */
class PlatformOfferController extends Controller
{
    public function __construct(
        private readonly PlatformOffers $offers,
        private readonly DiscountAgreements $agreements,
        private readonly SellerCenterContext $actor,
    ) {
    }

    public function index(): View
    {
        abort_unless(DiscountAgreements::areKept(), 404);
        $sellerId = $this->principal()->sellerId();

        return view('vendor-views.promotion.platform-offers', [
            'offers' => $this->offers->askedOf(sellerId: $sellerId),
            'standing' => $this->agreements->standingOf(sellerId: $sellerId),
            'history' => $this->agreements->historyOf(sellerId: $sellerId),
            'isTheOwner' => $this->principal()->isOwner(),
        ]);
    }

    public function answer(PlatformOfferAnswerRequest $request): RedirectResponse
    {
        $principal = $this->principal();
        $offer = $this->offers->findAskedOf(sellerId: $principal->sellerId(), key: $request->validated('offer'));
        if ($offer === null) {
            ToastMagic::error(translate('this_offer_ended_or_its_terms_changed_read_it_again'));

            return back();
        }

        $this->agreements->decide(terms: $offer->terms, sellerId: $principal->sellerId(), decision: $request->validated('decision'), by: $this->whoDecides($principal));
        ToastMagic::success(translate('your_answer_is_saved_and_holds_for_orders_from_now_on'));

        return back();
    }

    public function agreeBeforehand(StandingDiscountAgreementRequest $request): RedirectResponse
    {
        $owner = $this->owner();
        $this->agreements->agreeBeforehand(
            sellerId: $owner->sellerId(), bounds: StandingDiscountAgreementRequest::boundsOf($request->validated()), by: $this->whoDecides($owner),
        );
        ToastMagic::success(translate('your_answer_is_saved_and_holds_for_orders_from_now_on'));

        return back();
    }

    public function endTheAgreement(): RedirectResponse
    {
        $owner = $this->owner();
        $this->agreements->endTheStandingOf(sellerId: $owner->sellerId(), by: $this->whoDecides($owner));
        ToastMagic::success(translate('your_answer_is_saved_and_holds_for_orders_from_now_on'));

        return back();
    }

    private function principal(): SellerPrincipal
    {
        return $this->actor->principal() ?? abort(403);
    }

    /** What binds the shop to offers it has not seen is the account holder's to give, as in the app. */
    private function owner(): SellerPrincipal
    {
        $principal = $this->principal();
        abort_unless($principal->isOwner(), 403, translate('only_the_account_holder_can_do_this'));

        return $principal;
    }

    private function whoDecides(SellerPrincipal $principal): DecidedBy
    {
        return DecidedBy::whoeverActs(principal: $principal, through: DecidedBy::PANEL) ?? abort(403);
    }
}
