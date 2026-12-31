<?php

namespace App\Http\Controllers\Admin\Order;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Services\Documents\PapersOfOrders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The invoices, packing slips or parcel labels of the orders that were ticked in the list, in one file. */
class OrderPapersController extends Controller
{
    public function __construct(private readonly OrderRepositoryInterface $orders, private readonly PapersOfOrders $papers)
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function show(Request $request): Response
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(PapersOfOrders::KINDS)],
            'ids' => ['required', 'array', 'max:' . PapersOfOrders::MOST],
            'ids.*' => ['integer', 'min:1'],
        ]);
        $orders = $this->orders->getListWhereIn(orderBy: ['id' => 'asc'], whereIn: ['id' => $asked['ids']], relations: PapersOfOrders::RELATIONS, dataLimit: 'all');
        abort_if($orders->isEmpty(), 404);

        return response($this->papers->pdf(kind: $asked['kind'], orders: $orders), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $asked['kind'] . '-' . now()->format('Y-m-d') . '.pdf"',
        ]);
    }
}
