<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Exceptions\TheChangeWasNotTheOneSeenException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeProductsToStaffCountries;
use App\Models\ProductChange;
use App\Services\Marketplace\ProductReview\ProductChangeReview;
use App\Services\Marketplace\ProductReview\TheChangeBesideTheProduct;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the sellers want to be different on products that are already approved: the queue, both sides beside each other, and the answer. */
class ProductChangeController extends Controller
{
    public function __construct(private readonly ProductChangeReview $review, private readonly TheChangeBesideTheProduct $beside)
    {
        $this->middleware(ScopeProductsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        return view('admin-views.marketplace.product-changes.index', $this->beside->queue(state: $request->input('state')));
    }

    public function show(int $product, int $change): View
    {
        $change = $this->change(product: $product, change: $change);

        return view('admin-views.marketplace.product-changes.show', $this->beside->of($change) + ['change' => $change, 'seen' => $this->review->mark($change)]);
    }

    public function accept(Request $request, int $product, int $change): RedirectResponse
    {
        $request->validate(['seen' => 'required|string|size:64']);

        return $this->answered(fn () => $this->review->accept($this->change(product: $product, change: $change), $request->input('seen')), translate('the_change_is_on_sale_now'));
    }

    public function refuse(Request $request, int $product, int $change): RedirectResponse
    {
        $request->validate(['seen' => 'required|string|size:64', 'reason' => 'required|string|max:500'], ['reason.required' => translate('write_why_so_that_the_seller_can_put_it_right')]);

        return $this->answered(fn () => $this->review->refuse($this->change(product: $product, change: $change), $request->input('seen'), strip_tags((string) $request->input('reason'))), translate('the_seller_was_told_why_the_product_stays_as_it_was'));
    }

    private function answered(Closure $answer, string $said): RedirectResponse
    {
        try {
            $answer();
        } catch (TheChangeWasNotTheOneSeenException) {
            return back()->withInput()->withErrors(['seen' => translate('this_change_is_not_the_one_you_were_looking_at_look_again')]);
        }
        ToastMagic::success($said);

        return redirect()->route('admin.marketplace.product-changes.index');
    }

    /** A product out of the countries of an employee is answered like one that does not exist. */
    private function change(int $product, int $change): ProductChange
    {
        return ProductChange::query()->where('product_id', $product)->whereHas('product')->with(['product.translations', 'seller.shop'])->findOrFail($change);
    }
}
