<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Requests\Admin\Payments\CloseARefundRequest;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\RefundsForAPerson;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfAChange;
use App\Services\Payments\Panel\WordsOfPaying;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** The refunds no gateway will finish, and what a person did about each. */
class RefundForAPersonController extends PaymentPanelController
{
    private const PER_PAGE = 25;

    public function __construct(SettingsDesk $desk, MarketsOfTheShop $markets, WordsOfAChange $words, private readonly RefundsForAPerson $refunds)
    {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function index(): View
    {
        return $this->page(view: 'refunds', draft: $this->desk->draft(), data: ['waiting' => $this->refunds->inSight(perPage: self::PER_PAGE), 'refunds' => $this->refunds]);
    }

    public function close(CloseARefundRequest $request, string $refund): RedirectResponse
    {
        $refund = $this->refunds->find(id: $refund) ?? abort(404);
        abort_unless($this->refunds->mayClose(refund: $refund), 403);

        try {
            $this->refunds->close(refund: $refund, wasGivenBack: $request->boolean('was_given_back'), evidence: $request->validated('evidence'), adminId: auth('admin')->id())
                ? ToastMagic::success(translate('what_became_of_this_refund_is_written_down'))
                : ToastMagic::info(translate('the_gateway_answered_now_and_nothing_had_to_be_written'));
        } catch (DomainException $refused) {
            ToastMagic::error(WordsOfPaying::named($refused->getMessage()));
        }

        return back();
    }
}
