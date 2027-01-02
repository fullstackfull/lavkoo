<?php

namespace App\Http\Controllers\Admin\Wholesale;

use App\Enums\PagedList;
use App\Http\Requests\Admin\Wholesale\WholesaleGroupRequest;
use App\Models\WholesaleGroup;
use App\Services\Reports\ReportWindow;
use App\Services\Wholesale\WholesaleGroups;
use App\Services\Wholesale\WholesalePriceList;
use App\Services\Wholesale\WholesaleRefusedException;
use App\Services\Wholesale\WholesaleReport;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** The groups of customers who buy at prices of their own. */
class WholesaleGroupController extends WholesalePages
{
    public function __construct(private readonly WholesaleGroups $groups)
    {
        parent::__construct();
    }

    public function index(WholesaleReport $report): View
    {
        return $this->page(name: 'index', with: [
            'groups' => WholesaleGroup::query()->withCount(['members', 'prices'])->orderByDesc('is_active')->orderBy('name')->get(),
            'sold' => $report->of(window: ReportWindow::make(type: ReportWindow::THIS_MONTH)),
            'words' => $this->groups,
            'countries' => $this->groups->countriesToChoose(),
        ]);
    }

    public function show(WholesalePriceList $prices, int $group): View
    {
        $group = WholesaleGroup::query()->findOrFail($group);

        return $this->page(name: 'group', with: [
            'group' => $group,
            'words' => $this->groups,
            'list' => $prices,
            'products' => $prices->page(group: $group, sellerId: null, words: requestString('search')),
            'members' => $group->members()->with('customer')->latest('id')->paginate(perPage: PagedList::sizeOrTheShopsDefault(), pageName: 'members')->withQueryString(),
        ]);
    }

    public function store(WholesaleGroupRequest $request): RedirectResponse
    {
        try {
            $group = $this->groups->save(typed: $request->validated());
        } catch (WholesaleRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back()->withInput();
        }
        ToastMagic::success(translate('the_group_is_there_now_give_it_its_prices'));

        return redirect()->route('admin.wholesale.groups.show', $group->id);
    }

    public function update(WholesaleGroupRequest $request, int $group): RedirectResponse
    {
        $group = WholesaleGroup::query()->findOrFail($group);

        return $this->done(act: fn (): WholesaleGroup => $this->groups->save(typed: $request->validated(), group: $group), said: 'saved_and_no_order_that_is_there_changes');
    }

    public function delete(int $group): RedirectResponse
    {
        $group = WholesaleGroup::query()->findOrFail($group);
        try {
            $this->groups->delete(group: $group);
        } catch (WholesaleRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back();
        }
        ToastMagic::success(translate('the_group_is_deleted'));

        return redirect()->route('admin.wholesale.index');
    }
}
