<?php

namespace App\Http\Controllers\Admin\Payments\Settlements;

use App\Http\Controllers\Controller;
use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Services\Payments\Settlements\ClaimsOnPayments;
use App\Services\Payments\Settlements\DifferenceBook;
use App\Services\Payments\Settlements\Enums\DifferenceReason;
use App\Services\Payments\Settlements\NotSettled;
use App\Services\Payments\Settlements\Panel\ChoicesOfSettlements;
use App\Services\Payments\Settlements\Panel\SettlementList;
use App\Services\Payments\Settlements\Panel\SettlementQuestion;
use App\Services\Payments\Settlements\Panel\SettlementsInSight;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What does not agree, why, and who agreed to it. Nothing here makes an entry. */
class SettlementDifferenceController extends Controller
{
    private const A_PAGE = 30;

    public function __construct(private readonly SettlementsInSight $sight, private readonly SettlementList $list, private readonly DifferenceBook $book)
    {
    }

    public function index(Request $request, ChoicesOfSettlements $choices): View
    {
        abort_unless($this->sight->isOpen(), 404);
        $asked = SettlementQuestion::of($request);
        $isOver = $request->query('show') === 'over';

        return view('admin-views.payment-settlements.differences', [
            'asked' => $asked,
            'isOver' => $isOver,
            'differences' => $this->list->differences($asked, isOver: $isOver)->with(['item', 'account', 'proposer', 'approver', 'responsible'])->orderBy('since')->orderBy('id')->paginate(self::A_PAGE)->withQueryString(),
            'choices' => $choices,
            'markets' => $this->sight->names(),
            'sight' => $this->sight,
        ]);
    }

    public function explain(Request $request, string $difference): RedirectResponse
    {
        $row = $this->find($difference);
        $told = $request->validate(['reason' => ['required', Rule::enum(DifferenceReason::class)], 'note' => ['required', 'string', 'max:500']]);

        return $this->answer(fn () => $this->book->explain(difference: $row, reason: DifferenceReason::from($told['reason']), note: $told['note'], responsible: null, by: auth('admin')->id()), translate('another_person_looks_at_it_now'));
    }

    public function follow(string $difference): RedirectResponse
    {
        $row = $this->find($difference);

        return $this->answer(fn () => $this->book->follow(difference: $row, by: auth('admin')->id()), translate('you_follow_it_now'));
    }

    public function claim(Request $request, ClaimsOnPayments $claims, string $payment): RedirectResponse
    {
        abort_unless($this->sight->isOpen(), 404);
        $item = $this->sight->narrow(PaymentSettlementItem::query())->findOrFail($payment);
        abort_unless($this->sight->mayDecide($item->market), 403);
        $told = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,12}(\.\d{1,3})?$/'], 'note' => ['required', 'string', 'max:500']]);

        return $this->answer(fn () => $claims->write(item: $item, amount: (string) $told['amount'], note: $told['note'], by: auth('admin')->id()), translate('the_claim_is_written_down_and_no_money_moved'));
    }

    public function agree(string $difference): RedirectResponse
    {
        $row = $this->find($difference);

        return $this->answer(fn () => $this->book->agree(difference: $row, by: auth('admin')->id()), translate('the_difference_is_agreed_to_and_stays_in_sight'));
    }

    public function doubt(string $difference): RedirectResponse
    {
        $row = $this->find($difference);

        return $this->answer(fn () => $this->book->doubt(difference: $row, by: auth('admin')->id()), translate('the_difference_is_open_again'));
    }

    private function find(string $difference): PaymentSettlementDifference
    {
        abort_unless($this->sight->isOpen(), 404);
        $row = $this->sight->narrow(PaymentSettlementDifference::query())->findOrFail($difference);
        abort_unless($this->sight->mayDecide($row->market), 403);

        return $row;
    }

    private function answer(callable $step, string $done): RedirectResponse
    {
        try {
            $step();
            ToastMagic::success($done);
        } catch (NotSettled $refusal) {
            ToastMagic::warning($refusal->getMessage());
        }

        return back();
    }
}
