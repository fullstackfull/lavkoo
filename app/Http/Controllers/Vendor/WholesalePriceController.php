<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\WholesaleGroup;
use App\Services\Wholesale\WholesaleOfASeller;
use App\Services\Wholesale\WholesalePriceList;
use App\Services\Wholesale\WholesaleSettings;
use App\Traits\WritesWholesalePrices;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\Response;

/** What the groups of the shop pay for the goods of one seller, written by that seller where the administration lets sellers do so. */
class WholesalePriceController extends Controller
{
    use WritesWholesalePrices;

    public function __construct(private readonly WholesaleOfASeller $wholesale)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        abort_unless(app(WholesaleSettings::class)->sellersMaySetThem(), Response::HTTP_NOT_FOUND);

        return parent::callAction($method, $parameters);
    }

    public function index(): View
    {
        return view('vendor-views.wholesale.index', ['groups' => $this->wholesale->groups(sellerId: $this->sellerId())->get()]);
    }

    public function show(WholesalePriceList $prices, int $group): View
    {
        $group = $this->group(id: $group);

        return view('vendor-views.wholesale.group', [
            'group' => $group,
            'sellerId' => $this->sellerId(),
            'list' => $prices,
            'products' => $prices->page(group: $group, sellerId: $this->sellerId(), words: requestString('search')),
        ]);
    }

    protected function sellerId(): int
    {
        return (int) auth('seller')->id();
    }

    protected function group(int $id): WholesaleGroup
    {
        return $this->wholesale->groups(sellerId: $this->sellerId())->findOrFail($id);
    }
}
