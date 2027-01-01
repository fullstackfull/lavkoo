<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Enums\PagedList;
use App\Exceptions\StorefrontNotSellableException;
use App\Http\Resources\Seller\PosCustomerResource;
use App\Contracts\Repositories\DigitalProductVariationRepositoryInterface;
use App\Contracts\Repositories\PasswordResetRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\StorageRepositoryInterface;
use App\Enums\Address\AddressChannel;
use App\Enums\Address\AddressAbility;
use App\Models\ShippingAddress;
use App\Services\Geography\Address\AddressAbilities;
use App\Services\ShippingAddressService;
use App\Enums\LedgerActor;
use App\Events\CustomerRegistrationEvent;
use App\Events\DigitalProductDownloadEvent;
use App\Exceptions\OrderMixesSellingCompaniesException;
use App\Exceptions\PosSaleReplayedException;
use App\Exceptions\WalletDebitRefusedException;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\WalletTransaction;
use App\Rules\OneAccountPerEmail;
use App\Rules\OneAccountPerPhone;
use App\Services\Address\CheckoutAddressGuard;
use App\Services\Address\OrderAddressService;
use App\Services\CustomerService;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\PasswordResetService;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\Pos\GoodsHandedOver;
use App\Services\Pos\PosSaleKeys;
use App\Services\Pos\SellerApiCartPrice;
use App\Services\Pos\SellerAppCart;
use App\Services\Pos\SellerAppSale;
use App\Services\Pos\SellerAppTillCoupon;
use App\Services\Pos\TillCart;
use App\Services\Pos\TillCustomers;
use App\Services\Pos\TillPricingRelations;
use App\Services\Pos\TillTaxRows;
use App\Services\Privacy\ReaderOfTheAnswer;
use App\Services\Settlement\AWalletSaleAtAShopsTill;
use App\Services\Storefront\InvoiceNumberAllocator;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\OrderInvoiceIssuer;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Checkout\PointOfSaleSaleRule;
use App\Services\Coupon\CouponRedemption;
use App\Services\Storefront\OneSellingCompanyPerOrder;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use App\Models\User;
use App\Services\Wallet\MarketBalanceReader;
use App\Traits\API\v3\VendorPOSManagement;
use App\Utils\CartManager;
use App\Utils\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\TaxModule\app\Traits\VatTaxManagement;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Catalog\ProductVariantSku;
use App\Exceptions\InsufficientStockException;
use App\Services\Marketplace\InventoryService;
use Illuminate\Support\Facades\Log;
use App\Utils\OrderManager;
use Illuminate\Support\Collection;

class POSController extends Controller
{

    use VatTaxManagement;
    use VendorPOSManagement;

    /**
     * The three buttons of the app's till (`lavkooappseller/lib/features/pos/screens/pos_screen.dart`). A sale paid for in any other word was
     * stored as paid, with that word for its method.
     */
    private const WAYS_TO_PAY_AT_THIS_TILL = ['cash', 'card', 'wallet'];

    /**
     * @param PasswordResetRepositoryInterface $passwordResetRepo
     * @param DigitalProductVariationRepositoryInterface $digitalProductVariationRepo
     * @param ProductRepositoryInterface $productRepo
     * @param StorageRepositoryInterface $storageRepo
     * @param PasswordResetService $passwordResetService
     * @param OrderAddressService $orderAddresses
     * @param CheckoutAddressGuard $addressGuard
     */
    public function __construct(

        private readonly PasswordResetRepositoryInterface           $passwordResetRepo,
        private readonly DigitalProductVariationRepositoryInterface $digitalProductVariationRepo,
        private readonly ProductRepositoryInterface                 $productRepo,
        private readonly StorageRepositoryInterface                 $storageRepo,
        private readonly PasswordResetService                       $passwordResetService,
        private readonly OrderAddressService                        $orderAddresses,
        private readonly CheckoutAddressGuard                       $addressGuard,
        private readonly SellerMarketScope                          $markets,
        private readonly CustomersASellerMayServe                   $mayServe,
        private readonly TillCustomers                              $tillCustomers,
        private readonly PosSaleKeys                                $saleKeys,
        private readonly GoodsHandedOver                            $goodsHandedOver,
    )
    {
    }


    public function getProductDiscount($product, $price)
    {
        if ($product['discount_type'] == 'percent') {
            return ($price / 100) * $product['discount'];
        }
        return $product['discount'];
    }

    /**
     * Takes the line's stock through InventoryService, which REFUSES rather than absorbing an over-sell.
     *
     * The three ways this till used to absorb one, all of them measured by tests/Feature/Pos/SellerAppTillStockTest:
     * a negative quantity satisfied `current_stock >= quantity`, so the conditional decrement ADDED stock and the
     * movement row logged the addition as a sale; a line the shelf could not cover set current_stock to 0 and sold
     * anyway; and a variant short of the line was floored at 0 while the parent's stock was still taken, so the
     * variant quantities stopped summing to current_stock. takeForSale throws InsufficientStockException for each,
     * which rolls the sale back and leaves the stock exactly as it was.
     */
    public function getProductStockCalculate($cartItem, $product, $orderId = null): void
    {
        if ($product['product_type'] != 'physical') {
            return;
        }

        app(InventoryService::class)->takeForSale(
            productId: $product['id'],
            quantity: (int) $cartItem['quantity'],
            variant: $cartItem['variant'],
            referenceType: 'pos_order',
            referenceId: $orderId,
        );
    }

    public function get_categories(): JsonResponse
    {
        $categories = Category::with(['childes.childes'])->where(['position' => 0])->priority()->get();
        return response()->json($categories, 200);
    }

    public function customer_store(Request $request): JsonResponse
    {
        $placesAreServed = AddressAbilities::isOn(AddressAbility::PlacesForm);
        $validator = Validator::make($request->all(), [
            'f_name' => 'required',
            'l_name' => 'required',
            'email' => ['required', 'email', 'unique:users', new OneAccountPerEmail()],
            'phone' => (new OneAccountPerPhone(message: OneAccountPerPhone::ALREADY_REGISTERED))->before(['unique:users']),
            'country' => 'required|string|max:191',
            'city' => 'required',
            // Not every country has postcodes, and the form that begins with the country knows which have.
            'zip_code' => $placesAreServed ? 'nullable' : 'required',
            'address' => 'required',
        ], [
            'f_name.required' => translate('first_name_is_required'),
            'l_name.required' => translate('last_name_is_required')
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        try {
            $address = $placesAreServed ? app(ShippingAddressService::class)->getAddAddressData(request: $request, customerId: null, addressType: 'home') : null;
        } catch (ValidationException $exception) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($exception->validator)], 403);
        }

        $customer = User::create([
            'f_name' => $request['f_name'],
            'l_name' => $request['l_name'],
            'email' => $request['email'],
            'phone' => $request['phone'],
            'country' => $request['country'],
            'city' => $request['city'],
            'zip' => $request['zip_code'],
            'street_address' => $request['address'],
            'is_active' => 1,
            'password' => CustomerService::aPasswordNobodyKnows(),
        ] + $this->mayServe->markOfTheShopThatAdds(sellerId: $this->mayServe->apiSeller($request)));
        if ($address !== null) {
            ShippingAddress::create([...$address, 'customer_id' => $customer->id, 'is_guest' => 0]);
        }

        $token = Str::random(120);
        $this->passwordResetRepo->add($this->passwordResetService->getAddData(identity: $request['phone'], token: $token, userType: 'customer'));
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
        return response()->json(['message' => translate('customer_added_successfully')], 200);
    }

    public function customers(Request $request):JsonResponse
    {
        $shopId = $this->mayServe->apiSeller($request);
        $customers = User::when(!empty($request['name']), function ($query) use ($request) {
                foreach (searchTerms($request['name']) as $word) {
                    $query->where(fn ($query) => $query->where('f_name', 'like', "%{$word}%")->orWhere('l_name', 'like', "%{$word}%"));
                }
            })
            ->whereNotNull(['f_name', 'l_name', 'phone'])
            ->tap(fn (Builder $query) => $this->mayServe->narrow(customers: $query, sellerId: $shopId))
            ->take(10)
            ->get();

        // The walk-in customer is the first row of the whole table, and may not be a row at all of a shop's own customers.
        $startsWithTheWalkIn = !$this->tillCustomers->isLimited(sellerId: $shopId) || $customers->first()?->id === 0;
        if ($request->type != 'all' && $startsWithTheWalkIn) {
            $customers->shift();
        }

        // A till that sells to the shop's own customers alone finds one more: whoever holds the full number that was typed.
        $holder = $this->tillCustomers->withNumber(typed: $request['name'], sellerId: $shopId);

        // Seven named fields instead of every column of a customer the model does not hide, and the wallet of the market the seller works
        // in (E-04). The app reads exactly these seven, so nothing it uses is taken away.
        $data = array(
            'customers' => PosCustomerResource::collection($holder === null ? $customers : $customers->push($holder)->unique('id'))->resolve()
        );

        return response()->json($data, 200);
    }

    public function get_product_by_barcode(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $codeScope = app(ProductCodeScope::class);
        $requestedCountry = $request->query('country');
        if (!$codeScope->isScanCountryAllowed($requestedCountry)) {
            return response()->json(['errors' => [['code' => 'country', 'message' => translate('the_country_must_be_one_of_the_configured_storefront_countries')]]], 422);
        }

        // The scan's own query is held to the markets the token was granted (K-09): the till is a way into the catalogue like
        // any other, and a barcode is a product id by another name. Bounding the query the scan reads -- rather than running a
        // second narrowed query beside it -- is what makes the bound reach the answer, the ambiguity check included.
        $products = app(ProductVariantSku::class)->scan(
            ownedProducts: $this->markets->narrowQuery(Product::withCount('reviews')->where([
                'added_by' => 'seller',
                'user_id' => $seller->id,
            ]))->with(['clearanceSale' => function ($query) {
                return $query->active()->with(['setup']);
            }]),
            code: $request->code,
            country: $codeScope->countryOfScan($requestedCountry),
        );
        if ($products->count() > 1) {
            return $this->ambiguousCodeResponse(products: $products);
        }

        $final_product = array();
        if ($products->isNotEmpty()) {
            $final_product = Helpers::product_data_formatting($products->first(), false);
        }

        return response()->json($final_product, 200);
    }

    /** A scanned code that more than one product answers to is never settled by picking one: the app is told which products it could be. */
    private function ambiguousCodeResponse(Collection $products): JsonResponse
    {
        return response()->json(['errors' => [[
            'code' => 'ambiguous_code',
            'message' => translate('the_scanned_code_matches_more_than_one_product'),
            'candidates' => $products->map(fn (Product $product): array => ['id' => $product->id, 'name' => $product->name, 'country' => $product->storefront_country])->values()->all(),
        ]]], 409);
    }

    public function product_list(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page. `nullable` and not `required`: this route has never asked for either field, and
            // ->paginate(null, ..., null) is fifteen rows of page one, so requiring them would refuse a call that works today.
            // Unbounded, a word was a TypeError and a size below zero a bare OFFSET no engine parses (PagedList).
            'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;
        $search = $request['name'];
        $categoryIds = $request->has('category_id') && $request['category_id'] != 0 ? json_decode($request['category_id'], true) : [];

        // Held to the market the app is working in, inside the markets the token was granted, as the product list is (A1-06,
        // K-09). Without the bound the till served a product of a market the token could not read anywhere else, in full, price
        // and stock included; without the choice inside it, a till open in Dubai offered Riyadh's shelf.
        $products = $this->markets->narrowToTheWorkingMarket(Product::active()->with(['digitalVariation', 'clearanceSale' => function ($query) {
            return $query->active();
        }])
            ->withCount('reviews')
            ->where(['added_by' => 'seller', 'user_id' => $seller['id'], 'status' => 1]))
            ->when(!empty($categoryIds), function ($query) use ($categoryIds) {
                $query->where(function ($query) use ($categoryIds) {
                    return $query->whereIn('category_id', $categoryIds)
                        ->orWhereIn('sub_category_id', $categoryIds)
                        ->orWhereIn('sub_sub_category_id', $categoryIds);
                });
            })
            ->when($request->has('name') && $search != null, function ($query) use ($search) {
                $key = $search ? explode(' ', $search) : '';
                foreach ($key as $value) {
                    $query->namedLike($value);
                }
            })
            ->orderBy('id', 'DESC')
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $products_final = Helpers::product_data_formatting($products, true);

        $data = array();
        $data['total_size'] = $products->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['products'] = $products_final;
        return response()->json($data, 200);
    }

    /**
     * Whether the cart holds a digital product, which decides whether a walk-in sale has to name a customer.
     *
     * `$cartIDs = [$cart['id']]` OVERWROTE the list on every pass, so only the LAST line of the cart was ever examined: a cart of
     * [a digital book, a bottle of water] in that order was answered "no digital product" and sold to a nameless walk-in. The gate
     * exists because the file has to be sent somewhere -- a sale with no customer has no address, which is the crash of 2026-12-12
     * (`All three tills 500 after a committed digital sale when the customer has no e-mail`) seen from the other side.
     *
     * The count is held to the markets the token was granted (K-09), like every other read of a posted product id on this surface:
     * a product this token may not read is not a product whose type can decide anything here. A sale naming one is refused outright
     * a few lines on, by `cartRefusalResponse()`.
     */
    public function isDigitalProductExist($cartList, int|string $sellerId): bool
    {
        $cartIDs = [];
        $isDigitalProduct = false;
        foreach ($cartList as $cart) {
            if (is_array($cart)) {
                $cartIDs[] = $cart['id'];
            }
        }

        if (!empty($cartIDs) && $this->markets->narrowQuery(Product::ofSeller(sellerId: $sellerId))->whereIn('id', $cartIDs)->where(['product_type' => 'digital'])->count() > 0) {
            $isDigitalProduct = true;
        }
        return $isDigitalProduct;
    }

    public function place_order(Request $request): JsonResponse
    {
        $seller = $request->seller;

        $customerId = $request['customer_id'];
        $carts = $request['cart'];
        $paymentMethod = is_string($request['payment_method']) ? strtolower(trim($request['payment_method'])) : $request['payment_method'];
        $paymentMethodValidator = Validator::make(
            ['payment_method' => $paymentMethod],
            ['payment_method' => ['required', 'string', Rule::in(self::WAYS_TO_PAY_AT_THIS_TILL)]],
            [
                'payment_method.required' => translate('The_payment_method_field_is_required'),
                'payment_method.*' => translate('The_selected_payment_method_is_invalid'),
            ],
        );
        if ($paymentMethodValidator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($paymentMethodValidator)], 422);
        }
        // The rules and the answer of `pos/get-tax-amount`, which the app sends the same body a moment earlier.
        $discountValidator = Validator::make($request->all(), SellerApiCartPrice::POSTED_DISCOUNT_RULES + ['coupon_code' => ['nullable', 'string']]);
        if ($discountValidator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($discountValidator)], 403);
        }
        $tenderedAmount = floatval($request['paid_amount'] ?? 0);
        // Same lifecycle contract as the panel POS: a delivery-fulfillment sale
        // starts pending and, when paid in cash, is stored as a COD/unpaid
        // order settled through the standard status machinery.
        $fulfillment = $request['fulfillment'] == 'delivery' ? 'delivery' : 'instant';
        $isCashOnDelivery = $fulfillment == 'delivery' && $paymentMethod === 'cash';

        if ($paymentMethod === 'wallet' && $customerId == 0) {
            return response()->json(['errors' => [
                ['code' => 'customer_id', 'message' => translate('select_customer_is_required')],
            ]], 403);
        }

        // A 200 with a message and no `order_id` is the refusal the app shows the cashier, with the cart kept. It takes any other status for a
        // server it never reached: it puts the sale away to be sent again, and empties the cart.
        $shopId = $this->mayServe->apiSeller($request);
        if (!$this->tillCustomers->maySellTo(customerId: $customerId, sellerId: $shopId)) {
            return response()->json(['message' => translate('no_customer_found')]);
        }

        // A sale with no lines was written anyway: the id was taken, the line block below was skipped and an order row was stored with
        // no lines, order_amount 0 and paid_amount whatever was posted. Refused here, before anything is taken or written, and a cart that
        // is not a list of lines with it: every read below walks the lines, and what is not one ended them in a 500.
        if (!SellerAppCart::isAListOfLines(cart: $carts) || !SellerAppCart::holdsPricedLines(cart: $request['modified_cart'])) {
            return response()->json([
                'product_not_available' => true,
                'message' => translate('a_sale_needs_at_least_one_product'),
            ]);
        }

        $taxConfig = self::getTaxSystemType();

        if ($customerId == 0 && $fulfillment == 'delivery') {
            return response()->json([
                'checkProductTypeForWalkingCustomer' => true,
                'message' => translate('To_place_a_delivery_order') . ',' . translate('_kindly_select_a_customer_or_fill_up_the_“Add_New_Customer”_form') . '.'
            ]);
        }

        $isDigitalProduct = $this->isDigitalProductExist(cartList: $carts, sellerId: $seller->id);
        if ($customerId == 0 && $isDigitalProduct) {
            return response()->json([
                'checkProductTypeForWalkingCustomer' => true,
                'message' => translate('To_order_digital_product') . ',' . translate('_kindly_fill_up_the_“Add_New_Customer”_form') . '.'
            ]);
        }

        if ($cartRefusalResponse = $this->cartRefusalResponse(modifiedCart: $request['modified_cart'], sellerId: $seller->id)) {
            return $cartRefusalResponse;
        }

        $deliveryShippingAddress = $fulfillment == 'delivery' ? $this->orderAddresses->latestSavedAddress(customerId: $customerId) : null;
        if ($deliveryShippingAddress) {
            try {
                $this->addressGuard->assertUsable(address: $deliveryShippingAddress, channel: AddressChannel::Api);
            } catch (ValidationException $exception) {
                return response()->json(['errors' => Helpers::validationErrorProcessor($exception->validator)], 403);
            }
        }

        $idempotencyKey = $this->idempotencyKeyOf(request: $request);
        if ($idempotencyKey !== null && strlen($idempotencyKey) > 191) {
            return response()->json(['message' => 'Idempotency-Key must be 191 characters or fewer.'], 422);
        }
        if ($idempotencyKey !== null && ($placedOrderId = $this->saleKeys->orderOf(sellerId: $seller->id, key: $idempotencyKey)) !== null) {
            return response()->json(['order_id' => $placedOrderId], 200);
        }
        if ($idempotencyKey !== null && $this->saleKeys->isWrittenOff(sellerId: $seller->id, key: $idempotencyKey)) {
            return $this->saleWasWrittenOffResponse();
        }

        // What the sale COSTS, from the shelf. It used to be `cartsTotalAmount($request['modified_cart'])`, arithmetic over the
        // figures the client posted: two units of a 100.00 product posting `discounted_price: 1` were sold for 2.00, the stock taken
        // and the receipt printed (DR-7, SEC-E20-04). The lines are priced once here and the writer below walks the same list, so the
        // figure charged, the figure recorded and the figures on the lines are one answer.
        $cartLines = $this->cartLinesFromTheShelf(modifiedCart: $request['modified_cart'], sellerId: $seller->id, taxConfig: $taxConfig);
        foreach ($cartLines as $line) {
            if (!SellerAppCart::namesAVariationOnTheShelf(line: $line['item'], product: $line['product'])) {
                return $this->notAvailableForThisSaleResponse(product: $line['product']);
            }
        }
        $soldIn = StorefrontCatalog::soleMarketOf(products: array_column($cartLines, 'product'));
        $tillCoupon = SellerAppTillCoupon::ofASale(
            code: $request['coupon_code'],
            discountOnTheScreen: $request['coupon_discount_amount'],
            sellerId: $seller->id,
            customerId: $customerId,
            goodsTotal: SellerApiCartPrice::goodsTotal(lines: $cartLines),
            soldIn: $soldIn,
        );
        // A 200 with a message and no `order_id` is the refusal the app shows a cashier, with the cart kept. It reads any other status as
        // a server it never reached: the sale is put away to be sent again and the cart is emptied.
        if ($tillCoupon->refusal !== null) {
            return response()->json(['message' => $tillCoupon->refusal]);
        }

        $sale = SellerAppSale::of(
            lines: $cartLines,
            taxConfig: $taxConfig,
            couponDiscount: $tillCoupon->discount,
            postedExtraDiscount: $request['extra_discount'],
            extraDiscountType: $request['extra_discount_type'],
        );
        if ($paymentMethod === 'wallet' && $sale->amount <= 0) {
            return response()->json(['errors' => [
                ['code' => 'paid_amount', 'message' => translate('You cannot place an order with an amount of zero. Please enter a valid amount.')],
            ]], 403);
        }
        if ($sale->comesToLessThanNothing()) {
            return response()->json(['message' => translate('amount_can_not_be_negative_or_zero')]);
        }
        $payByWallet = $paymentMethod === 'wallet' && $customerId != 0;
        if ($payByWallet) {
            // The one balance is in the platform's money: goods sold in another market's are paid from it on no storefront, and at no till.
            if (!withinTheMarketOf(market: $soldIn, callback: static fn (): bool => app(StorefrontCurrency::class)->hasAWallet())) {
                return response()->json(['message' => translate('the_wallet_is_not_available_in_the_currency_of_this_storefront')]);
            }
            // Asked for as a whole number, because MariaDB finds customer 91 for the word '91abc'.
            $customer = filter_var($customerId, FILTER_VALIDATE_INT) === false
                ? null
                : $this->tillCustomers->withId(customerId: $customerId, sellerId: $shopId);
            if ($customer === null) {
                return response()->json(['message' => translate('Customer_not_found!')]);
            }
            // What they hold in the country the goods are sold in, which is the balance the debit below is taken from.
            if (!$sale->isCoveredBy(walletBalance: app(MarketBalanceReader::class)->wallet(customer: $customer, market: $soldIn))) {
                return $this->walletBalanceNeededResponse();
            }
        }
        if ($paymentMethod == 'cash' && !$isCashOnDelivery && !$sale->isPaidBy(tendered: $tenderedAmount)) {
            return response()->json(['message' => translate('paid_amount_is_less_than_total_amount')], 403);
        }
        // A wallet pays the sale's own figure and a delivery is paid for at the door, so neither reads what was posted.
        if (!$payByWallet && !$isCashOnDelivery && !SellerAppSale::isAPaymentAnOrderCanRecord(posted: $request['paid_amount'])) {
            return response()->json(['errors' => [
                ['code' => 'paid_amount', 'message' => translate('please_enter_a_valid_amount')],
            ]], 403);
        }

        try {
            $generateOrderID = OrderManager::writeOrderRetryingOnDuplicateId(function () use ($request, $seller, $customerId, $tillCoupon, $paymentMethod, $sale, $tenderedAmount, $fulfillment, $isCashOnDelivery, $taxConfig, $deliveryShippingAddress, $payByWallet, $idempotencyKey, $soldIn) {
                // Every product of the sale is locked here, in ascending id order, before a line is priced or taken and before the
                // customer's wallet is touched. InventoryService::lockProductsForSale says why the order is the point.
                app(InventoryService::class)->lockProductsForSale(productIds: collect($request['modified_cart'] ?? [])->pluck('id')->all());
                if ($idempotencyKey !== null && !$this->saleKeys->claim(sellerId: $seller->id, key: $idempotencyKey)) {
                    throw new PosSaleReplayedException(orderId: $this->saleKeys->orderOf(sellerId: $seller->id, key: $idempotencyKey, lock: true));
                }
                $walletDebit = null;
                if ($payByWallet) {
                    // The debit names who took it. The app logs no guard in -- it carries a token the middleware resolves to a
                    // principal -- so this line used to record a movement nobody made; `LedgerActor::signedIn` reads that
                    // principal, which is what the audit trail already records for the same request. The amount is a stored figure, in
                    // the unit the balance is kept in, so nothing converts it here. The order does not exist yet, so the market of the
                    // goods is named with it: named afterwards, the money would already have come out of another market's.
                    $walletDebit = CustomerWalletWriter::write(
                        customerId: $customerId,
                        posting: WalletPosting::ofAStoredFigure(transactionType: 'order_place', amount: $sale->amount, reference: 'order_place_in_pos'),
                        origin: LedgerOrigin::by(actor: LedgerActor::Seller, market: $soldIn),
                    );
                    if ($walletDebit === false) {
                        throw new WalletDebitRefusedException(customerId: $customerId);
                    }
                }

                // The web checkout's own picker, and the panel tills' since the duplicate-key crash was measured on the running
                // store. This till had kept a copy of the OLD rule -- `100000 + Order::all()->count() + 1` -- which differs from
                // it in three ways that all matter: it loaded EVERY order row into memory to count them, once per sale; a gap in
                // the ids (any order ever deleted) made the count smaller than the highest id, so it handed out a number BELOW
                // the top and a new sale could take an id that old records and invoices already name; and its read took no lock,
                // leaving `writeOrderRetryingOnDuplicateId` around this closure as the only thing between two overlapping sales
                // and a 500. The retry stays, because the locking read closes the common case and not every case.
                $generateOrderID = OrderManager::generateNewOrderID();

                // The same priced list the total was taken from, already in ascending product id and already carrying the product each
                // line was read from, so the lines record the shelf's figures and not the request's: `price` and `discount` come off the
                // product through `getOrderDetailsAddData`, and `tax` off the apportioning that worked the total out.
                foreach ($sale->lines as $line) {
                    $cartItem = $line['item'];
                    $orderDetailsData = [
                        'order_id' => $generateOrderID,
                        'product_id' => $cartItem['id'],
                        'product_details' => ReaderOfTheAnswer::writingARecord(write: fn (): string => $line['product_details']->toJson()),
                        'qty' => $cartItem['quantity'],
                        'price' => $line['price'],
                        'seller_id' => $line['product']['user_id'],
                        'tax' => $line['applied_tax_amount'],
                        'tax_model' => $taxConfig['is_included'] ? 'include' : 'exclude',
                        'discount' => $line['discount'] * $cartItem['quantity'],
                        'discount_type' => 'discount_on_product',
                        'delivery_status' => $fulfillment == 'delivery' ? 'pending' : 'delivered',
                        'payment_status' => $isCashOnDelivery ? 'unpaid' : 'paid',
                        'variant' => $line['variant'],
                        'variation' => json_encode($cartItem['variation']),
                        'created_at' => now(),
                        'updated_at' => now()
                    ];
                    self::getProductStockCalculate(cartItem: $cartItem, product: $line['product'], orderId: $generateOrderID);
                    DB::table('order_details')->insert($orderDetailsData);
                    TillTaxRows::record(
                        orderId: $generateOrderID,
                        product: $line['product'],
                        taxConfig: $taxConfig,
                        goods: $line['discounted_price'] * $cartItem['quantity'],
                        tax: $line['applied_tax_amount'],
                        quantity: $cartItem['quantity'],
                        sellerId: $seller->id,
                        sellerType: 'seller',
                        places: $sale->places,
                    );
                }

                $deliveryShippingResponsibility = $fulfillment == 'delivery' ? getWebConfig(name: 'shipping_method') : null;
                $deliveryAddressSnapshot = $this->orderAddresses->snapshot(address: $deliveryShippingAddress);

                $orderData = [
                    'id' => $generateOrderID,
                    'customer_id' => $customerId,
                    'customer_type' => 'customer',
                    'payment_status' => $isCashOnDelivery ? 'unpaid' : 'paid',
                    'order_status' => $fulfillment == 'delivery' ? 'pending' : 'delivered',
                    'seller_id' => $seller->id,
                    'seller_is' => 'seller',
                    'payment_method' => $isCashOnDelivery ? 'cash_on_delivery' : $paymentMethod,
                    'order_type' => 'POS',
                    'shipping_address' => $deliveryShippingAddress?->id,
                    'shipping_address_data' => $deliveryAddressSnapshot ? json_encode($deliveryAddressSnapshot) : null,
                    'shipping_responsibility' => $deliveryShippingResponsibility,
                    'verification_code' => $fulfillment == 'delivery' ? random_int(100000, 999999) : '0',
                    'checked' => 1,
                    // Every amount below is in the unit the lines above are saved in, and the order is stamped from those lines as "these
                    // amounts are in that currency at rate one". What was typed in the money the app shows -- the cash and an extra
                    // discount given as an amount -- is converted by the sale itself, once; the rest was never in any other unit.
                    'extra_discount' => $sale->extraDiscount ?? 0,
                    'extra_discount_type' => $request['extra_discount_type'] ?? null,
                    'order_amount' => $sale->amount,
                    'init_order_amount' => $sale->amount,
                    'total_tax_amount' => $sale->taxAmount,
                    'tax_type' => $taxConfig['SystemTaxVatType'],
                    'paid_amount' => $isCashOnDelivery ? 0 : $sale->paidAmount(paymentMethod: $paymentMethod, tendered: $tenderedAmount),
                    // The coupon's own row, and nothing the body says about it. The bearer decides who pays for the discount when the
                    // order is settled, and it was read from a key of the posted `cart`.
                    'discount_amount' => $tillCoupon->discount ?? 0,
                    'coupon_code' => $tillCoupon->coupon?->code,
                    'discount_type' => $tillCoupon->coupon ? 'coupon_discount' : null,
                    'coupon_discount_bearer' => $tillCoupon->coupon?->coupon_bearer ?? 'inhouse',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                DB::table('orders')->insertGetId($orderData);
                // The till writes its lines before the order row exists, so the order is stamped from them here and the lines take that
                // currency afterwards. Asked any earlier, a line would read an order that is not there yet and record nothing.
                $storefrontSnapshot = app(OrderStorefrontSnapshot::class);
                $storefrontSnapshot->record(orderId: $generateOrderID);
                $storefrontSnapshot->stampTheRowsOfASale(orderId: $generateOrderID);
                CouponRedemption::record($generateOrderID);

                // The debit above was taken before this order existed, so the ledger row it wrote named no sale (E-05). It does now: the
                // order is stamped onto it here, inside the same transaction, which also copies the sale's market off the order's own
                // record -- written a line above by the snapshot. Only columns the row does not already carry are filled, and the actor
                // is not named again: the debit recorded who took it, this records what it was for.
                if ($walletDebit instanceof WalletTransaction) {
                    app(LedgerAttribution::class)->nameTheSourceOf(
                        table: 'wallet_transactions',
                        rowId: $walletDebit->getKey(),
                        origin: LedgerOrigin::order(id: $generateOrderID),
                    );
                    app(WhatAPaymentCovered::class)->ofTheOrders(orderIds: [$generateOrderID], paidBy: WhatAPaymentCovered::WALLET, paymentId: $walletDebit->getKey());
                    app(AWalletSaleAtAShopsTill::class)->record(orderId: $generateOrderID, debit: $walletDebit);
                }
                if ($fulfillment === 'instant') {
                    $this->goodsHandedOver->book(orderId: $generateOrderID, by: LedgerActor::Seller);
                }
                if ($idempotencyKey !== null) {
                    $this->saleKeys->recordOrder(sellerId: $seller->id, key: $idempotencyKey, orderId: $generateOrderID);
                }

                return $generateOrderID;
            });
        } catch (InsufficientStockException $exception) {
            // The transaction has rolled back: no order, no order line, no stock taken and no wallet debit. The response keeps
            // the shape the seller app already reads, so no app build has to change for the refusal to be understood.
            Log::warning('Seller POS sale refused: ' . $exception->getMessage(), ['product_id' => $exception->productId, 'requested' => $exception->requested]);

            return response()->json([
                'product_not_available' => true,
                'message' => trim(($exception->productName ?? '') . ' ' . translate('not_available_for_order_place')),
            ]);
        } catch (WalletDebitRefusedException) {
            return $this->walletBalanceNeededResponse();
        } catch (PosSaleReplayedException $exception) {
            return $exception->orderId === null ? $this->saleWasWrittenOffResponse() : response()->json(['order_id' => $exception->orderId], 200);
        }

        if ($fulfillment === 'instant') {
            $this->goodsHandedOver->thankWhoBroughtTheCustomer(orderId: $generateOrderID, customerId: $customerId);
        }

        if ($isDigitalProduct) {
            $order = Order::with(['details.productAllStatus', 'customer'])->find($generateOrderID);
            $customerEmail = $order?->customer?->email;

            // The sale is committed by now, so a customer who has no e-mail address may not raise: `$order->customer->f_name` on null
            // is an ErrorException and DigitalProductDownloadEvent's $email is typed `string`, so a customer row without an address
            // was a 500 answered for a sale that went through -- the app showing the seller a failure for a receipt the books hold.
            // users.email is nullable in production (2024_08_25_130313_modify_email_column_as_nullable_in_users_table), which is what a
            // customer registered by telephone has. The download e-mail is sent when there is an address to send it to, and the sale is
            // reported either way.
            if ($customerEmail) {
                $data = [
                    'userName' => $order?->customer?->f_name ?? '',
                    'userType' => 'customer',
                    'templateName' => 'digital-product-download',
                    'order' => $order,
                    'subject' => translate('download_Digital_Product'),
                    'title' => translate('congratulations') . '!',
                    'emailId' => $customerEmail,
                ];
                event(new DigitalProductDownloadEvent(email: $customerEmail, data: $data));
            }
        }
        return response()->json(['order_id' => $generateOrderID], 200);
    }

    /**
     * The refusal this payload earns before anything is written, or null when the sale may go ahead. One pass over the lines answers
     * both questions, because both are asked of the same product rows: whether each line can be sold at all, and whether the lines may
     * be sold together on one receipt.
     *
     * The second question answers by throwing, not by returning: OrderMixesSellingCompaniesException is the one refusal every order
     * writer gives for a mixed receipt, and its own render() answers an `api/*` request with 422 {"code":"order_mixes_selling_companies"}
     * -- the same body the customer API already answers, so the app reads one shape from every surface. Answering it as
     * `product_not_available` instead would have told the till a product was out of stock, which is not what happened.
     *
     * @throws OrderMixesSellingCompaniesException
     */
    private function cartRefusalResponse(mixed $modifiedCart, int|string $sellerId): ?JsonResponse
    {
        $products = [];
        foreach ($modifiedCart ?: [] as $cartItem) {
            if (!is_array($cartItem)) {
                continue;
            }

            $product = $this->ownedCartProduct(cartItem: $cartItem, sellerId: $sellerId);
            // A line of fewer than one unit is refused here for every kind of product. Only the stock writer refused one, and it is not
            // asked about a digital line, so minus one digital unit was sold for minus its price and took that much off the receipt.
            if (!$product || !TillCart::isAQuantityATillMaySell($cartItem['quantity'] ?? null) || $cartItem['quantity'] > $product['current_stock']) {
                return $this->notAvailableForThisSaleResponse(product: $product);
            }
            $products[] = $product;
        }

        // A counter sale is a sale: one order may name one country and one selling company (D1-02). The products this loop has already
        // read are judged here, so nothing new is queried, and the answer comes before the stock is taken and before the order and its
        // lines are written. It is above the wallet block for the same reason the two panels are: nothing has been charged yet, so a
        // refused receipt leaves the balance where it was.
        OneSellingCompanyPerOrder::assertProductsBelongToOne(products: $products);

        // And the market of those goods has to be one that may still sell (D1-16, owner decision I2-09). Thrown rather than answered with
        // a key, like the rule above it: `StorefrontNotSellableException` renders itself as the same 422 `storefront_not_sellable` the
        // customer-facing routes answer, so a till and a shopper are told the same thing in the same words, in the market's own message
        // where a person has written one. Silent while storefronts are off.
        $marketThatMayNotSell = app(PointOfSaleSaleRule::class)->marketThatMayNotSell(products: $products);
        if ($marketThatMayNotSell !== null) {
            throw new StorefrontNotSellableException(countryCode: $marketThatMayNotSell);
        }

        return null;
    }

    private function notAvailableForThisSaleResponse(?Product $product): JsonResponse
    {
        return response()->json([
            'product_not_available' => true,
            'message' => trim(($product['name'] ?? '') . ' ' . translate('not_available_for_order_place')),
        ]);
    }

    /**
     * The cart line's product, within the markets the token was granted (K-09), or null.
     *
     * The one read both the line writer and `cartRefusalResponse()` reach a product through, so the bound is asked once and the
     * refusal is the one already written: a product outside the grant comes back null and the sale is answered
     * `product_not_available`, which is the same answer a product that is not there earns. The grant and not the working market,
     * for the reason `get_product_by_barcode` gives: a cart line names a product id the caller already holds.
     */
    private function ownedCartProduct(array $cartItem, int|string $sellerId): ?Product
    {
        return $this->markets->narrowQuery(Product::ofSeller(sellerId: $sellerId)->where(['id' => $cartItem['id']]))->with(['digitalVariation', 'clearanceSale' => function ($query) {
            return $query->active();
        }])->withCount('reviews')->first();
    }

    /**
     * The sale's own lines as the shelf prices them: one entry per posted line, in ascending product id, each carrying the product the
     * server read and the figures `getOrderDetailsAddData` took off it. {@see SellerAppSale} takes the cart's discounts and the tax from here.
     *
     * Ascending product id because `generateOrder` locks in that order and the line writer walks this same list: two sales never lock
     * the same product rows in opposite orders.
     *
     * A posted line whose product this seller may not reach is left out, exactly as the line writer left it out -- `cartRefusalResponse`
     * has already refused the whole sale in that case, so this is the shape of a path that cannot be reached rather than a second answer.
     *
     * @return list<array{item: array<string, mixed>, product: \App\Models\Product, quantity: int|float, price: float, discount: float,
     *     product_details: mixed, variant: mixed}>
     */
    private function cartLinesFromTheShelf(mixed $modifiedCart, int|string $sellerId, array $taxConfig): array
    {
        $lines = [];
        foreach (collect($modifiedCart ?: [])->sortBy('id') as $cartItem) {
            if (!is_array($cartItem)) {
                continue;
            }

            $product = $this->ownedCartProduct(cartItem: $cartItem, sellerId: $sellerId);
            if (!$product) {
                continue;
            }

            // The tax rates, and only where the platform's tax type reads them off the product. Loaded on the row rather than eagerly in
            // `ownedCartProduct()` so an order-wise sale -- every sale today -- costs the queries it costs now, and `is_active` is asked
            // exactly as `pos/get-tax-amount` asks it.
            $product->loadMissing(TillPricingRelations::taxesInForce(taxConfig: $taxConfig));

            $fromTheShelf = self::getOrderDetailsAddData(cartItem: $cartItem, product: $product);
            $lines[] = [
                'item' => $cartItem,
                'product' => $product,
                'quantity' => $cartItem['quantity'],
                'price' => (float) $fromTheShelf['price'],
                'discount' => (float) $fromTheShelf['productDiscount'],
                'product_details' => $fromTheShelf['product'],
                'variant' => $fromTheShelf['variant'],
            ];
        }

        return $lines;
    }

    private function idempotencyKeyOf(Request $request): ?string
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));

        return $key === '' ? null : $key;
    }

    private function saleWasWrittenOffResponse(): JsonResponse
    {
        return response()->json(['code' => 'sale_written_off', 'message' => translate('this_sale_was_written_off_by_the_shop')], 409);
    }

    private function walletBalanceNeededResponse(): JsonResponse
    {
        return response()->json([
            'need_balance' => true,
            'message' => translate('need_Sufficient_Amount_Balance')
        ]);
    }

    public function get_invoice(Request $request):JsonResponse
    {
        $seller = $request->seller;
        // `BusinessSetting::where(...)->first()->value` was a 500 wherever the row is not installed, which is #245's family:
        // `getWebConfig` answers null for a missing row, and null == 0 holds, so the till is refused rather than crashed.
        if ($seller->pos_status == 0 || getWebConfig(name: 'seller_pos') == 0) {
            return response()->json(['message' => translate('access_Denied')], 403);
        }

        // One order read by its id, bound like the order list (K-09): a till receipt is an order detail by another name.
        // `seller_is` stays in the where: an in-house order can carry this seller's id, and it is not theirs to read.
        $orders = $this->markets->narrowOrders(Order::with('details', 'shipping')->where(['seller_id' => $seller['id'], 'seller_is' => 'seller']))
            ->find($request['id']);
        if ($orders) {
            foreach ($orders['details'] as $order) {
                $order['product_details'] = Helpers::product_data_formatting(json_decode($order['product_details'], true));
            }
            $this->nameTheCompanyThatSold($orders);
        }

        return response()->json($orders, 200);
    }

    /**
     * Who sold a counter sale and under which number (GCC-13, D1-03), for the receipt the seller app prints: the lines and the number every other copy
     * of this order's invoice prints. Neither key is there for a sale that records no company or while numbering is off, so the answer is then what it was.
     */
    private function nameTheCompanyThatSold(Order $order): void
    {
        $invoiceNumber = app(InvoiceNumberAllocator::class)->allocate($order);
        $issuerLines = OrderInvoiceIssuer::lines($order);

        if ($invoiceNumber !== null) {
            $order['invoice_number'] = $invoiceNumber;
        }

        if ($issuerLines !== null) {
            $order['invoice_issuer'] = array_map(
                static fn (array $line): array => ['label' => $line['label'] === null ? null : OrderInvoiceIssuer::wordsOf($line['label']), 'value' => $line['value']],
                $issuerLines,
            );
        }
    }
}
