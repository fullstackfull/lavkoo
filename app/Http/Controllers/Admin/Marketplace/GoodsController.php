<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Services\Marketplace\GoodsByNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Finds a product by its name for the forms of the marketplace desk that keep it by its number. Reads only, and only the products of the employee's own countries. */
class GoodsController extends Controller
{
    private const MOST = 8;

    public function __construct()
    {
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function find(Request $request): JsonResponse
    {
        $words = $request->query('q');

        return response()->json(['goods' => GoodsByNumber::meantBy(words: is_string($words) ? mb_substr($words, 0, 100) : '', most: self::MOST)]);
    }
}
