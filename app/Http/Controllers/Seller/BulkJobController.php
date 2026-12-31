<?php

namespace App\Http\Controllers\Seller;

use App\Models\SellerBulkJob;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** What was changed of many goods at once and what became of it, read as in the seller's app. Asking for such a change is not done here. */
class BulkJobController extends SellerCenterController
{
    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    public function index(Request $request): View
    {
        $jobs = Schema::hasTable('seller_bulk_jobs')
            ? SellerBulkJob::forSeller($this->sellerId($request))->orderByDesc('id')->paginate($this->rowsOfAPage($request))->withQueryString()
            : null;

        return view('seller-views.bulk-jobs.index', [
            'jobs' => $jobs,
            'shown' => $this->held($request, fn () => collect($jobs?->items())->reject($this->isOutOfReach(...))),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $job = Schema::hasTable('seller_bulk_jobs') ? SellerBulkJob::forSeller($this->sellerId($request))->find($id) : null;
        abort_if($job === null || $this->held($request, fn (): bool => $this->isOutOfReach($job)), 404);

        return view('seller-views.bulk-jobs.show', ['job' => $job]);
    }

    /** A job belongs to the markets of the products it names: whoever may not see one of them may not read the list that carries its name. */
    private function isOutOfReach(SellerBulkJob $job): bool
    {
        return $this->markets->anyProductOutsideTheGrant($job->input['product_ids'] ?? []);
    }
}
