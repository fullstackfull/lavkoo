<?php

namespace App\Http\Controllers\Web;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Enums\PagedList;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Refund\RefundClaims;
use App\Services\Refund\WhenACustomerMayAskForARefund;
use App\Services\Wallet\MarketBalanceReader;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use App\Services\Marketing\MarketingConsentChoice;
use App\Contracts\Repositories\OrderDetailsRewardsRepositoryInterface;
use App\Contracts\Repositories\OrderStatusHistoryRepositoryInterface;
use App\Contracts\Repositories\RestockProductRepositoryInterface;
use App\Contracts\Repositories\RestockProductCustomerRepositoryInterface;
use App\Contracts\Repositories\RobotsMetaContentRepositoryInterface;
use App\Events\RefundEvent;
use App\Http\Requests\Web\CustomerProfileUpdateRequest;
use App\Models\OrderEditHistory;
use App\Models\OrderStatusHistory;
use App\Models\SupportTicketConv;
use App\Services\Address\AddressSchema;
use App\Services\Address\StorefrontAddressService;
use App\Services\CustomerAccountDeletionGuardService;
use App\Services\CustomerAccountDeletionService;
use App\Services\Fulfillment\Support\SaudiPhone;
use App\Services\OrderStatusHistoryService;
use App\Services\Referral\WhatAnInvitationPromises;
use App\Services\Storefront\OrderMarketReading;
use App\Services\Storefront\OrderOnItsRoad;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Traits\PdfGenerator;
use App\Http\Controllers\Controller;
use App\Services\Payments\OfferedOfflinePaymentMethod;
use App\Models\Coupon;
use App\Models\DeliveryMan;
use App\Models\DeliveryZipCode;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductCompare;
use App\Models\RefundRequest;
use App\Models\Review;
use App\Models\Seller;
use App\Models\SupportTicket;
use App\Models\Wishlist;
use App\Traits\CommonTrait;
use App\Models\User;
use App\Services\Identity\ANewPassword;
use App\Services\Identity\ProofBeforeAWeightyChange;
use App\Services\Orders\LinkOfAnOrder;
use App\Services\Orders\OrderHistory;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use App\Utils\ImageManager;
use App\Services\Storefront\RefundOrderMoney;
use App\Utils\OrderManager;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Auction\app\Services\AuctionAccountDeletionGuardService;
use function App\Utils\payment_gateways;
use App\Services\Storefront\StorefrontCurrency;

class UserProfileController extends Controller
{
    use CommonTrait, PdfGenerator;

    public const VERIFIED_TRACKING_ORDER_SESSION_KEY = 'verified_tracking_order_id';

    public function __construct(
        private Order                                              $order,
        private Seller                                             $seller,
        private Product                                            $product,
        private Review                                             $review,
        private DeliveryMan                                        $deliver_man,
        private ProductCompare                                     $compare,
        private Wishlist                                           $wishlist,
        private readonly BusinessSettingRepositoryInterface        $businessSettingRepo,
        private readonly RobotsMetaContentRepositoryInterface      $robotsMetaContentRepo,
        private readonly RestockProductRepositoryInterface         $restockProductRepo,
        private readonly RestockProductCustomerRepositoryInterface $restockProductCustomerRepo,
        private readonly OrderDetailsRewardsRepositoryInterface    $orderDetailsRewardsRepo,
        private readonly OrderStatusHistoryRepositoryInterface     $orderStatusHistoryRepo,
        private readonly OrderStatusHistoryService                 $orderStatusHistoryService,
        private readonly StorefrontAddressService                  $storefrontAddresses,
        private readonly StorefrontPaymentMethods                  $storefrontPaymentMethods,
        private readonly CustomerAccountDeletionGuardService       $accountDeletionGuard,
        private readonly CustomerAccountDeletionService            $customerAccountDeletionService,
        private readonly OrderMarketReading                        $orderMarketReading,
    )
    {
        // The address book is the signed-in customer's: nobody else can add, open, change or remove an address.
        $this->middleware('customer')->only(['address_store', 'address_edit', 'address_update', 'address_delete']);
    }

    /** The way into the account: who this is, what is on its way to him, and every room of it. */
    public function accountHall(): View
    {
        $ordersOfTheCustomer = $this->order->where(['customer_id' => auth('customer')->id(), 'is_guest' => '0']);

        return view(VIEW_FILE_NAMES['account_hall'], ['orderOnItsWay' => OrderOnItsRoad::nearestToTheDoor(orders: $ordersOfTheCustomer)]);
    }

    public function user_account(Request $request)
    {
        $country_restrict_status = getWebConfig(name: 'delivery_country_restriction');
        $customerDetail = User::where('id', auth('customer')->id())->first();
        return view(VIEW_FILE_NAMES['user_account'], compact('customerDetail'));

    }

    public function getUserProfileUpdate(CustomerProfileUpdateRequest $request): RedirectResponse
    {
        $imageName = $request->file('image') ? ImageManager::update('profile/', auth('customer')->user()->image, 'webp', $request->file('image')) : auth('customer')->user()->image;
        $user = auth('customer')->user();
        User::find($user['id'])->update([
            'f_name' => $request['f_name'],
            'l_name' => $request['l_name'],
            'phone' => $user['is_phone_verified'] ? $user['phone'] : $request['phone'],
            'email' => $request['email'],
            'is_phone_verified' => $request['phone'] == $user['phone'] ? $user['is_phone_verified'] : 0,
            'is_email_verified' => $request['email'] == $user['email'] ? $user['is_email_verified'] : 0,
            'image' => $imageName,
            'password' => filled($request['password']) ? bcrypt($request['password']) : $user['password'],
        ]);
        if (filled($request['password'])) {
            app(ANewPassword::class)->ofCustomer(id: $user['id']);
        }
        app(ProofBeforeAWeightyChange::class)->tellTheFormerAddress(former: $user['email'], new: $request['email']);

        // The answers to the marketing boxes of the account page, a yes or a no per channel (A2-13). It writes nothing while
        // `marketing.consent.ask_on_the_forms` is off, which is how it ships.
        app(MarketingConsentChoice::class)->recordOnTheAccountPage(customerId: (int) $user['id'], input: $request->all(), drewTheSentence: true);

        Toastr::info(translate('updated_successfully'));
        return redirect()->back();
    }

    public function account_address_add()
    {
        $country_restrict_status = getWebConfig(name: 'delivery_country_restriction');
        $zip_restrict_status = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $default_location = getWebConfig(name: 'default_location');

        $countries = $country_restrict_status ? $this->get_delivery_country_array() : COUNTRIES;

        $zip_codes = $zip_restrict_status ? DeliveryZipCode::all() : 0;

        return view(VIEW_FILE_NAMES['account_address_add'], compact('countries', 'zip_restrict_status', 'zip_codes', 'default_location'));
    }

    public function account_delete($id)
    {
        if (auth('customer')->id() == $id) {
            $user = User::find($id);

            if (Order::onItsWayForCustomer($user->id)->exists()) {
                Toastr::warning(translate('you_can_not_delete_account_due_ongoing_order'));
                return redirect()->back();
            }

            if (getCheckAddonPublishedStatus(moduleName: 'Auction')) {
                $auctionBlocker = app(AuctionAccountDeletionGuardService::class)->blockingReason((int) $user->id);
                if ($auctionBlocker !== null) {
                    Toastr::warning(translate($auctionBlocker));
                    return redirect()->back();
                }
            }

            $moneyBlocker = $this->accountDeletionGuard->blockingReason(customer: $user);
            if ($moneyBlocker !== null) {
                Toastr::warning(translate($moneyBlocker));
                return redirect()->back();
            }

            auth()->guard('customer')->logout();

            ImageManager::delete('/profile/' . $user['image']);
            session()->forget('wish_list');

            $this->customerAccountDeletionService->closeAccount(customer: $user);
            Toastr::info(translate('Your_account_deleted_successfully!!'));
            return redirect()->route('home');
        }

        Toastr::warning(translate('access_Denied') . '!!');
        return back();
    }

    public function account_address(): View|RedirectResponse
    {
        $country_restrict_status = getWebConfig(name: 'delivery_country_restriction');
        $zip_restrict_status = getWebConfig(name: 'delivery_zip_code_area_restriction');

        $countries = $country_restrict_status ? $this->get_delivery_country_array() : COUNTRIES;
        $zip_codes = $zip_restrict_status ? DeliveryZipCode::all() : 0;

        $countriesName = [];
        $countriesCode = [];
        foreach ($countries as $country) {
            $countriesName[] = $country['name'];
            $countriesCode[] = $country['code'];
        }

        if (auth('customer')->check()) {
            $shippingAddresses = $this->storefrontAddresses->addressBook();
            $unified_address = AddressSchema::enabled();
            $incomplete_address_ids = $this->storefrontAddresses->incompleteAddressIds($shippingAddresses);
            return view('web-views.users-profile.account-address', compact('shippingAddresses', 'country_restrict_status', 'zip_restrict_status', 'countries', 'zip_codes', 'countriesName', 'countriesCode', 'unified_address', 'incomplete_address_ids'));
        } else {
            return redirect()->route('home');
        }
    }

    public function address_store(Request $request): RedirectResponse
    {
        if ($refusal = $this->addressFormRefusal($request)) {
            Toastr::error($refusal);
            return back()->withInput();
        }

        $this->storefrontAddresses->addToAddressBook(attributes: $this->addressAttributes($request), input: $this->structuredAddressInput($request));

        Toastr::success(translate('address_added_successfully!'));

        return back();
    }

    public function address_edit(Request $request, $id)
    {
        $shippingAddress = $this->storefrontAddresses->findInAddressBook($id);
        $country_restrict_status = getWebConfig(name: 'delivery_country_restriction');
        $zip_restrict_status = getWebConfig(name: 'delivery_zip_code_area_restriction');

        $delivery_countries = $country_restrict_status ? self::get_delivery_country_array() : COUNTRIES;
        $delivery_zipcodes = $zip_restrict_status ? DeliveryZipCode::all() : 0;

        $countriesName = [];
        $countriesCode = [];
        foreach ($delivery_countries as $country) {
            $countriesName[] = $country['name'];
            $countriesCode[] = $country['code'];
        }

        if (isset($shippingAddress)) {
            $unified_address = AddressSchema::enabled();
            $needs_completion = $this->storefrontAddresses->needsCompletion($shippingAddress);
            return view(VIEW_FILE_NAMES['account_address_edit'], compact('shippingAddress', 'country_restrict_status', 'zip_restrict_status', 'delivery_countries', 'delivery_zipcodes', 'countriesName', 'countriesCode', 'unified_address', 'needs_completion'));
        } else {
            Toastr::warning(translate('access_Denied'));
            return back();
        }
    }

    public function address_update(Request $request): RedirectResponse
    {
        if ($refusal = $this->addressFormRefusal($request)) {
            Toastr::error($refusal);
            return back()->withInput();
        }

        $address = $this->storefrontAddresses->findInAddressBook($request->id);
        if ($address === null) {
            Toastr::error(translate('address_not_found!'));
            return redirect()->route('account-address');
        }

        $this->storefrontAddresses->amendInAddressBook(address: $address, attributes: $this->addressAttributes($request), input: $this->structuredAddressInput($request));

        Toastr::success(translate('address_updated_successfully!'));

        return redirect()->route('account-address');
    }

    public function address_delete(Request $request)
    {
        $this->storefrontAddresses->removeFromAddressBook(addressId: $request->id);
        Toastr::success(translate('address_Delete_Successfully'));

        return redirect()->back();
    }

    public function address_default(Request $request): RedirectResponse
    {
        $this->storefrontAddresses->offerFirst(addressId: $request['id'])
            ? Toastr::success(translate('this_address_is_offered_first_from_now_on'))
            : Toastr::error(translate('not_found'));

        return redirect()->back();
    }

    /**
     * Checks the address form the way the page always has and says why it was refused, or null when it may go on. A Saudi address
     * gives its place as region, city and National Address, so the free-text city is only asked of an address that picked none from a list; the
     * structured fields themselves are checked when the address is saved.
     */
    private function addressFormRefusal(Request $request): ?string
    {
        $request->validate([
            'name' => 'required',
            'phone' => 'required|max:20',
            'city' => $this->storefrontAddresses->takesItsCityFromTheList(country: $request['country'], cityId: $request['city_id']) ? 'nullable' : 'required',
            // Required only when deliveries are limited to an allow-list of postcodes; markets
            // without postcodes should never be blocked by an empty field.
            'zip' => getWebConfig(name: 'delivery_zip_code_area_restriction') ? 'required' : 'nullable',
            'country' => 'required',
            'address' => 'required',
        ]);

        $numericPhoneValue = preg_replace('/[^0-9]/', '', $request['phone']);
        $numericLength = strlen($numericPhoneValue);
        if ($numericLength < 4 || $numericLength > 20) {
            $request->validate([
                'phone' => 'min:5|max:20',
            ], [
                'phone.min' => translate('The_phone_number_must_be_at_least_4_characters'),
                'phone.max' => translate('The_phone_number_may_not_be_greater_than_20_characters'),
            ]);
        }

        if (getWebConfig(name: 'delivery_country_restriction') && !self::delivery_country_exist_check($request->country)) {
            return translate('Delivery_unavailable_in_this_country!');
        }

        if (getWebConfig(name: 'delivery_zip_code_area_restriction') && !self::delivery_zipcode_exist_check($request->zip)) {
            return translate('Delivery_unavailable_in_this_zip_code_area!');
        }

        return null;
    }

    /** @return array<string, mixed> the old columns of the form; `zip` only when the form had the field, so an address without one keeps its postal code */
    private function addressAttributes(Request $request): array
    {
        return [
            'contact_person_name' => $request['name'],
            'address_type' => Str::lower($request['address_type'] ?? ''),
            'address' => $request['address'],
            'city' => $request['city'],
            'country' => $request['country'],
            'phone' => $request['phone'],
            'is_billing' => $request['is_billing'],
            'latitude' => $request['latitude'],
            'longitude' => $request['longitude'],
        ] + $request->only('zip');
    }

    /** @return array<string, mixed> */
    private function structuredAddressInput(Request $request): array
    {
        return $request->only(['country', 'phone', 'zip', 'region_id', 'city_id', 'district', 'national_address']);
    }

    public function account_payment()
    {
        if (auth('customer')->check()) {
            return view('web-views.users-profile.account-payment');

        } else {
            return redirect()->route('home');
        }

    }

    public function account_order(Request $request)
    {
        $order_by = $request->order_by ?? 'desc';
        $paymentGatewayList = payment_gateways();
        $offlinePaymentMethods = app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get();
        $offlinePaymentStatus = getWebConfig(name: 'offline_payment');
        $cashOnDeliveryStatus = getWebConfig(name: 'cash_on_delivery');
        $pickedMarket = $request['storefront'];
        $pickedState = OrderHistory::state(asked: $request['state']);
        $soughtWords = OrderHistory::words(asked: $request['search']);
        $isNarrowed = $pickedState !== null || $soughtWords !== '';
        $ordersOfTheCustomer = $this->order->with('orderEditHistory', 'latestEditHistory', 'details.productAllStatus', 'seller.shop')
            ->withSum('orderDetails', 'qty')
            ->where(['customer_id' => auth('customer')->id(), 'is_guest' => '0'])
            ->when($pickedMarket, fn ($query) => $this->orderMarketReading->narrowToPickedMarket($query, $pickedMarket));
        $orders = app(OrderHistory::class)->narrow(orders: clone $ordersOfTheCustomer, state: $pickedState, words: $soughtWords)->orderBy('id', $order_by)->paginate(10)->appends($request->all());
        $this->orderMarketReading->nameOn($orders);
        // The order that is nearest to the door leads the first page, however far back in the list it stands.
        $orderOnItsWay = $orders->currentPage() === 1 && !$isNarrowed ? OrderOnItsRoad::nearestToTheDoor(orders: clone $ordersOfTheCustomer) : null;
        $this->orderMarketReading->nameOn(collect($orderOnItsWay ? [$orderOnItsWay] : []));
        // Empty while storefronts are off and while the customer has bought in one market only, which is what leaves the page as it is today.
        $marketsToOffer = $this->orderMarketReading->marketsOfCustomer(customerId: auth('customer')->id());

        return view(VIEW_FILE_NAMES['account_orders'], compact(
            'orders',
            'orderOnItsWay',
            'order_by',
            'paymentGatewayList',
            'offlinePaymentMethods',
            'offlinePaymentStatus',
            'cashOnDeliveryStatus',
            'marketsToOffer',
            'pickedMarket',
            'pickedState',
            'soughtWords',
            'isNarrowed',
        ));
    }

    public function account_order_details(Request $request): View|RedirectResponse
    {
        $availablePaymentMethod = [];
        $order = $this->order->with(['deliveryManReview', 'customer', 'offlinePayments', 'details.productAllStatus', 'details.refundRequest'])
            ->where('id', $request['id'])->ownedByCustomer(customerId: auth('customer')->id())->first();

        if ($order) {
            $offlinePaymentMethods = app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get();
            $offlinePaymentStatus = getWebConfig(name: 'offline_payment');
            $paymentGatewayList = payment_gateways();
            $isPhysicalProduct = $order->details()->whereHas('product', fn($q) => $q->where('product_type', 'physical'))->exists();;
            $cashOnDeliveryStatus = getWebConfig(name: 'cash_on_delivery');

            if ($cashOnDeliveryStatus && $cashOnDeliveryStatus['status'] && $isPhysicalProduct) {
                $availablePaymentMethod = ['cash_on_delivery'];
            }
            if (getWebConfig(name: 'digital_payment') && !$this->storefrontPaymentMethods->isSwitchedOff(method: StorefrontPaymentMethods::DIGITAL_PAYMENT) && count(payment_gateways()) > 0) {
                $availablePaymentMethod = ['payment_gateways'];
            }
            if ($offlinePaymentStatus && $offlinePaymentStatus['status'] == 1 && count($offlinePaymentMethods) > 0) {
                $availablePaymentMethod = ['offline_payment'];
            }
            if (auth('customer')->check() && getWebConfig(name: 'wallet_status')) {
                $availablePaymentMethod = ['wallet_status'];
            }
            $order?->details?->map(function ($detail) use ($order) {
                $order['total_qty'] += $detail->qty;

                $reviews = Review::writtenBy(customerId: auth('customer')->id())->where('product_id', $detail['product_id'])->whereNull('delivery_man_id')->get();
                $reviewData = null;
                foreach ($reviews as $review) {
                    if ($review->order_id == $detail->order_id) {
                        $reviewData = $review;
                    }
                }
                $detail['reviewData'] = $reviewData;
                return $order;
            });

            return view(VIEW_FILE_NAMES['account_order_details'], [
                'order' => $order,
                'refund_day_limit' => getWebConfig(name: 'refund_day_limit'),
                'current_date' => Carbon::now(),
                'paymentGatewayList' => $paymentGatewayList,
                'cashOnDeliveryStatus' => getWebConfig(name: 'cash_on_delivery')['status'] ?? 0,
                'isPhysicalProduct' => $isPhysicalProduct,
                'offlinePaymentStatus' => $offlinePaymentStatus,
                'digitalPayment' => getWebConfig(name: 'digital_payment')['status'] ?? 0,
                'walletStatus' => getWebConfig(name: 'wallet_status'),
                'offlinePaymentMethods' => $offlinePaymentMethods,
                'availablePaymentMethod' => $availablePaymentMethod,
            ]);
        }

        Toastr::warning(translate('invalid_order'));
        return redirect()->route('account-oder');
    }

    public function account_order_details_seller_info(Request $request)
    {
        $paymentGatewayList = payment_gateways();
        $offlinePaymentMethods = app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get();
        $offlinePaymentStatus = getWebConfig(name: 'offline_payment');
        $cashOnDeliveryStatus = getWebConfig(name: 'cash_on_delivery');

        // Ownership: scope to the customer's own order so one customer can't read another's order/seller panel. Asked through the scope,
        // because `customer_id` alone is half the question: a guest checkout files its order under an id from `guest_users`' own counter,
        // so the same integer names a registered customer and a guest, and `is_guest = 0` is what tells the two apart.
        $order = $this->order->with(['seller.shop'])->ownedByCustomer(customerId: auth('customer')->id())->find($request->id);
        if (!$order) {
            Toastr::warning(translate('invalid_order'));
            return redirect()->route('account-oder');
        }

        $productIds = $this->product->active()->where(['added_by' => $order->seller_is])->where('user_id', $order->seller_id)->pluck('id')->toArray();
        $rating = $this->review->active()->whereIn('product_id', $productIds);
        $rating_count = $rating->count();
        $avg_rating = $rating->avg('rating');
        $product_count = count($productIds);

        $vendorRattingStatusPositive = 0;
        foreach ($rating->pluck('rating') as $singleRating) {
            ($singleRating >= 4 ? ($vendorRattingStatusPositive++) : '');
        }

        $rating_percentage = $rating_count != 0 ? ($vendorRattingStatusPositive * 100) / $rating_count : 0;

        return view(VIEW_FILE_NAMES['seller_info'], compact('avg_rating', 'product_count', 'rating_count', 'order', 'rating_percentage', 'paymentGatewayList', 'cashOnDeliveryStatus', 'offlinePaymentMethods', 'offlinePaymentStatus'));

    }

    public function account_order_details_delivery_man_info(Request $request)
    {
        $paymentGatewayList = payment_gateways();
        $offlinePaymentMethods = app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get();
        $offlinePaymentStatus = getWebConfig(name: 'offline_payment');
        $cashOnDeliveryStatus = getWebConfig(name: 'cash_on_delivery');

        // Ownership: scope to the customer's own order so one customer can't read another's order details -- a guest's order included,
        // which `customer_id` alone does not exclude.
        $order = $this->order->with(['verificationImages', 'details.product', 'deliveryMan.rating', 'deliveryManReview', 'deliveryMan' => function ($query) {
            return $query->withCount('review');
        }])->ownedByCustomer(customerId: auth('customer')->id())->find($request->id);

        if (!$order) {
            Toastr::warning(translate('invalid_order'));
            return redirect()->route('account-oder');
        }

        foreach ($order->details as $details) {
            if ($details->product) {
                $order['product_type_check'] = $details->product->product_type;
                if ($details->product->product_type == 'physical') {
                    break;
                }
            }
        }

        $delivered_count = $this->order->where(['order_status' => 'delivered', 'delivery_man_id' => $order->delivery_man_id, 'delivery_type' => 'self_delivery'])->count();

        return view(VIEW_FILE_NAMES['delivery_man_info'], compact('delivered_count', 'order', 'paymentGatewayList', 'cashOnDeliveryStatus', 'offlinePaymentMethods', 'offlinePaymentStatus'));
    }

    public function getAccountOrderDetailsReviewsView(Request $request): View|RedirectResponse
    {
        $paymentGatewayList = payment_gateways();
        $offlinePaymentMethods = app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get();
        $offlinePaymentStatus = getWebConfig(name: 'offline_payment');
        $cashOnDeliveryStatus = getWebConfig(name: 'cash_on_delivery');

        $order = $this->order->with(['deliveryManReview', 'customer', 'offlinePayments', 'details'])
            ->where(['id' => $request['id'], 'customer_id' => auth('customer')->id(), 'is_guest' => '0'])
            ->first();
        if ($order) {
            $order?->details?->map(function ($detail) use ($order) {
                $order['total_qty'] += $detail->qty;
                $reviews = Review::with('reply')
                    ->writtenBy(customerId: auth('customer')->id())
                    ->where('product_id', $detail['product_id'])
                    ->whereNull('delivery_man_id')->get();
                $reviewData = null;
                foreach ($reviews as $review) {
                    if ($review->order_id == $detail->order_id) {
                        $reviewData = $review;
                    }
                }
                if (isset($reviews[0]) && !$reviewData) {
                    $reviewData = ($reviews[0]['order_id'] != null ? $reviews[0] : null);
                }
                $detail['reviewData'] = $reviewData;
                return $order;
            });

            return view(VIEW_FILE_NAMES['order_details_review'], compact('order', 'paymentGatewayList', 'cashOnDeliveryStatus', 'offlinePaymentMethods', 'offlinePaymentStatus'));
        }
        Toastr::warning(translate('invalid_order'));
        return redirect()->route('account-oder');
    }


    public function account_wishlist()
    {
        if (auth('customer')->check()) {
            $wishlists = Wishlist::where('customer_id', auth('customer')->id())->get();
            return view('web-views.products.wishlist', compact('wishlists'));
        } else {
            return redirect()->route('home');
        }
    }

    public function account_tickets()
    {
        if (auth('customer')->check()) {
            $supportTickets = SupportTicket::with('conversations:id,support_ticket_id,admin_id')->where('customer_id', auth('customer')->id())->latest()->paginate(10);
            return view(VIEW_FILE_NAMES['account_tickets'], compact('supportTickets'));
        } else {
            return redirect()->route('home');
        }
    }

    public function submitSupportTicket(Request $request): RedirectResponse
    {
        $request->validate([
            'ticket_subject' => 'required',
            'ticket_type' => 'required',
            'ticket_priority' => 'required',
            'ticket_description' => 'required_without_all:image.*',
            'image.*' => 'required_without_all:ticket_description|image|mimes:jpeg,png,jpg,gif|max:6000',
        ], [
            'ticket_subject.required' => translate('The_ticket_subject_is_required'),
            'ticket_type.required' => translate('The_ticket_type_is_required'),
            'ticket_priority.required' => translate('The_ticket_priority_is_required'),
            'ticket_description.required_without_all' => translate('Either_a_ticket_description_or_an_image_is_required'),
            'image.*.required_without_all' => translate('Either_a_ticket_description_or_an_image_is_required'),
            'image.*.image' => translate('The_file_must_be_an_image'),
            'image.*.mimes' => translate('The_file_must_be_of_type:_jpeg,_png,_jpg,_gif'),
            'image.*.max' => translate('The_image_must_not_exceed_6_MB'),
        ]);

        $images = [];
        if ($request->file('image')) {
            foreach ($request['image'] as $key => $value) {
                $image_name = ImageManager::upload('support-ticket/', 'webp', $value);
                $images[] = [
                    'file_name' => $image_name,
                    'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
        }

        $ticket = [
            'subject' => $request['ticket_subject'],
            'type' => $request['ticket_type'],
            'customer_id' => auth('customer')->check() ? auth('customer')->id() : null,
            'priority' => $request['ticket_priority'],
            'description' => $request['ticket_description'],
            'attachment' => json_encode($images),
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
            ...CustomerManager::marketOfANewTicket(),
        ];
        DB::table('support_tickets')->insert($ticket);
        Toastr::success(translate('your_letter_is_with_us_we_answer_here'));
        return back();
    }

    public function single_ticket(Request $request)
    {
        $ticket = SupportTicket::with(['conversations' => function ($query) {
            $query->orderBy('id', 'desc');
        }])->where('id', $request->id)->where('customer_id', auth()->guard('customer')->id())->first();
        if (!$ticket) {
            Toastr::warning(translate('Invalid_ticket'));
            return back();
        }
        return view(VIEW_FILE_NAMES['ticket_view'], compact('ticket'));
    }

    public function comment_submit(Request $request, $id)
    {
        // Ownership: without this any logged-in customer could reopen and inject a message into another
        // customer's ticket thread by passing its id.
        $ticket = SupportTicket::where('id', $id)->where('customer_id', auth('customer')->id())->first();
        if (!$ticket) {
            Toastr::warning(translate('Invalid_ticket'));
            return back();
        }

        if ($request->file('image') == null && empty($request['comment'])) {
            Toastr::error(translate('type_something') . '!');
            return back();
        }

        DB::table('support_tickets')->where(['id' => $id])->update([
            'status' => 'open',
            'updated_at' => now(),
        ]);

        $image = [];
        if ($request->file('image')) {
            $validator = $request->validate([
                'image.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:6000'
            ]);
            foreach ($request->image as $key => $value) {
                $image_name = ImageManager::upload('support-ticket/', 'webp', $value);
                $image[] = [
                    'file_name' => $image_name,
                    'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
        }
        $data = [
            'customer_message' => $request->comment,
            'attachment' => $image,
            'support_ticket_id' => $id,
            'position' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        SupportTicketConv::create($data);
        Toastr::success(translate('message_send_successfully') . '!');
        return back();
    }

    public function support_ticket_close($id)
    {
        // Ownership: scope the close to the caller's own ticket.
        DB::table('support_tickets')->where(['id' => $id])->where('customer_id', auth('customer')->id())->update([
            'status' => 'close',
            'updated_at' => now(),
        ]);
        Toastr::success(translate('ticket_closed') . '!');
        return redirect('/account-tickets');
    }


    public function support_ticket_delete(Request $request)
    {

        if (auth('customer')->check()) {
            // Ownership: without the customer_id scope any logged-in customer could delete another
            // customer's ticket (and its conversations + attachment files) by id.
            $support = SupportTicket::where('id', $request->id)->where('customer_id', auth('customer')->id())->first();
            if (!$support) {
                Toastr::warning(translate('Invalid_ticket'));
                return back();
            }

            if ($support->attachment && !is_array($support->attachment) && count(json_decode($support->attachment)) > 0) {
                foreach (json_decode($support->attachment, true) as $image) {
                    ImageManager::delete('/support-ticket/' . $image);
                }
            } else if ($support->attachment && is_array($support->attachment) && count($support->attachment) > 0) {
                foreach ($support->attachment as $image) {
                    ImageManager::delete('/support-ticket/' . $image['file_name']);
                }
            }

            foreach ($support->conversations as $conversation) {
                if ($conversation->attachment && !is_array($support->attachment) && count(json_decode($conversation->attachment)) > 0) {
                    foreach (json_decode($conversation->attachment, true) as $image) {
                        ImageManager::delete('/support-ticket/' . $image);
                    }
                } else if ($conversation->attachment && is_array($conversation->attachment) && count($conversation->attachment) > 0) {
                    foreach ($conversation->attachment as $image) {
                        ImageManager::delete('/support-ticket/' . $image['file_name']);
                    }
                }
            }
            $support->conversations()->delete();

            $support->delete();
            return redirect()->back();
        } else {
            return redirect()->back();
        }

    }

    public function track_order(): View
    {
        $robotsMetaContentData = $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'track-order']);
        if (!$robotsMetaContentData) {
            $robotsMetaContentData = $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'default']);
        }
        return view(VIEW_FILE_NAMES['tracking-page'], [
            'robotsMetaContentData' => $robotsMetaContentData
        ]);
    }

    public function track_order_wise_result(Request $request)
    {
        if (auth('customer')->check()) {
            $paymentGatewayList = payment_gateways();
            $offlinePaymentMethods = app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get();
            $offlinePaymentStatus = getWebConfig(name: 'offline_payment');
            $cashOnDeliveryStatus = getWebConfig(name: 'cash_on_delivery');

            // THEIR OWN order (A2-10), asked through `Order::ownedByCustomer()` as the two reads below it already are. This one asked
            // `whereHas('details', ...->where('customer_id'))`, and `order_details` carries no `customer_id` column, so SQL resolved
            // that name outwards to `orders.customer_id`: the guest-blind half of the question, under which a guest's order of the same
            // id was tracked as this customer's. The lines are still required -- an order with nothing in it is not a parcel to track --
            // which is all `whereHas('details')` can honestly say.
            $orderDetails = Order::with('orderDetails')
                ->where('id', $request['order_id'])
                ->ownedByCustomer(customerId: auth('customer')->id())
                ->whereHas('details')
                ->first();

            if (!$orderDetails) {
                Toastr::warning(translate('invalid_order'));
                return redirect()->route('account-oder');
            }

            $isOrderOnlyDigital = self::getCheckIsOrderOnlyDigital($orderDetails);
            return view(VIEW_FILE_NAMES['track_order_wise_result'], compact('orderDetails', 'isOrderOnlyDigital', 'paymentGatewayList', 'cashOnDeliveryStatus', 'offlinePaymentMethods', 'offlinePaymentStatus'));
        }
        return back();
    }

    public function getCheckIsOrderOnlyDigital($order): bool
    {
        $isOrderOnlyDigital = true;
        if ($order->orderDetails) {
            foreach ($order->orderDetails as $detail) {
                $product = json_decode($detail->product_details, true);
                if (isset($product['product_type']) && $product['product_type'] == 'physical') {
                    $isOrderOnlyDigital = false;
                }
            }
        }
        return $isOrderOnlyDigital;
    }

    public function track_order_result(Request $request)
    {
        $user = auth('customer')->user();
        $user_phone = $request['phone_number'] ?? '';

        $signedFor = app(LinkOfAnOrder::class)->orderOf(request: $request);
        $orderId = $signedFor ?? $request['order_id'];
        $orderExist = null;
        $order = Order::with('shippingAddress', 'billingAddress', 'details', 'latestEditHistory')
            ->where(['id' => $orderId, 'order_type' => 'default_type'])
            ->first();

        if ($signedFor !== null) {
            $orderExist = $order;
        } elseif (!isset($user)) {
            if (!is_string($request['phone_number'])) {
                return redirect()->route('track-order.index', ['order_id' => $orderId])->with('Error', translate('invalid_Order_Id_or_phone_Number'));
            }

            if ($order && $order->is_guest) {
                $orderExist = $this->storefrontAddresses->orderWasPlacedWithPhone(order: $order, phone: $request['phone_number']) ? $order : null;
            } elseif ($order && $this->storefrontAddresses->orderBelongsToCustomerWithPhone(order: $order, phone: $request['phone_number'])) {
                $orderExist = Order::with('latestEditHistory')->where('id', $orderId)
                    ->ownedByCustomer(customerId: $order->customer_id)
                    ->whereHas('details')
                    ->first();
            } else {
                return redirect()->route('track-order.index', ['order_id' => $orderId, 'phone_number' => $request['phone_number']])->with('Error', translate('invalid_Order_Id_or_phone_Number'));
            }
        } else {
            $order = Order::with('details', 'latestEditHistory')->where('id', $orderId)->first();
            if ($order && $order->is_guest) {
                $orderExist = $this->storefrontAddresses->orderWasPlacedWithPhone(order: $order, phone: $request['phone_number']) ? $order : null;
            } elseif ($user->phone == $request['phone_number']) {
                $orderExist = $this->customersOwnOrder(orderId: $orderId, customerId: $user->id);
            }

            // Arriving from the customer's own order-details screen, where they are already signed in, so the telephone number is not asked
            // for a second time. Only when nothing has been opened yet: a guest order the branch above opened by its telephone number is
            // somebody's verified order and is not re-asked as this customer's.
            if (!$orderExist && $request['from_order_details'] == 1) {
                $orderExist = $this->customersOwnOrder(orderId: $orderId, customerId: $user->id);
            }
        }

        if (isset($orderExist)) {
            if ($orderExist['order_type'] == 'POS') {
                Toastr::error(translate('this_order_is_created_by_') . ($orderExist['seller_is'] == 'seller' ? 'vendor' : 'admin') . translate('_from POS') . ',' . translate('please_contact_with_') . ($orderExist['seller_is'] == 'seller' ? 'vendor' : 'admin') . translate('_to_know_more_details') . '.');
                return redirect()->back();
            }
            session([self::VERIFIED_TRACKING_ORDER_SESSION_KEY => $orderExist->id]);

            return $this->trackingPageOf(orderDetails: $orderExist, phone: $user_phone);
        }

        return redirect()->route('track-order.index', ['order_id' => $orderId, 'phone_number' => $request['phone_number']])->with('Error', translate('invalid_Order_Id_or_phone_Number'));
    }

    private function trackingPageOf(Order $orderDetails, ?string $phone): View
    {
        return view(VIEW_FILE_NAMES['track_order'], [
            'orderDetails' => $orderDetails,
            'user_phone' => $phone,
            'order_verification_status' => getWebConfig(name: 'order_verification'),
            'orderEditPaymentHistory' => OrderEditHistory::where('order_id', $orderDetails->id)->get(),
            'isOrderOnlyDigital' => self::getCheckIsOrderOnlyDigital($orderDetails),
            'paymentGatewayList' => payment_gateways(),
            'cashOnDeliveryStatus' => getWebConfig(name: 'cash_on_delivery'),
            'isPhysicalProduct' => $orderDetails->orderDetails()->whereHas('product', fn ($query) => $query->where('product_type', 'physical'))->exists(),
            'offlinePaymentStatus' => getWebConfig(name: 'offline_payment'),
            'digitalPayment' => getWebConfig(name: 'digital_payment')['status'] ?? 0,
            'walletStatus' => getWebConfig(name: 'wallet_status'),
            'offlinePaymentMethods' => app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get(),
            'availablePaymentMethod' => [],
        ]);
    }

    public function track_last_order()
    {
        // The customer's own latest order, which is two things this read was missing: a GUEST order filed under the same id is not theirs
        // to track, and nobody signed in -- this route carries no customer middleware -- matched no row at all, so reading the id off
        // `first()` answered a public URL with a 500. The refusal below is what both cases now reach.
        $orderDetails = Order::with(['deliveryMan', 'orderStatusHistory' => function ($query) {
            return $query->latest();
        }])->ownedByCustomer(customerId: auth('customer')->id())->latest()->first();

        if ($orderDetails != null) {
            return $this->trackingPageOf(orderDetails: $orderDetails, phone: auth('customer')->user()->phone);
        } else {
            return redirect()->route('track-order.index')->with('Error', translate('invalid_Order_Id_or_phone_Number'));
        }

    }

    /**
     * The order of that number the signed-in customer may be shown, with its lines: their own order, never a guest's.
     *
     * A guest checkout files its order under an id from `guest_users`' own auto-increment counter, which starts at 1 exactly as the
     * customers' does, so the same integer names a registered customer and a guest and `is_guest = 0` is the only thing telling the two
     * apart -- which is what `Order::ownedByCustomer()` asks. Both reads here used to ask `whereHas('details', ...->where('customer_id'))`
     * instead: `order_details` carries no `customer_id` column, so SQL resolved that name outwards to `orders.customer_id` and the
     * condition became the guest-blind half of the question. The lines are still required -- an order with nothing in it is not a parcel to
     * track -- which is all `whereHas('details')` can honestly say.
     */
    private function customersOwnOrder(mixed $orderId, int|string|null $customerId): ?Order
    {
        return Order::with('details', 'latestEditHistory')
            ->where('id', $orderId)
            ->ownedByCustomer(customerId: $customerId)
            ->whereHas('details')
            ->first();
    }

    public function order_cancel($id)
    {
        // Ownership scope: a customer may only cancel their OWN order (prevents cancelling/restocking
        // arbitrary orders by guessing sequential ids).
        $order = Order::where('id', $id)->ownedByCustomer(customerId: auth('customer')->id())->first();
        if (!$order) {
            Toastr::error(translate('order_not_found'));
            return back();
        }
        if (app(RefundClaims::class)->claimCancellationByItsCustomer($order['id'])) {
            OrderManager::getStockUpdateOnOrderStatusChange($order, 'canceled');
            $orderStatusHistoryData = $this->orderStatusHistoryService->getOrderHistoryData(orderId: $id, userId: auth('customer')->id(), userType: 'customer', status: 'canceled');
            $this->orderStatusHistoryRepo->add($orderStatusHistoryData);
            OrderManager::removeOldStatusHistory(orderId: $id, orderStatus: 'canceled');
            Toastr::success(translate('successfully_canceled'));
        } elseif ($order['payment_method'] == 'offline_payment') {
            Toastr::error(translate('The_order_status_cannot_be_updated_as_it_is_an_offline_payment'));
        } else {
            Toastr::error(translate('status_not_changable_now'));
        }
        return back();
    }

    public function refund_request(Request $request, $id): View|RedirectResponse
    {
        $orderDetails = OrderDetail::find($id);
        $user = auth('customer')->user();

        // Ownership: the refund-request form exposes another customer's order line otherwise.
        if (!$orderDetails || !Order::where('id', $orderDetails->order_id)->ownedByCustomer(customerId: $user->id)->exists()) {
            abort(404);
        }

        $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');
        if ($loyaltyPointStatus == 1) {
            $loyaltyPoint = CustomerManager::countLoyaltyPointForAmount($id);
            if (WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: (float) app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $user, orderId: $orderDetails->order_id), wanted: (float) $loyaltyPoint)) {
                Toastr::warning(translate('you_have_not_sufficient_loyalty_point_to_refund_this_order') . '!!');
                return back();
            }
        }

        return view('web-views.users-profile.refund-request', [
            'order_details' => $orderDetails,
        ]);
    }

    public function store_refund(Request $request): RedirectResponse
    {
        $request->validate([
            'order_details_id' => 'required',
            'amount' => 'required',
            'refund_reason' => 'required'

        ]);
        if ($request->file('images')) {
            foreach ($request->file('images') as $img) {
                $extension = $img->getClientOriginalExtension();
                if (in_array($extension, getDisallowedExtensionsListArray())) {
                    Toastr::error(translate('Invalid_file_format_given_') . $extension);
                    return redirect()->back();
                }
            }
        }
        $orderDetailsReward = $this->orderDetailsRewardsRepo->getFirstWhere(params: ['order_details_id' => $request['order_details_id'], 'reward_type' => 'loyalty_point']);
        $orderDetails = OrderDetail::find($request->order_details_id);
        $user = auth('customer')->user();

        // Ownership: a customer may only file a refund against a line of their OWN order. Without this
        // a customer could refund another customer's order line by passing its order_details_id.
        if (!$orderDetails || !Order::where('id', $orderDetails->order_id)->ownedByCustomer(customerId: $user->id)->exists()) {
            Toastr::error(translate('order_not_found'));
            return back();
        }

        $pointsOfTheLine = app(TheOrdersLoyaltyReward::class)->pointsOfTheLine($orderDetailsReward);
        if (WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: (float) app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $user, orderId: $orderDetails->order_id), wanted: $pointsOfTheLine)) {
            Toastr::warning(translate('you_have_not_sufficient_loyalty_point_to_refund_this_order') . '!!');
            return back();
        }
        if ($orderDetails->refund_request != 0) {
            Toastr::error(translate('already_applied_for_refund_request!!'));
            return back();
        }

        $refundRequest = new RefundRequest;
        $refundRequest->order_details_id = $request->order_details_id;
        $refundRequest->customer_id = auth('customer')->id();
        $refundRequest->status = 'pending';
        $refundRequest->amount = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $orderDetails['id'])['total_refundable_amount'];
        $refundRequest->product_id = $orderDetails->product_id;
        $refundRequest->order_id = $orderDetails->order_id;
        $refundRequest->refund_reason = $request->refund_reason;
        $order = Order::find($orderDetails->order_id);
        if ($refusal = WhenACustomerMayAskForARefund::whyNot(order: $order, line: $orderDetails)) {
            Toastr::error($refusal);
            return back();
        }

        foreach (app(RefundOrderMoney::class)->of(order: $order, table: 'refund_requests') as $column => $value) {
            $refundRequest->{$column} = $value;
        }

        if ($request->file('images')) {
            $images = [];
            foreach ($request->file('images') as $img) {
                $images[] = [
                    'image_name' => ImageManager::upload('refund/', 'webp', $img),
                    'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
            $refundRequest->images = $images;
        }
        $isFiled = DB::transaction(fn (): bool => app(RefundClaims::class)->claimLineForARequest($orderDetails->id) && $refundRequest->save());
        if (!$isFiled) {
            Toastr::error(translate('already_applied_for_refund_request!!'));
            return back();
        }
        $orderDetails->refresh();

        $order = Order::find($orderDetails->order_id);
        event(new RefundEvent(status: 'refund_request', order: $order, refund: $refundRequest, orderDetails: $orderDetails));

        Toastr::success(translate('refund_requested_successful!!'));
        return redirect()->route('account-order-details', ['id' => $orderDetails->order_id]);
    }

    public function generate_invoice($id)
    {
        // Ownership scope: an invoice carries customer PII (name/address/phone/items) and must only be
        // downloadable by the order's owner. A logged-in customer owns orders by customer_id; a guest
        // owns the order placed under their session guest_id (customer_id == guest_id, is_guest == 1) —
        // the guest order-success modal links here, so guests must keep working.
        $order = Order::with('seller', 'latestEditHistory')->with('shipping')
            ->where('id', $id)
            ->where(function ($query) {
                auth('customer')->check()
                    ? $query->ownedByCustomer(customerId: auth('customer')->id())
                    : $query->where(['customer_id' => session('guest_id'), 'is_guest' => 1]);
            })
            ->first();
        if (!$order) {
            abort(404);
        }
        $invoiceSettings = getWebConfig(name: 'invoice_settings');
        app(StorefrontCurrency::class)->withinOrderCurrency(order: $order, callback: function () use ($order, $invoiceSettings): void {
            $mpdf_view = \View::make(VIEW_FILE_NAMES['order_invoice'], compact('order', 'invoiceSettings'));
            $this->generatePdf(view: $mpdf_view, filePrefix: 'order_invoice_', filePostfix: $order['id'], pdfType: 'invoice', requestFrom: 'web');
        });
    }

    public function refund_details($id)
    {
        $order_details = OrderDetail::find($id);
        // Ownership: the order line (price/qty/discount/tax) must belong to the requesting customer.
        if (!$order_details || !Order::where('id', $order_details->order_id)->ownedByCustomer(customerId: auth('customer')->id())->exists()) {
            abort(404);
        }
        $refund = RefundRequest::with(['product', 'order'])->where('customer_id', auth('customer')->id())
            ->where('order_details_id', $order_details->id)->first();
        abort_if($refund === null, 404);
        $product = $this->product->find($order_details->product_id);
        $order = $this->order->find($order_details->order_id);

        if (request()->ajax()) {
            if ($product) {
                return response()->json([
                    'status' => 1,
                    'view' => view(VIEW_FILE_NAMES['refund_details'], compact('order_details', 'refund', 'product', 'order'))->render(),
                ]);
            }
            return response()->json(['status' => 0, 'message' => translate('product_not_found')]);
        }

        if ($product) {
            return view('web-views.users-profile.refund-details-page', compact('order_details', 'refund', 'product', 'order'));
        }

        Toastr::error(translate('product_not_found'));
        return redirect()->back();
    }

    public function submit_review(Request $request, $id): View|RedirectResponse
    {
        // Whose order the line belongs to, asked by the scope that carries `is_guest = 0` (A2-10): `customer_id` alone opened the review
        // form for a line of a guest's paid order, which the eligibility rule then refused at submit time.
        $order_details = OrderDetail::where(['id' => $id])->whereHas('order', function ($q) {
            $q->ownedByCustomer(customerId: auth('customer')->id())->where('payment_status', 'paid');
        })->first();

        if (!$order_details) {
            Toastr::error(translate('invalid_order'));
            return redirect('/');
        }

        return view('web-views.users-profile.submit-review', compact('order_details'));
    }

    public function refer_earn(Request $request): View|RedirectResponse
    {
        $refEarningStatus = getWebConfig(name: 'ref_earning_status') ?? 0;
        if (!$refEarningStatus) {
            Toastr::error(translate('you_have_no_permission'));
            return redirect('/');
        }
        $customer_detail = User::where('id', auth('customer')->id())->first();
        if (empty($customer_detail['referral_code'])) {
            User::where('id', auth('customer')->id())->update([
                'referral_code' => Helpers::generate_referer_code(),
            ]);
            $customer_detail = User::where('id', auth('customer')->id())->first();
        }

        $promises = app(WhatAnInvitationPromises::class);

        return view(VIEW_FILE_NAMES['refer_earn'], ['customer_detail' => $customer_detail, 'forTheFriend' => $promises->toTheFriend(), 'forMe' => $promises->toTheOneWhoInvites()]);
    }

    public function user_coupons(Request $request): View
    {
        $coupons = Coupon::active()->forStorefront()->offeredTo(customerId: auth('customer')->id())->with('seller')
            ->whereIn('customer_id', [auth('customer')->id(), '0'])
            ->whereDate('start_date', '<=', date('Y-m-d'))
            ->whereDate('expire_date', '>=', date('Y-m-d'))
            ->orderBy('expire_date')->orderBy('id')
            ->paginate(8);

        return view(VIEW_FILE_NAMES['user_coupons'], compact('coupons'));
    }

    public function restockRequestsView(Request $request): View
    {
        $restockProducts = $this->restockProductRepo->getListWhere(
            orderBy: ['updated_at' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['customer_id' => auth('customer')->id()],
            relations: ['product.clearanceSale' => function ($query) {
                return $query->active();
            }, 'restockProductCustomers' => fn ($query) => $query->where('customer_id', auth('customer')->id())],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $productIdsArray = $restockProducts->pluck('product_id')->toArray();
        return view(VIEW_FILE_NAMES['user_restock_requests'], compact('restockProducts', 'productIdsArray'));
    }

    public function deleteRestockRequest(Request $request): RedirectResponse
    {
        $customerId = auth('customer')->id();
        if ($request['id']) {
            $this->restockProductCustomerRepo->delete(params: ['restock_product_id' => $request['id'], 'customer_id' => $customerId]);
        } else {
            $this->restockProductCustomerRepo->delete(params: ['customer_id' => $customerId]);
        }

        $restockProducts = $this->restockProductRepo->getListWhere(relations: ['restockProductCustomers'], dataLimit: 'all');
        $restockProducts->map(function ($restockProduct) {
            if ($restockProduct->restockProductCustomers->count() === 0) {
                $this->restockProductRepo->delete(params: ['id' => $restockProduct['id']]);
            }
        });

        Toastr::success(translate('product_restock_request_removed_successfully'));
        return redirect()->route('user-restock-requests');
    }
}
