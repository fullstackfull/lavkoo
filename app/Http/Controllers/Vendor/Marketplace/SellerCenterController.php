<?php

namespace App\Http\Controllers\Vendor\Marketplace;

use App\Http\Controllers\BaseController;
use App\Services\Marketplace\SellerCenterService;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The Seller Center hub (Phase 3, Stage A) — one page assembling the seller's verification,
 * performance, finance and SLA standing. Identity always from auth('seller').
 */
class SellerCenterController extends BaseController
{
    public function __construct(
        private readonly SellerCenterService $center,
        private readonly VendorLedger $ledger,
    ) {
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $sellerId = auth('seller')->id();

        return view('vendor-views.marketplace.seller-center', [
            'overview' => $this->center->overview($sellerId),
            // The overview withholds the figures of an account of two currencies. Its page prints each currency's own rather than a zero (K-04.2).
            'account' => $this->ledger->balancesByCurrency($sellerId),
        ]);
    }
}
