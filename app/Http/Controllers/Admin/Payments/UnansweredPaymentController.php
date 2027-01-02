<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Requests\Admin\Payments\EndAPaymentRequest;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PaymentsWithoutAnAnswer;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfAChange;
use App\Services\Payments\Panel\WordsOfPaying;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The payments a gateway gave no clear answer to, and the one thing a person can do about them. */
class UnansweredPaymentController extends PaymentPanelController
{
    private const PER_PAGE = 25;

    public function __construct(SettingsDesk $desk, MarketsOfTheShop $markets, WordsOfAChange $words, private readonly PaymentsWithoutAnAnswer $payments)
    {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function index(Request $request): View
    {
        $isHeld = $request->boolean('held');
        $attempts = $isHeld ? $this->payments->heldByCustomers(perPage: self::PER_PAGE) : $this->payments->inSight(perPage: self::PER_PAGE);

        return $this->page(view: 'unanswered', draft: $this->desk->draft(), data: ['attempts' => $attempts->withQueryString(), 'payments' => $this->payments, 'isHeld' => $isHeld]);
    }

    public function end(EndAPaymentRequest $request, string $attempt): RedirectResponse
    {
        $attempt = $this->payments->find(id: $attempt) ?? abort(404);
        abort_unless($this->payments->mayEnd(attempt: $attempt), 403);

        try {
            $this->payments->end(attempt: $attempt, because: $request->validated('because'), adminId: auth('admin')->id(), knowingItIsOpen: $request->boolean('knowing_it_is_open'))
                ? ToastMagic::success(translate('this_payment_is_ended_and_the_customer_can_pay_again'))
                : ToastMagic::info(translate('the_gateway_answered_now_and_nothing_had_to_be_ended'));
        } catch (DomainException $refused) {
            ToastMagic::error(WordsOfPaying::named($refused->getMessage()));
            if ($refused->getMessage() === PaymentsWithoutAnAnswer::STILL_OPEN) {
                return back()->with('still_open', $attempt->id)->withInput();
            }
        }

        return back();
    }
}
