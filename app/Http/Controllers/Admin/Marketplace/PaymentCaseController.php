<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Models\PaymentFollowUp;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\GatewayStatementFile;
use App\Services\Payments\HookOfASettledPayment;
use App\Services\Payments\PaymentCases;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** What a person does on the page of the books about payments: a case is tried again or closed, and a gateway's statement is laid beside what the shop recorded. */
class PaymentCaseController extends Controller
{
    public function __construct(private readonly PaymentCases $cases)
    {
    }

    public function tryAgain(string $case): RedirectResponse
    {
        $case = $this->caseOf($case);
        if (!$case->isOpen()) {
            return $this->isDoneAlready();
        }

        $this->say(case: $case, isFinished: $this->cases->tryAgain(case: $case));

        return back();
    }

    public function orderTodaysBasket(Request $request, string $case): RedirectResponse
    {
        $told = $request->validate(['seen' => 'required|string|size:64']);
        $case = $this->caseOf($case);
        if (!$case->isOpen()) {
            return $this->isDoneAlready();
        }

        $isFinished = $this->cases->orderTodaysBasket(case: $case, seen: $told['seen']);
        $isFinished === null
            ? ToastMagic::warning(translate('the_basket_has_changed_look_at_it_again'))
            : $this->say(case: $case, isFinished: $isFinished);

        return back();
    }

    public function close(Request $request, string $case): RedirectResponse
    {
        $told = $request->validate(['note' => 'required|string|max:255']);
        $case = $this->caseOf($case);
        if (!$case->isOpen()) {
            return $this->isDoneAlready();
        }

        $this->cases->close(case: $case, by: (int) auth('admin')->id(), note: $told['note']);
        ToastMagic::success(translate('this_payment_is_off_the_list'));

        return back();
    }

    public function compare(Request $request, ReconciliationController $books): View|RedirectResponse
    {
        abort_unless($this->cases->seesEveryCountry(admin: auth('admin')->user()), 404);
        $asked = $request->validate([
            'gateway' => ['required', 'string', Rule::in(array_keys($this->cases->gateways()))],
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
            'statement' => 'required|file|mimes:csv,txt|max:' . GatewayStatementFile::MOST_KILOBYTES,
        ]);
        $found = $this->cases->compare(
            gateway: $asked['gateway'],
            file: $request->file('statement')->getRealPath(),
            from: Carbon::parse($asked['from'])->startOfDay(),
            to: Carbon::parse($asked['to'])->endOfDay(),
        );
        if ($found === null) {
            ToastMagic::error(translate('the_first_line_has_to_name_the_reference_the_amount_and_the_currency'));

            return back()->withInput();
        }

        return $books->index(request: $request)->with('statement', $found + ['from' => $asked['from'], 'to' => $asked['to']]);
    }

    public function switchTheFollowUp(Request $request, BusinessSettingRepositoryInterface $settings): RedirectResponse
    {
        abort_unless($this->cases->seesEveryCountry(admin: auth('admin')->user()), 404);
        $settings->updateOrInsert(type: FollowsUpPayments::SWITCH, value: $request->boolean('status') ? 1 : 0);
        ToastMagic::success(translate('settings_updated_successfully'));

        return back();
    }

    private function say(PaymentFollowUp $case, bool $isFinished): void
    {
        match (true) {
            !$isFinished => ToastMagic::warning(translate('this_payment_still_waits_for_you')),
            $case->payment !== null && HookOfASettledPayment::writesTheOrdersOf(payment: $case->payment) => ToastMagic::success(translate('the_order_of_this_payment_is_there_now')),
            default => ToastMagic::success(translate('what_was_paid_for_is_carried_out_now')),
        };
    }

    /** Pressed twice, or by two people. */
    private function isDoneAlready(): RedirectResponse
    {
        ToastMagic::info(translate('this_payment_was_finished_already'));

        return back();
    }

    private function caseOf(string $case): PaymentFollowUp
    {
        return $this->cases->find(admin: auth('admin')->user(), case: (int) $case) ?? abort(404);
    }
}
