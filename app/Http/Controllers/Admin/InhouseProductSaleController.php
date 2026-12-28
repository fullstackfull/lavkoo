<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Services\Panel\OrderOfAList;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use App\Services\Reports\WhatOurOwnShopSold;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class InhouseProductSaleController extends BaseController
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepo,
        private readonly ProductRepositoryInterface  $productRepo,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $categories = $this->categoryRepo->getListWhere(filters: ['parent_id' => 0], dataLimit: 'all');
        $sorting = OrderOfAList::asked(request: $request, columns: ['sold' => ['pieces_delivered', OrderOfAList::FIGURES]]);
        $products = $this->productRepo->getListWhere(
            orderBy: $sorting->orderBy(otherwise: []),
            filters: ['added_by'=>'in_house', 'category_id'=>$request['category_id']],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $sold = WhatOurOwnShopSold::counted();

        return view('admin-views.report.inhouse-product-sale', compact('categories', 'products', 'sold', 'sorting'));
    }
}
