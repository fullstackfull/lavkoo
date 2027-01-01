<?php

namespace App\Http\Controllers\Admin\Wholesale;

use App\Enums\PagedList;
use App\Models\WholesaleGroup;
use App\Models\WholesaleRequest;
use App\Services\Wholesale\WholesaleDoor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The businesses that ask to buy at wholesale prices. */
class WholesaleRequestController extends WholesalePages
{
    public function __construct(private readonly WholesaleDoor $door)
    {
        parent::__construct();
    }

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), WholesaleRequest::STATUSES, true) ? $request->query('status') : WholesaleRequest::WAITING;

        return $this->page(name: 'requests', with: [
            'requests' => WholesaleRequest::query()->where('status', $status)->with(['customer', 'group'])->orderBy('id', $status === WholesaleRequest::WAITING ? 'asc' : 'desc')->paginate(PagedList::sizeOrTheShopsDefault())->withQueryString(),
            'counts' => WholesaleRequest::query()->toBase()->selectRaw('status, count(*) as many')->groupBy('status')->pluck('many', 'status'),
            'status' => $status,
            'groups' => WholesaleGroup::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'storefront_country']),
        ]);
    }

    public function accept(Request $request, int $asked): RedirectResponse
    {
        $request->validate(['group_id' => ['required', 'integer'], 'answer' => ['nullable', 'string', 'max:' . WholesaleDoor::LONGEST_NOTE]]);
        $group = WholesaleGroup::query()->findOrFail($request->integer('group_id'));

        return $this->done(
            act: fn () => $this->door->accept(requestId: $asked, group: $group, adminId: $this->employee()->id, answer: $request->input('answer')),
            said: 'this_customer_buys_at_the_prices_of_the_group_now',
        );
    }

    public function refuse(Request $request, int $asked): RedirectResponse
    {
        $request->validate(['answer' => ['nullable', 'string', 'max:' . WholesaleDoor::LONGEST_NOTE]]);

        return $this->done(act: fn () => $this->door->refuse(requestId: $asked, adminId: $this->employee()->id, answer: $request->input('answer')), said: 'the_customer_reads_the_answer_in_their_account');
    }
}
