<?php

namespace App\Http\Controllers\Admin\Product;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeProductsToStaffCountries;
use App\Models\ArchivedProduct;
use App\Services\Catalog\ProductArchive;
use App\Services\Staff\StaffCountryScope;
use App\Enums\PagedList;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;

/** The products that were deleted after they had been sold, and the way back for one of them. */
class ProductArchiveController extends Controller
{
    public function __construct()
    {
        $this->middleware(ScopeProductsToStaffCountries::class);
    }

    public function index(): View
    {
        $searchValue = requestString('searchValue');
        $archived = $this->ofTheEmployeesCountries()
            ->when($searchValue !== '', static fn (Builder $query): Builder => $query->where(static fn (Builder $named): Builder => $named->where('name', 'like', "%{$searchValue}%")->orWhere('code', 'like', "%{$searchValue}%")))
            ->latest('id')->paginate(PagedList::sizeOrTheShopsDefault())->withQueryString();

        return view('admin-views.product.archive', compact('archived', 'searchValue'));
    }

    public function restore(string $archived, ProductArchive $archive): RedirectResponse
    {
        $kept = $this->ofTheEmployeesCountries()->whereKey((int) $archived)->firstOrFail();
        $refusal = $archive->restore(kept: $kept);
        if ($refusal !== null) {
            ToastMagic::error(translate($refusal));

            return back();
        }

        ToastMagic::success(translate('the_product_is_back_and_still_hidden'));

        return redirect()->route('admin.products.view', ['addedBy' => $kept->seller_id === null ? 'in-house' : 'vendor', 'id' => $kept->product_id]);
    }

    private function ofTheEmployeesCountries(): Builder
    {
        $scope = app(StaffCountryScope::class);

        return ArchivedProduct::query()->when($scope->restricts(), static fn (Builder $query): Builder => $query->whereIn('storefront_country', $scope->boundCountries() ?? []));
    }
}
