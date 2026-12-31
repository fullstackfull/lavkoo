<?php

namespace App\Http\Controllers\Admin\Order;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\OrderStaffNote;
use App\Services\Orders\NotesOfTheStaff;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Writes a word of the staff on an order. */
class OrderStaffNoteController extends Controller
{
    public function __construct(private readonly OrderRepositoryInterface $orders, private readonly NotesOfTheStaff $notes)
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function store(Request $request): RedirectResponse
    {
        $written = $request->validate([
            'order_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in(OrderStaffNote::KINDS)],
            'note' => ['nullable', 'required_if:kind,' . OrderStaffNote::NOTE, 'string', 'max:500'],
        ]);
        abort_if(!$this->notes->areKept() || !$this->orders->getFirstWhere(params: ['id' => $written['order_id']]), 404);

        $this->notes->write(orderId: (int) $written['order_id'], kind: $written['kind'], note: $written['note'] ?? null, by: auth('admin')->user());
        ToastMagic::success(translate('your_note_is_on_the_order'));

        return redirect()->to(route('admin.orders.details', ['id' => $written['order_id']]) . '#staff-notes');
    }
}
