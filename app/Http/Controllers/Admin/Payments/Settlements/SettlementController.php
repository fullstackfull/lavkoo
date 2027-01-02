<?php

namespace App\Http\Controllers\Admin\Payments\Settlements;

use App\Http\Controllers\Controller;
use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Services\Payments\Settlements\Panel\ChoicesOfSettlements;
use App\Services\Payments\Settlements\Panel\SettlementList;
use App\Services\Payments\Settlements\Panel\SettlementQuestion;
use App\Services\Payments\Settlements\Panel\SettlementsInSight;
use App\Services\Payments\Settlements\StandingOfPayments;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** What each payment should bring beside what the provider, the bank and Odoo say of it. It reads. */
class SettlementController extends Controller
{
    private const A_PAGE = 30;

    public function __construct(private readonly SettlementsInSight $sight, private readonly SettlementList $list, private readonly StandingOfPayments $standings)
    {
    }

    public function index(Request $request, ChoicesOfSettlements $choices): View
    {
        abort_unless($this->sight->isOpen(), 404);
        $asked = SettlementQuestion::of($request);
        $payments = $this->list->payments($asked)->with(['account', 'differences' => static fn ($rows) => $rows->whereNotNull('in_force')->with('responsible')])->latest('happened_on')->latest('id')->paginate(self::A_PAGE)->withQueryString();

        return view('admin-views.payment-settlements.index', [
            'asked' => $asked,
            'payments' => $payments,
            'standings' => $this->standings->of($payments->getCollection()),
            'sums' => $this->list->sums($asked),
            'open' => $this->list->differences(new SettlementQuestion())->count(),
            'choices' => $choices,
            'markets' => $this->sight->names(),
        ]);
    }

    public function show(string $payment, ChoicesOfSettlements $choices): View
    {
        abort_unless($this->sight->isOpen(), 404);
        $item = $this->sight->narrow(PaymentSettlementItem::query())->with(['account', 'profile', 'parent', 'children'])->findOrFail($payment);

        return view('admin-views.payment-settlements.show', [
            'item' => $item,
            'standing' => $this->standings->of($item->newCollection([$item]))[$item->id],
            'differences' => $item->differences()->with(['proposer', 'approver', 'responsible'])->latest('id')->get(),
            'about' => PaymentSettlementDifference::query()->whereNotNull('in_force')->where('about', PaymentSettlementDifference::ABOUT_TRANSFER)->whereIn('about_key', $item->shares->pluck('transfer_key'))->get(),
            'company' => $choices->companies()[$item->company_id] ?? null,
            'market' => $this->sight->names()[$item->market] ?? $item->market,
            'mayDecide' => $this->sight->mayDecide($item->market),
        ]);
    }
}
