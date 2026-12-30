<?php

namespace App\Http\Controllers\Admin\Customer;

use App\Enums\PagedList;
use App\Http\Requests\Admin\CustomerProfileUpdateRequest;
use App\Enums\Address\AddressChannel;
use App\Models\ShippingAddress;
use App\Services\Address\AddressSnapshot;
use App\Services\Address\CheckoutAddressGuard;
use App\Services\Panel\OrderOfAList;
use App\Utils\DateRangeFilter;
use Carbon\Carbon;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use App\Traits\PaginatorTrait;
use App\Services\CustomerAccountDeletionService;
use App\Services\Customer\CustomerAtAGlance;
use App\Services\Customer\CustomersByTheirOrders;
use App\Services\Customer\OrdersOnALine;
use App\Services\Customer\WhatACustomerBought;
use App\Services\Customer\WhatACustomerHolds;
use App\Services\Customer\WhatACustomerSaid;
use App\Services\CustomerService;
use App\Services\Privacy\OpenMattersOfACustomer;
use Illuminate\Http\JsonResponse;
use App\Traits\EmailTemplateTrait;
use App\Exports\CustomerListExport;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\SubscriberListExport;
use Illuminate\Http\RedirectResponse;
use App\Services\PasswordResetService;
use App\Services\ReferByEarnCustomerService;
use App\Exports\CustomerOrderListExport;
use App\Http\Controllers\BaseController;
use App\Services\ShippingAddressService;
use App\Events\CustomerRegistrationEvent;
use App\Events\CustomerStatusUpdateEvent;
use App\Http\Requests\Admin\CustomerRequest;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use App\Repositories\ShippingAddressRepository;
use App\Contracts\Repositories\OrderRepositoryInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Support\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Session;
use App\Http\Requests\Admin\CustomerUpdateSettingsRequest;
use App\Contracts\Repositories\CurrencyRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Contracts\Repositories\SubscriptionRepositoryInterface;
use App\Services\Notification\NewsletterMarkets;
use App\Contracts\Repositories\PasswordResetRepositoryInterface;
use App\Contracts\Repositories\RefundRequestRepositoryInterface;
use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use Modules\Auction\app\Enums\AuctionStatus;
use Modules\Auction\app\Enums\WithdrawStatus;
use Modules\Auction\app\Models\AuctionProduct;
use Modules\Auction\app\Models\AuctionWithdraw;

class CustomerController extends BaseController
{
    /** Each id in a batch emails that customer, so this cap is deliberately low. */
    private const BULK_LIMIT = 50;

    use PaginatorTrait, EmailTemplateTrait;

    public function __construct(
        private readonly CustomerRepositoryInterface        $customerRepo,
        private readonly TranslationRepositoryInterface     $translationRepo,
        private readonly OrderRepositoryInterface           $orderRepo,
        private readonly SubscriptionRepositoryInterface    $subscriptionRepo,
        private readonly NewsletterMarkets                  $newsletterMarkets,
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
        private readonly RefundRequestRepositoryInterface   $refundRequestRepo,
        private readonly PasswordResetRepositoryInterface   $passwordResetRepo,
        private readonly PasswordResetService               $passwordResetService,
        private readonly ShippingAddressRepository          $shippingAddressRepo,
        private readonly ShippingAddressService             $shippingAddressService,
        private readonly CurrencyRepositoryInterface        $currencyRepo,
        private readonly ReferByEarnCustomerService         $referByEarnCustomerService,
        private readonly CheckoutAddressGuard               $addressGuard,
        private readonly CustomerAccountDeletionService     $customerAccountDeletionService,
        private readonly OpenMattersOfACustomer             $openMatters,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|RedirectResponse|JsonResponse Index function is the starting point of a controller
     * Index function is the starting point of a controller
     * @throws Exception
     */
    public function index(Request|null $request, ?string $type = null): View|RedirectResponse|JsonResponse
    {
        $filters = [
            'is_active' => $request['is_active'] ?? null,
            'order_date' => $request['order_date'],
            'sort_by' => $request['sort_by'] ?? null,
            'buys' => $this->scalarOrNull($request->get('buys')),
            'avoid_walking_customer' => 1,
        ];
        $takeItem = $this->scalarOrNull($request->get('choose_first'));

        if (!empty($request['order_date']) && !$this->getDateRangeInMDY(request: $request, key: 'order_date')) {
            ToastMagic::error(translate('Invalid_date_range_format'));
            return back();
        }

        $joiningStartDate = '';
        $joiningEndDate = '';
        if (!empty($request['customer_joining_date'])) {
            $dates = $this->getDateRangeInMDY(request: $request, key: 'customer_joining_date');
            if (!$dates) {
                ToastMagic::error(translate('Invalid_date_range_format'));
                return back();
            }
            [$joiningStartDate, $joiningEndDate] = $dates;
        }

        $sorting = $this->orderOfTheCustomers(request: $request);
        $customers = $this->customerRepo->getListWhereBetween(
            orderBy: $sorting->orderBy(otherwise: []),
            searchValue: $this->searchValue($request),
            filters: $sorting->isAsked() ? Arr::except($filters, 'sort_by') : $filters,
            relations: ['orders'],
            whereBetween: 'created_at',
            whereBetweenFilters: $joiningStartDate && $joiningEndDate ? [$joiningStartDate, $joiningEndDate] : [],
            takeItem: $takeItem,
            dataLimit: PagedList::sizeOrTheShopsDefault(),
            appends: $request->all(),
        );
        $howManyBuy = CustomersByTheirOrders::count();

        return view('admin-views.customer.list', [
            'customers' => $customers,
            'totalCustomers' => $howManyBuy['all'],
            'howManyBuy' => $howManyBuy,
            'sorting' => $sorting,
        ]);
    }

    private function orderOfTheCustomers(Request $request): OrderOfAList
    {
        return OrderOfAList::asked(request: $request, columns: ['orders' => ['orders_count', OrderOfAList::FIGURES]], insteadOf: ['sort_by']);
    }

    /** The customer as they are read beside their list. */
    public function getQuickView(string|int $id, CustomerAtAGlance $glance): JsonResponse
    {
        $customer = $this->customerRepo->getFirstWhere(params: ['id' => $id], relations: CustomerAtAGlance::RELATIONS);
        abort_if(boolean: is_null($customer), code: 404);

        $name = trim($customer['f_name'] . ' ' . $customer['l_name']);

        return response()->json([
            'title' => $name,
            'name' => $name,
            'href' => route('admin.customer.view', ['user_id' => $customer['id']]),
            'view' => view('admin-views.customer.partials._glance', $glance->of(customer: $customer))->render(),
        ]);
    }

    /**
     * Both ends of a picker range, or null when there is no range to read.
     *
     * `?order_date[]=x` hands the request an ARRAY, which explode() rejects outright, and a half-typed range leaves the second end
     * undefined at Carbon — either one takes the page down with a 500. A range that cannot be spelled is reported as absent, and what
     * each caller does with that is the caller's: a LIST refuses and says so, an EXPORT has nowhere to say it and goes out unfiltered.
     *
     * The reading itself is {@see DateRangeFilter}'s, which five screens of this panel and the blog's now share, and which returns the
     * first day from its start and the last from its end so that no caller parses the two strings a second time.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function getDateRangeInMDY(Request $request, string $key): ?array
    {
        return DateRangeFilter::fromMDY(value: $request[$key] ?? null);
    }


    public function updateStatus(Request $request): JsonResponse
    {
        $this->customerRepo->update(id: $request['id'], data: ['is_active' => $request->get('is_active', 0)]);
        $this->customerRepo->deleteAuthAccessTokens(id: $request['id']);
        $customer = $this->customerRepo->getFirstWhere(params: ['id' => $request['id']]);
        $data = [
            'userName' => $customer['f_name'],
            'userType' => 'customer',
            'templateName' => $customer['is_active'] ? 'account-unblock' : 'account-block',
            'subject' => $customer['is_active'] ? translate('Account_Unblocked') . ' !' : translate('Account_Blocked') . ' !',
            'title' => $customer['is_active'] ? translate('Account_Unblocked') . ' !' : translate('Account_Blocked') . ' !',
        ];
        event(new CustomerStatusUpdateEvent(email: $customer['email'], data: $data));
        return response()->json(['message' => translate('update_successfully')]);
    }

    /**
     * Block or unblock many customers at once.
     *
     * Delegates to updateStatus() per customer, which revokes their API tokens and
     * emails them that the account was blocked or unblocked. That notification is
     * the point — a customer locked out without being told files a support ticket —
     * so the batch is capped tighter than the catalogue ones: every id here sends
     * a real email.
     */
    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        $ids = array_values(array_unique(array_filter((array) $request->input('ids', []))));
        // Not cast: `action[]=x` would throw before the allow-list below could refuse it.
        $action = is_string($request->input('action')) ? $request->input('action') : '';

        if (empty($ids)) {
            return response()->json(['status' => 0, 'message' => translate('select_at_least_one_customer')], 422);
        }
        if (!in_array($action, ['block', 'unblock'], true)) {
            return response()->json(['status' => 0, 'message' => translate('unsupported_action')], 422);
        }
        if (count($ids) > self::BULK_LIMIT) {
            return response()->json([
                'status' => 0,
                'message' => translate('select_no_more_than') . ' ' . countOf(of: 'customer', count: self::BULK_LIMIT),
            ], 422);
        }

        $updated = 0;
        $skipped = [];

        foreach ($ids as $id) {
            // One customer failing must not abandon the rest of the batch half-applied,
            // which is what an uncaught throw part-way through the loop produces.
            try {
                $this->updateStatus(new Request(['id' => $id, 'is_active' => $action === 'unblock' ? 1 : 0]));
                $updated++;
            } catch (\Throwable $exception) {
                report($exception);
                $skipped[] = ['id' => $id, 'reason' => translate('could_not_be_updated')];
            }
        }

        return response()->json([
            'status' => $updated > 0 ? 1 : 0,
            'updated' => $updated,
            'skipped' => $skipped,
            'message' => $updated > 0
                ? strtr(translate('updated_:things'), [':things' => countOf(of: 'customer', count: $updated)])
                : translate('no_customers_could_be_updated'),
        ]);
    }

    public function getView(Request $request, WhatACustomerHolds $holds, $id): View|RedirectResponse
    {
        $customer = $this->customerRepo->getFirstWhere(params: ['id' => $id], relations: ['addresses' => static fn ($query) => $query->where('is_guest', 0)]);
        if (isset($customer)) {
            // The figures and the drawing are of everything this customer ordered; what is searched for narrows the list under them only.
            $orders = $this->orderRepo->getListWhere(orderBy: ['id' => 'desc'], filters: ['customer_id' => $id, 'is_guest' => '0'], dataLimit: 'all');
            $bought = WhatACustomerBought::of(orders: $orders);
            $line = OrdersOnALine::of(orders: $orders, fromRightToLeft: Session::get('direction') === 'rtl');
            $said = WhatACustomerSaid::of(customer: $customer);
            $held = $holds->of(customer: $customer);
            $orderStatusArray = [
                'total_order' => 0,
                'ongoing' => 0,
                'completed' => 0,
                'returned' => 0,
                'refunded' => count($customer->refundOrders),
                'canceled' => 0,
                'failed' => 0,
            ];
            $orders?->map(function ($order) use (&$orderStatusArray) {
                if (in_array($order->order_status, ['pending', 'confirmed', 'processing', 'out_for_delivery'])) {
                    $orderStatusArray['ongoing']++;
                } elseif ($order->order_status == 'delivered') {
                    $orderStatusArray['completed']++;
                } else {
                    $orderStatusArray[$order->order_status]++;
                }
                $orderStatusArray['total_order']++;
            });

            $filter = $request['filter'];
            $dateType = $request['date_type'];
            $from = $request['from'];
            $to = $request['to'];
            $orderStatus = $request['order_current_status'] ?? [];

            $orders = $this->askedOrdersOf(request: $request, customerId: $id, dataLimit: PagedList::sizeOrTheShopsDefault());
            $addressCopies = $customer->addresses->mapWithKeys(static fn (ShippingAddress $address): array => [$address->id => AddressSnapshot::build($address)])->all();
            $incompleteAddressIds = $customer->addresses
                ->filter(fn (ShippingAddress $address): bool => $this->addressGuard->problems(address: $address, channel: AddressChannel::Panel) !== [])
                ->pluck('id')
                ->all();

            return view('admin-views.customer.customer-view', compact('customer', 'orders', 'orderStatusArray', 'orderStatus', 'filter', 'dateType', 'from', 'to', 'addressCopies', 'incompleteAddressIds', 'bought', 'line', 'said', 'held'));
        }
        ToastMagic::error(translate('Customer_not_found!'));
        return back();
    }

    /** The orders under the portrait of a customer, narrowed to what was asked for. The file that is taken along holds the same rows. */
    private function askedOrdersOf(Request $request, int|string $customerId, int|string $dataLimit): Collection|LengthAwarePaginator
    {
        return $this->orderRepo->getListWhereIn(
            orderBy: ['id' => 'desc'],
            searchValue: $this->searchValue($request),
            filters: ['customer_id' => $customerId, 'is_guest' => '0', 'from' => $request['from'], 'to' => $request['to'], 'date_type' => $request['date_type']],
            whereIn: ['order_status' => $request['order_current_status'] ?? []],
            relations: ['details', 'customer', 'seller.shop'],
            dataLimit: $dataLimit,
        );
    }

    public function exportOrderList(Request $request, $id): BinaryFileResponse
    {
        $customer = $this->customerRepo->getFirstWhere(params: ['id' => $id]);
        abort_if(boolean: is_null($customer), code: 404);
        $orders = $this->askedOrdersOf(request: $request, customerId: $id, dataLimit: 'all');
        $data = [
            'customer' => $customer,
            'searchValue' => $request->get('searchValue'),
            'orders' => $orders
        ];
        return Excel::download(new CustomerOrderListExport($data), 'Customer-Order-List.xlsx');
    }

    /**
     * Closing a customer's account from the panel keeps the money and its history, exactly as the customer's own two routes do: the row
     * that carries `wallet_balance` and `loyalty_point` is the balance record and the only parent the two ledgers have, so an account that
     * holds money is anonymised rather than removed. Deleting the row outright stranded the ledger rows on a parent that no longer existed.
     *
     * @param $id
     * @param CustomerService $customerService
     * @return RedirectResponse
     * @throws Exception
     */
    public function deleteCustomer($id, CustomerService $customerService): RedirectResponse
    {
        $customer = $this->customerRepo->getFirstWhere(params: ['id' => $id]);

        if ($customer && $this->hasActiveAuctionEngagement(customerId: (int) $customer->id)) {
            ToastMagic::error(translate('this_customer_has_an_ongoing_auction_or_pending_wallet_and_cannot_be_deleted'));
            return back();
        }

        // Said once before it is done: the administrator may close the account all the same, and what is open keeps its conversations.
        $open = $customer && !request()->boolean('all_the_same') ? $this->openMatters->of(customerId: (int) $customer->id) : [];
        if ($open !== []) {
            return back()->with('is_open_with_a_customer', ['id' => $customer->id, 'name' => trim("{$customer->f_name} {$customer->l_name}"), 'matters' => $open]);
        }

        $customerService->deleteImage(data: $customer);
        if ($customer) {
            $this->customerAccountDeletionService->closeAccount(customer: $customer);
        }
        ToastMagic::success(translate('customer_deleted_successfully'));
        return back();
    }

    private function hasActiveAuctionEngagement(int $customerId): bool
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return false;
        }

        $ongoingStatuses = [
            AuctionStatus::LIVE,
            AuctionStatus::READY_TO_CLAIM,
        ];

        $ownsOngoingAuction = AuctionProduct::query()
            ->where('owner_type', 'customer')
            ->where('owner_id', $customerId)
            ->whereAuctionCurrentStatus($ongoingStatuses)
            ->exists();
        if ($ownsOngoingAuction) {
            return true;
        }

        $hasActiveBid = AuctionProduct::query()
            ->whereAuctionCurrentStatus($ongoingStatuses)
            ->whereHas('bids', fn($q) => $q->where('user_id', $customerId)->where('is_withdraw_bid', 0))
            ->where(function ($q) {
                $q->whereNull('delivery_status')
                    ->orWhere('delivery_status', '!=', AuctionStatus::DELIVERED);
            })
            ->where(function ($q) use ($customerId) {
                $q->whereNull('winner_user_id')
                    ->orWhere('winner_user_id', $customerId);
            })
            ->exists();
        if ($hasActiveBid) {
            return true;
        }

        return AuctionWithdraw::query()
            ->where('owner_type', 'customer')
            ->where('owner_id', $customerId)
            ->where('status', WithdrawStatus::PENDING)
            ->exists();
    }

    public function getSubscriberListView(Request $request): View|RedirectResponse
    {
        $orderBy = $request['sort_by'] ?? 'desc';
        $takeItem = $this->scalarOrNull($request->get('choose_first'));
        $startDate = '';
        $endDate = '';
        if (!empty($request['subscription_date'])) {
            $dates = $this->getDateRangeInMDY(request: $request, key: 'subscription_date');
            if (!$dates) {
                ToastMagic::error(translate('Invalid_date_range_format'));
                return back();
            }
            [$startDate, $endDate] = $dates;
        }
        // The market this screen is working on, bound to the request so the list, its total and the export are narrowed by the one rule
        // (I1-04). An operator restricted to Kuwait is narrowed to Kuwait whatever the chooser carries.
        $this->newsletterMarkets->bind($request, $request->get('market'));

        $subscriberList = $this->subscriptionRepo->getListWhereBetween(
            orderBy: ['created_at' => $orderBy],
            searchValue: $this->searchValue($request),
            whereBetween: 'created_at',
            whereBetweenFilters: $startDate && $endDate ? [$startDate, $endDate] : [],
            takeItem: $takeItem,
            dataLimit: PagedList::sizeOrTheShopsDefault(),
            appends: $request->all(),
        );
        $totalSubscribers = $this->subscriptionRepo->getListWhere(dataLimit: 1)->total();

        return view('admin-views.customer.subscriber-list', compact('subscriberList', 'totalSubscribers') + [
            'marketChoices' => $this->newsletterMarkets->choices(),
            'mayChooseEveryMarket' => $this->newsletterMarkets->mayChooseEveryMarket(),
            'market' => $this->newsletterMarkets->chosen($request->get('market')),
            'newsletterMarkets' => $this->newsletterMarkets,
            'readersOfEach' => $this->newsletterMarkets->readersOfEach(),
        ]);
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $orderDates = $this->getDateRangeInMDY(request: $request, key: 'order_date');
        $joiningDates = $this->getDateRangeInMDY(request: $request, key: 'customer_joining_date');
        $filters = [
            'is_active' => $request['is_active'] ?? null,
            // Handed over as the person typed it: the repository reads it through the same DateRangeFilter and applies nothing it cannot
            // read, which is what this export wants -- it has nowhere to put a refusal.
            'order_date' => $request['order_date'],
            'sort_by' => $request['sort_by'] ?? null,
            'buys' => $this->scalarOrNull($request->get('buys')),
            'avoid_walking_customer' => 1,
        ];
        $takeItem = $this->scalarOrNull($request->get('choose_first'));

        $orderStartDate = '';
        $orderEndDate = '';
        if ($orderDates) {
            [$orderStartDate, $orderEndDate] = $orderDates;
        }

        $joiningStartDate = '';
        $joiningEndDate = '';
        if ($joiningDates) {
            [$joiningStartDate, $joiningEndDate] = $joiningDates;
        }

        $sorting = $this->orderOfTheCustomers(request: $request);
        $customers = $this->customerRepo->getListWhereBetween(
            orderBy: $sorting->orderBy(otherwise: []),
            searchValue: $this->searchValue($request),
            filters: $sorting->isAsked() ? Arr::except($filters, 'sort_by') : $filters,
            relations: ['orders'],
            whereBetween: 'created_at',
            whereBetweenFilters: $joiningStartDate && $joiningEndDate ? [$joiningStartDate, $joiningEndDate] : [],
            takeItem: $takeItem,
            dataLimit: 'all',
            appends: $request->all(),
        );
        $status = $request->is_active ?? '';
        $sortBy = $request->sort_by ?? '';
        $chooseFirst = $request->choose_first ?? '';
        $data = [
            'customers' => $customers,
            'status' => $status,
            'sortBy' => $sortBy,
            'chooseFirst' => $chooseFirst,
            'searchValue' => $request->get('searchValue'),
            'orderStartDate' => $orderStartDate,
            'orderEndDate' => $orderEndDate,
            'joiningStartDate' => $joiningStartDate,
            'joiningEndDate' => $joiningEndDate,
        ];
        return Excel::download(new CustomerListExport($data), 'Customers.xlsx');
    }

    public function exportSubscribersList(Request $request): BinaryFileResponse
    {
        $orderBy = $request->get('sort_by', 'desc');
        $takeItem = $this->scalarOrNull($request->get('choose_first'));
        $startDate = '';
        $endDate = '';
        $dates = $this->getDateRangeInMDY(request: $request, key: 'subscription_date');
        if ($dates) {
            [$startDate, $endDate] = $dates;
        }
        // Narrowed exactly as the list is, and that is the half that must not be forgotten: an export that reaches every market is a
        // file of every market's addresses leaving the building.
        $this->newsletterMarkets->bind($request, $request->get('market'));

        $subscriptionList = $this->subscriptionRepo->getListWhereBetween(
            orderBy: ['created_at' => $orderBy],
            searchValue: $this->searchValue($request),
            whereBetween: 'created_at',
            whereBetweenFilters: $startDate && $endDate ? [$startDate, $endDate] : [],
            takeItem: $takeItem,
            dataLimit: 'all',
            appends: $request->all(),
        );
        $sortBy = $request->sort_by ?? '';
        $chooseFirst = $request->choose_first ?? '';
        $data = [
            'subscription' => $subscriptionList,
            'sortBy' => $sortBy,
            'chooseFirst' => $chooseFirst,
            'search' => $request['searchValue'],
            'startDate' => $startDate,
            'endDate' => $endDate,
        ];
        return Excel::download(new SubscriberListExport($data), 'Subscriber-list.xlsx');
    }

    public function getCustomerSettingsView(): View
    {
        $wallet = $this->businessSettingRepo->getListWhere(filters: [['type', 'like', 'wallet_%']]);
        $loyaltyPoint = $this->businessSettingRepo->getListWhere(filters: [['type', 'like', 'loyalty_point_%']]);
        $refEarning = $this->businessSettingRepo->getListWhere(filters: [['type', 'like', 'ref_earning_%']]);
        $currencySymbol = $this->currencyRepo->getFirstWhere(['id' => getWebConfig('system_default_currency')]);


        $data = [];
        $data['currency_symbol'] = $currencySymbol['symbol'];

        foreach ($wallet as $setting) {
            $data[$setting->type] = $setting->value;
        }
        foreach ($loyaltyPoint as $setting) {
            $data[$setting->type] = $setting->value;
        }
        foreach ($refEarning as $setting) {
            $data[$setting->type] = $setting->value;
        }

        return view('admin-views.customer.customer-settings', $data);
    }

    public function updateCustomer(CustomerUpdateSettingsRequest $request): View|RedirectResponse
    {
        if (config('app.mode') === 'demo') {
            ToastMagic::info(translate('update_option_is_disable_for_demo'));
            return back();
        }

        if ($request['active_auction_for_customer'] && getWebConfig(name: 'auction_feature_status') != 1) {
            ToastMagic::warning(translate('Please enable the auction feature first to allow customers to create auctions.'));
            return redirect()->back();
        }

        $data = $this->referByEarnCustomerService->getEarnByReferralData(data: $request->all());
        $this->businessSettingRepo->updateOrInsert(type: 'wallet_status', value: $request->get('customer_wallet', 0));
        $this->businessSettingRepo->updateOrInsert(type: 'loyalty_point_status', value: $request->get('customer_loyalty_point', 0));
        $this->businessSettingRepo->updateOrInsert(type: 'loyalty_point_for_each_order', value: $request->get('loyalty_point_for_each_order', 0));
        $this->businessSettingRepo->updateOrInsert(type: 'loyalty_point_exchange_rate', value: $request->get('loyalty_point_exchange_rate', getWebConfig('loyalty_point_exchange_rate')));
        $this->businessSettingRepo->updateOrInsert(type: 'loyalty_point_item_purchase_point', value: $request->get('item_purchase_point', getWebConfig('loyalty_point_item_purchase_point')));
        $this->businessSettingRepo->updateOrInsert(type: 'loyalty_point_minimum_point', value: $request->get('minimum_transfer_point', getWebConfig('loyalty_point_minimum_point')));
        $this->businessSettingRepo->updateOrInsert(type: 'ref_earning_status', value: $request->get('ref_earning_status', 0));
        $this->businessSettingRepo->updateOrInsert(type: 'ref_earning_exchange_rate', value: currencyConverter(amount: $request->get('ref_earning_exchange_rate', getWebConfig('ref_earning_exchange_rate'))));
        $this->businessSettingRepo->updateOrInsert(type: 'add_funds_to_wallet', value: $request->get('add_funds_to_wallet', 0));
        $this->businessSettingRepo->updateOrInsert(type: 'active_auction_for_customer', value: $request->get('active_auction_for_customer', 0));
        $this->businessSettingRepo->updateOrInsert(type: 'ref_earning_customer', value: json_encode($data));
        if ($request->has('minimum_add_fund_amount') && $request->has('maximum_add_fund_amount')) {
            if ($request['maximum_add_fund_amount'] > $request['minimum_add_fund_amount']) {
                $this->businessSettingRepo->updateOrInsert(type: 'minimum_add_fund_amount', value: currencyConverter(amount: $request->get('minimum_add_fund_amount', 1)));
                $this->businessSettingRepo->updateOrInsert(type: 'maximum_add_fund_amount', value: currencyConverter(amount: $request->get('maximum_add_fund_amount', 0)));
            } else {
                ToastMagic::error(translate('minimum_amount_can_not_be_greater_than_maximum_amount'));
                return back();
            }
        }

        ToastMagic::success(translate('customer_settings_updated_successfully'));
        return back();
    }

    public function getCustomerList(Request $request): JsonResponse
    {
        $allCustomer = ['id' => 'all', 'text' => translate('All_Customer')];
        $customers = $this->customerRepo->getCustomerNameList(request: $request)->toArray();
        array_unshift($customers, $allCustomer);
        return response()->json($customers);
    }

    public function getCustomerListWithoutAllCustomerName(Request $request): JsonResponse
    {
        $customers = $this->customerRepo->getCustomerNameList(request: $request)->toArray();
        return response()->json($customers);
    }

    public function add(CustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $addressData = $this->shippingAddressService->getAddAddressData(request: $request, customerId: null, addressType: 'home');
        } catch (ValidationException $exception) {
            return response()->json(['errors' => $this->validationErrors($exception)], 422);
        }

        $token = Str::random(120);
        $this->passwordResetRepo->add($this->passwordResetService->getAddData(identity: $request['phone'], token: $token, userType: 'customer'));
        $this->customerRepo->add(array_merge($customerService->getCustomerData(request: $request), Arr::only($addressData, ['city', 'country'])));
        $customer = $this->customerRepo->getFirstWhere(params: ['email' => $request['email']]);
        $this->shippingAddressRepo->add(array_merge($addressData, ['customer_id' => $customer['id']]));
        $resetRoute = route('customer.auth.recover-password');
        $data = [
            'userName' => $request['f_name'],
            'userType' => 'customer',
            'templateName' => 'registration-from-pos',
            'subject' => translate('Customer_Registration_Successfully_Completed'),
            'title' => translate('welcome_to') . ' ' . getWebConfig(name: 'company_name') . '!',
            'resetPassword' => $resetRoute,
            'message' => translate('thank_you_for_joining') . ' ' . getWebConfig(name: 'company_name') . '.' . translate('if_you_want_to_become_a_registered_customer_then_reset_your_password_below_by_using_this_phone') . ' ' . ($request['phone']) . '.' . translate('then_you’ll_be_able_to_explore_the_website_and_app_as_a_registered_customer') . '.',
        ];
        event(new CustomerRegistrationEvent(email: $request['email'], data: $data));
       return response()->json(['success' => true, 'message' => translate('customer_added_successfully')]);
    }


    public function updateProfile(CustomerProfileUpdateRequest $request, CustomerService $customerService): RedirectResponse
    {
        $customer = $this->customerRepo->getFirstWhere(params: ['id' => $request['id']]);
        $this->customerRepo->updateWhere(['id' => $request['id']], data: $customerService->getCustomerProfileUpdateData(request: $request, customer: $customer));
        ToastMagic::success(translate('Update_successfully'));
        return redirect()->back();
    }

    /**
     * The address errors in the shape the add-customer form's script reads: one entry per field, naming the input.
     *
     * @return list<array{error_code: string, message: string}>
     */
    private function validationErrors(ValidationException $exception): array
    {
        return array_values(array_map(
            static fn (string $field, array $messages): array => ['error_code' => $field, 'message' => $messages[0]],
            array_keys($exception->errors()),
            $exception->errors(),
        ));
    }

    /**
     * A search box's value, or null when the caller sent something that is not one.
     *
     * These reach TYPED repository parameters (`?string $searchValue`, `string|int|null $takeItem`),
     * so `?searchValue[]=x` is an uncatchable TypeError rather than the warning the casts elsewhere
     * in this file produce — the same 500, arriving through a different door. A search nobody can
     * spell is simply not applied.
     */
    private function searchValue(Request $request): ?string
    {
        return is_string($request['searchValue']) ? $request['searchValue'] : null;
    }

    /** The "first N" limiter, which the repositories accept as a string or an int and nothing else. */
    private function scalarOrNull(mixed $value): string|int|null
    {
        return is_string($value) || is_int($value) ? $value : null;
    }
}
