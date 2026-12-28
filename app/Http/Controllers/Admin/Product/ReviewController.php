<?php

namespace App\Http\Controllers\Admin\Product;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\ReviewReplyRepositoryInterface;
use App\Contracts\Repositories\ReviewRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\ViewPaths\Admin\Review;
use App\Exports\CustomerReviewListExport;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\Product;
use App\Models\Review as CustomerReview;
use App\Services\Catalog\ReviewsOfShops;
use App\Services\Staff\PickerChoices;
use App\Services\Staff\StaffCustomerPickers;
use App\Traits\InHouseTrait;
use App\Utils\Helpers;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReviewController extends BaseController
{
    use InHouseTrait;

    /** The platform answers for its own goods; the goods of a shop are answered by the shop. */
    private const WAITS_FOR_AN_ANSWER = ['is_answered' => false, 'product_user_id' => '0'];

    public function __construct(
        private readonly PickerChoices $pickerChoices,
        private readonly ReviewRepositoryInterface      $reviewRepo,
        private readonly ProductRepositoryInterface     $productRepo,
        private readonly CustomerRepositoryInterface    $customerRepo,
        private readonly ReviewReplyRepositoryInterface $reviewReplyRepo,
        private readonly VendorRepositoryInterface      $vendorRepo,
        private readonly ShopRepositoryInterface        $shopRepo,
        private readonly StaffCustomerPickers           $customerPickers,
    )
    {
        // Slice 5 of the staff country scopes (GCC-14c): a review is about one product, so a restricted employee reads, exports,
        // publishes and replies to only the reviews of their own countries' products. Inert while the switch is off.
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $asked = $this->whatIsAskedOfTheReviews(request: $request);
        $reviews = $this->reviewRepo->getListWhereIn(
            ...$asked,
            globalScope: false,
            orderBy: ['id' => 'desc'],
            relations: ['product.seller.shop', 'customer', 'reply', 'order.details'],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $countOf = fn (array $narrowed): array => $this->reviewRepo->countByRating(...array_replace($asked, ['filters' => array_replace($asked['filters'], $narrowed)]));

        return view('admin-views.reviews.list', [
            'reviews' => $reviews,
            'stars' => $countOf(['rating' => null]),
            'waiting' => array_sum($countOf(self::WAITS_FOR_AN_ANSWER + ['status' => null])),
            'hidden' => array_sum($countOf(['status' => 0, 'is_answered' => null])),
            'products' => $this->productRepo->getListWithScope(
                filters: ['has_reviews' => true],
                relations: ['category', 'brand', 'seller'],
                dataLimit: PagedList::sizeOrTheShopsDefault()
            ),
            'shopList' => $this->shopsWithTheirReviews(),
            'product' => $request['product_id'] ? $this->productRepo->getFirstWhere(params: ['id' => $request['product_id']]) : null,
            'vendor' => $request['vendor_id'] ? $this->shopRepo->getFirstWhere(params: ['seller_id' => $request['vendor_id'], 'author_type' => 'vendor']) : null,
            'from' => $request['from'],
            'to' => $request['to'],
            'customer_id' => $request['customer_id'],
            'vendor_id' => $request['vendor_id'],
            'product_id' => $request['product_id'],
            'status' => $request['status'],
            'searchValue' => $request['searchValue'],
            'customers' => $this->pickerChoices->customers(request: $request, list: CustomerReview::class, chosen: $request['customer_id'], everybody: ['id' => 'all', 'text' => translate('All_Customer')]),
        ]);
    }

    /**
     * What the list was asked, for the list, for the figures over it and for the sheet that is taken of it. What a courier was given is not among the
     * reviews of the goods.
     *
     * @return array{searchValue: string|null, filters: array<string, mixed>, whereInFilters: array<string, list<int>>, nullFields: list<string>}
     */
    private function whatIsAskedOfTheReviews(Request $request): array
    {
        $filters = [
            'product_id' => $request['product_id'],
            'customer_id' => $request['customer_id'],
            'status' => $request['status'],
            'from' => $request['from'],
            'to' => $request['to'],
            'rating' => in_array((int) requestString('rating'), range(1, 5), true) ? (int) requestString('rating') : null,
        ];
        if ($request['vendor_id'] != null) {
            $filters['product_user_id'] = $request['vendor_id'];
            $filters['added_by'] = $request['vendor_id'] == 0 ? 'in_house' : 'seller';
        }
        if (requestString('answer') === 'waiting') {
            $filters = array_replace($filters, self::WAITS_FOR_AN_ANSWER);
        }

        $searchValue = requestString('searchValue') ?: null;

        return [
            'searchValue' => $searchValue,
            'filters' => $filters,
            'whereInFilters' => $searchValue === null ? [] : [
                'product_id' => $this->productRepo->getListWhere(searchValue: $searchValue, dataLimit: 'all')->pluck('id')->toArray(),
                'customer_id' => $this->customerRepo->getListWhere(searchValue: $searchValue, dataLimit: 'all')->pluck('id')->toArray(),
            ],
            'nullFields' => ['delivery_man_id'],
        ];
    }

    /** The platform's own shop first, then the shops of the sellers. */
    private function shopsWithTheirReviews(?string $searchValue = null): Collection
    {
        $platform = getInHouseShopConfig();
        $isAskedFor = $searchValue === null || str_contains(mb_strtolower((string) $platform->name), mb_strtolower($searchValue));
        $shops = $this->shopRepo->getListWhere(searchValue: $searchValue, filters: ['author_type' => 'vendor'], dataLimit: 'all');

        return ReviewsOfShops::writtenOn(shops: $isAskedFor ? $shops->prepend($platform) : $shops);
    }

    public function searchVendor(Request $request): JsonResponse
    {
        $shopList = $this->shopsWithTheirReviews(searchValue: requestString('searchValue') ?: null);

        return response()->json([
            'result' => view('admin-views.reviews._review-vendors', [
                'shopList' => $shopList,
            ])->render(),
            'count' => count($shopList),
        ]);
    }


    /**
     * The screen's publish switch. The refusal is 200 with `status` 0 and not the vendor twin's 404, because that is the contract the panel's
     * `.no-reload-form` forms share: their shared handler was written with a `success` callback and nothing else, so a non-2xx answer showed
     * the operator nothing at all. A falsy `status` is how it is told a 200 is a refusal, and the handler now reads it.
     */
    public function updateStatus(Request $request): RedirectResponse|JsonResponse
    {
        $review = $this->reviewRepo->getFirstWhere(params: ['id' => $request['id']]);
        if (!$review) {
            if ($request->ajax()) {
                return response()->json(['status' => 0, 'message' => translate('review_not_found')]);
            }
            ToastMagic::error(translate('review_not_found'));
            return back();
        }

        $this->reviewRepo->update(id: $review['id'], data: ['status' => $request['status'] ?? 0]);

        if ($request->ajax()) {
            return response()->json([
                'status' => 1,
                'message' => translate('review_status_updated.')
            ]);
        }
        ToastMagic::success(translate('review_status_updated.'));
        return back();
    }

    public function exportList(Request $request): BinaryFileResponse|RedirectResponse
    {
        $reviews = $this->reviewRepo->getListWhereIn(
            ...$this->whatIsAskedOfTheReviews(request: $request),
            globalScope: false,
            orderBy: ['id' => 'desc'],
            relations: ['product.seller.shop', 'customer'],
            dataLimit: 'all',
        );
        $data = [
            'data-from' => 'admin',
            'reviews' => $reviews,
            'product_name' => $request->has('product_id') ? ($this->productRepo->getFirstWhere(params: ['id' => $request['product_id']])['name'] ?? translate('product_not_found')) : "all_products",
            'customer_name' => $request->has('customer_id') && $request->has('customer_id') != 'all' ? $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']]) : "all_customers",
            'from' => $request['from'],
            'to' => $request['to'],
            'status' => $request['status'],
            'key' => $request['searchValue'],
        ];
        return Excel::download(new CustomerReviewListExport($data), 'Customer-Review-List.xlsx');
    }

    public function getCustomerList(Request $request): JsonResponse
    {
        // The repository method is getCustomerNameList(); getCustomerList() has never existed on it,
        // so the customer filter on the reviews page answered 500 on every keystroke. Same call the
        // working Admin\Customer\CustomerController makes.
        $data = $this->customerRepo->getCustomerNameList(request: $request);
        return response()->json($data);
    }

    public function search(Request $request): JsonResponse
    {
        $products = $this->productRepo->getListWithScope(
            searchValue: requestString('name') ?: null,
            scope: 'active',
            relations: ['category', 'brand', 'seller.shop'],
            dataLimit: 'all');
        return response()->json([
            'result' => view('admin-views.partials._search-product', compact('products'))->render(),
        ]);
    }

    /**
     * `ReviewReplyRepository::updateOrInsert()` runs the statement and answers a hard-coded `true`, and `review_replies.review_id` carries no
     * foreign key, so the review has to be read here or a posted id that matches nothing files a reply keyed to nothing.
     *
     * The rule was `required_without_all:attachments`, and `attachments` is posted by no form, stored in no column and named nowhere else in
     * this application: it read as `required` for the two modals and as "optional" for anyone who sent the field by hand.
     */
    public function addReviewReply(Request $request): RedirectResponse
    {
        if (!$this->reviewRepo->getFirstWhere(params: ['id' => $request['review_id']])) {
            ToastMagic::error(translate('review_not_found'));
            return back();
        }

        $validator = Validator::make($request->all(), [
            'reply_text' => 'required',
        ], [
            'required' => translate('reply_text_is_required') . '!',
        ]);

        if ($validator->fails()) {
            $errors = Helpers::validationErrorProcessor($validator);
            foreach ($errors as $value) {
                ToastMagic::error($value['message']);
            }
            return back();
        }

        $this->reviewReplyRepo->updateOrInsert(
            params: [
                'review_id' => $request['review_id'],
                'added_by' => 'admin',
                'added_by_id' => auth('admin')->id()
            ], data: [
            'reply_text' => $request['reply_text'],
            'created_at' => now(),
            'updated_at' => now(),
        ]
        );
        return back();
    }
}
