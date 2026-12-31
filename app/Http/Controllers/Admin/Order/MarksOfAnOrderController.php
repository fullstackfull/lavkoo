<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\Order;
use App\Services\Orders\MarksOfAnOrder;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MarksOfAnOrderController extends Controller
{
    public function __construct(private readonly MarksOfAnOrder $marks)
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(MarksOfAnOrder::DECISIONS)]])['decision'];
        $this->marks->decide(order: Order::query()->findOrFail($id), decision: $decision);
        ToastMagic::success(translate('it_is_written_down'));

        return redirect()->route('admin.orders.details', ['id' => $id]);
    }
}
