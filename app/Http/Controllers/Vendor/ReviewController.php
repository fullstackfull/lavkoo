<?php

namespace App\Http\Controllers\Vendor;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\ReviewReplyRepositoryInterface;
use App\Contracts\Repositories\ReviewRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\ViewPaths\Vendor\Review;
use App\Exports\CustomerReviewListExport;
use App\Http\Controllers\BaseController;
use App\Services\Marketplace\CustomersASellerMayServe;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReviewController extends BaseController
{
    /**
     * @param ReviewRepositoryInterface $reviewRepo
     * @param ProductRepositoryInterface $productRepo
     * @param CustomerRepositoryInterface $customerRepo
     * @param VendorRepositoryInterface $vendorRepo
     * @param ReviewReplyRepositoryInterface $reviewReplyRepo
     */
    public function __construct(
        private readonly ReviewRepositoryInterface      $reviewRepo,
        private readonly ProductRepositoryInterface     $productRepo,
        private readonly CustomerRepositoryInterface    $customerRepo,
        private readonly VendorRepositoryInterface      $vendorRepo,
        private readonly ReviewReplyRepositoryInterface $reviewReplyRepo,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $customers = $this->customerRepo->getCustomerNameList(request: $request, servedBySeller: app(CustomersASellerMayServe::class)->panelSeller())->filter(function ($customer) {
                return $customer['id'] != 0 && $customer['text'] !== 'Walk-In Customer';
            })->values()->toArray();
        $asked = $this->whatIsAskedOfTheReviews(request: $request);
        $reviews = $this->reviewRepo->getListWhereIn(
            ...$asked,
            globalScope: false,
            orderBy: ['id' => 'desc'],
            relations: ['product', 'customer', 'reply'],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $countOf = fn (array $narrowed): array => $this->reviewRepo->countByRating(...array_replace($asked, ['filters' => array_replace($asked['filters'], $narrowed)]));

        $products = $this->productRepo->getListWithScope(
            filters: ['seller_id' => $vendorId, 'added_by' => 'seller', 'has_reviews' => true],
            whereNotIn:['request_status' => [0,2]],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );

        $product = $request['product_id'] ? $this->productRepo->getFirstWhere(params: ['id' => $request['product_id'], 'user_id' => $vendorId, 'added_by' => 'seller']) : null;
        $customer = $this->customerOfTheFilter(request: $request, everybody: 'all');
        return view(Review::INDEX[VIEW], [
            'reviews' => $reviews,
            'stars' => $countOf(['rating' => null]),
            'waiting' => array_sum($countOf(['is_answered' => false, 'status' => null])),
            'hidden' => array_sum($countOf(['status' => 0, 'is_answered' => null])),
            'products' => $products,
            'product' => $product,
            'customer' => $customer,
            'from' => $request['from'],
            'to' => $request['to'],
            'customer_id' => $request['customer_id'],
            'product_id' => $request['product_id'],
            'status' => $request['status'],
            'searchValue' => $request['searchValue'],
            'customers' => $customers,
        ]);
    }

    /**
     * @param string|int $id
     * @param string|int $status
     * @return JsonResponse
     */
    public function updateStatus(string|int $id, string|int $status): JsonResponse
    {
        $review = $this->getOwnReview(id: $id);
        if (!$review) {
            return response()->json(['status' => 0, 'message' => translate('review_not_found')], 404);
        }
        $this->reviewRepo->update(id: $review['id'], data: ['status' => $status]);
        return response()->json([
            'status' => 1,
            'message' => translate('review_status_updated_successfully.')
        ]);
    }

    /**
     * @param Request $request
     * @return BinaryFileResponse|RedirectResponse
     */
    public function exportList(Request $request): BinaryFileResponse|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $reviews = $this->reviewRepo->getListWhereIn(
            ...$this->whatIsAskedOfTheReviews(request: $request),
            globalScope: false,
            orderBy: ['id' => 'desc'],
            relations: ['product', 'customer'],
            dataLimit: 'all',
        );
        $data = [
            'data-from' => 'vendor',
            'vendor' => $vendor,
            'reviews' => $reviews,
            'product_name' => $request->has('product_id') ? ($this->productRepo->getFirstWhere(params: ['id' => $request['product_id'], 'user_id' => $vendorId, 'added_by' => 'seller'])['name'] ?? translate('product_not_found')) : "all_products",
            'customer_name' => $this->customerOfTheFilter(request: $request, everybody: 'all_customers')
                ?? ['f_name' => translate('no_customer_found'), 'l_name' => ''],
            'from' => $request['from'],
            'to' => $request['to'],
            'status' => $request['status'],
            'key' => $request['searchValue'],
        ];
        return Excel::download(new CustomerReviewListExport($data), 'Product-Review-List.xlsx');
    }

    /**
     * What the list was asked, for the list, for the figures beside it and for the sheet that is taken of it: the reviews of this shop's own goods and
     * never what a courier was given.
     *
     * @return array{searchValue: string|null, filters: array<string, mixed>, whereInFilters: array<string, list<int>>, nullFields: list<string>}
     */
    private function whatIsAskedOfTheReviews(Request $request): array
    {
        $vendorId = auth('seller')->id();
        $searchValue = requestString('searchValue') ?: null;

        return [
            'searchValue' => $searchValue,
            'filters' => [
                'product_user_id' => $vendorId,
                'product_id' => $request['product_id'],
                'customer_id' => $request['customer_id'],
                'status' => $request['status'],
                'from' => $request['from'],
                'to' => $request['to'],
                'rating' => in_array((int) requestString('rating'), range(1, 5), true) ? (int) requestString('rating') : null,
                'is_answered' => requestString('answer') === 'waiting' ? false : null,
            ],
            'whereInFilters' => $searchValue === null ? [] : [
                'product_id' => $this->productRepo->getListWhere(searchValue: $searchValue, filters: ['added_by' => 'seller', 'seller_id' => $vendorId], dataLimit: 'all')->pluck('id')->toArray(),
                'customer_id' => $this->customerRepo->getListWhere(searchValue: $searchValue, dataLimit: 'all')->pluck('id')->toArray(),
            ],
            'nullFields' => ['delivery_man_id'],
        ];
    }

    /** Whose reviews the screen is filtered by, or its own word for everybody. A customer this shop may not be shown is not found. */
    private function customerOfTheFilter(Request $request, string $everybody): Model|string|null
    {
        if (in_array($request['customer_id'], [null, 'all'], true)) {
            return $everybody;
        }

        return $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']], servedBySeller: auth('seller')->id());
    }

    /**
     * `vendor_review_reply_status` is the operator's switch for whether a seller may answer a review at all. Both screens that offer the reply
     * -- this panel's list and the product's own page -- hide the button behind it, and the customer app is handed the same flag by the
     * configuration answer; nothing on the server read it, so a posted form reached the website and the app, which render `review->reply`
     * whatever the switch says. Read exactly as the views read it: `getWebConfig()` answers null for a setting with no row, which is off.
     *
     * The reply text itself was required by nothing, where the admin's twin refuses an empty one -- and `updateOrInsert()` writes the empty
     * value OVER a reply already filed, so a second, empty submit erased the answer the seller had written.
     */
    public function addReviewReply(Request $request): RedirectResponse
    {
        if (!getWebConfig(name: 'vendor_review_reply_status')) {
            ToastMagic::error(translate('access_Denied'));
            return back();
        }

        if (!$this->getOwnReview(id: $request['review_id'])) {
            ToastMagic::error(translate('review_not_found'));
            return back();
        }

        if (!$request->filled('reply_text')) {
            ToastMagic::error(translate('reply_text_is_required') . '!');
            return back();
        }

        $this->reviewReplyRepo->updateOrInsert(params: [
            'review_id' => $request['review_id'],
            'added_by' => 'seller',
            'added_by_id' => auth('seller')->id()
        ], data: [
            'reply_text' => $request['reply_text'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return back();
    }

    private function getOwnReview(string|int|null $id): ?Model
    {
        return $this->reviewRepo->getFirstWhereHas(
            params: ['id' => $id],
            whereHas: 'product',
            whereHasFilters: ['added_by' => 'seller', 'user_id' => auth('seller')->id()],
        );
    }
}
