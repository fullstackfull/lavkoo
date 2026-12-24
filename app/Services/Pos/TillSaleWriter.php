<?php

namespace App\Services\Pos;

use App\Contracts\Repositories\DigitalProductVariationRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\StorageRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\SessionKey;
use App\Events\DigitalProductDownloadEvent;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\WalletDebitFailedException;
use App\Models\WalletTransaction;
use App\Services\CartService;
use App\Services\Checkout\PointOfSaleSaleRule;
use App\Services\Coupon\CouponRedemption;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use App\Services\Marketplace\InventoryService;
use App\Services\OrderDetailsService;
use App\Services\OrderService;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\POSService;
use App\Services\Settlement\AWalletSaleAtAShopsTill;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\OneSellingCompanyPerOrder;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Wallet\MarketBalanceReader;
use App\Utils\OrderManager;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as CartLines;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\TaxModule\app\Traits\VatTaxManagement;

/**
 * The counter sale, written once for both panels.
 *
 * The admin till and the vendor till held a copy of this each: 339 and 335 lines sharing 1,480 runs of 25 normalised tokens, the largest
 * duplicated pair in the application by `docs/gcc/tools/which_figures_are_worked_out_twice.php`. They differed in FOUR facts, all of
 * them the panel -- the ledger actor of the wallet debit, the product scope of the two reads, and the `addedBy` that becomes
 * `orders.seller_is` and chooses which guard's id becomes `orders.seller_id` -- and in one PLACE, the walk-in digital refusal, which had
 * drifted between them. So the role is a parameter here ({@see LedgerActor}, the guard the cashier is signed in under) and the sale is
 * written once.
 *
 * It is not a refactor of the arithmetic: every figure, lock, rounding rule, refusal and answer shape is the one the two copies had, and
 * what the sale costs is still the server's own figure rather than the one the browser posted: `PosSaleTotal`'s integer total, or the
 * checkout's where {@see HowATillCountsASale} has the tills follow it. The one deliberate change is the
 * refusal ORDER, named in the commit that moved it: the walk-in digital refusal is made where the ADMIN copy made it, before the cart is
 * priced, because it is a pure session read that needs no product rows.
 *
 * Answers rather than throws, like the copies it replaces: neither panel's place-order `$.post` defines an `error:` callback, so an
 * exception out of this is a stopped spinner and no message. Every refusal answers in a shape the panel displays.
 */
final class TillSaleWriter
{
    use VatTaxManagement;

    public function __construct(
        private readonly ProductRepositoryInterface                 $productRepo,
        private readonly TillCustomers                              $tillCustomers,
        private readonly OrderRepositoryInterface                   $orderRepo,
        private readonly OrderDetailRepositoryInterface              $orderDetailRepo,
        private readonly DigitalProductVariationRepositoryInterface $digitalProductVariationRepo,
        private readonly StorageRepositoryInterface                 $storageRepo,
        private readonly POSService                                 $POSService,
        private readonly CartService                                $cartService,
        private readonly OrderDetailsService                        $orderDetailsService,
        private readonly OrderService                               $orderService,
        private readonly InventoryService                           $inventoryService,
    )
    {
    }

    /**
     * @param LedgerActor $panel the till's own panel: the guard the cashier is signed in under, which is also what the sale records
     * @throws \Throwable
     */
    public function place(Request $request, LedgerActor $panel): JsonResponse
    {
        $fulfillment = $request['fulfillment'] == 'delivery' ? 'delivery' : 'instant';
        // Cash for a delivery order is collected on delivery, so the tendered
        // amount is neither required nor recorded here — same as a web COD order.
        $paidAmount = ($request['type'] == 'cash' && $fulfillment == 'instant') ? ($request['paid_amount'] ?? 0) : null;
        $cartId = session(SessionKey::CURRENT_USER);
        // The posted `amount` decides none of the money below any more; $saleAmount does. It is still what the
        // tendered cash is measured against, because that comparison is between two figures the panel itself produced
        // — the total it displayed and the cash the cashier says was handed over — and the panel's cart summary still
        // adds its lines up in floats. Measuring the cash against the server's figure instead would refuse a cashier
        // who tendered exactly what the panel showed.
        $condition = $this->POSService->checkConditions(amount: $request['amount'], paidAmount: $paidAmount);
        if ($condition == 'true') {
            return response()->json();
        }
        $userId = $this->cartService->getUserId();
        $shop = $this->tillCustomers->shopOf(panel: $panel);
        // The counter is named after its customer in the session, and a tab is resumed under a name the browser posts, so the sale asks
        // again whether this till may sell to them. Nothing has been written or charged here.
        if (!$this->tillCustomers->maySellTo(customerId: $userId, sellerId: $shop)) {
            ToastMagic::error(translate('no_customer_found'));
            return response()->json();
        }
        if ($userId == 0 && $fulfillment == 'delivery') {
            return response()->json(['checkProductTypeForWalkingCustomer' => true, 'message' => translate('To_place_a_delivery_order') . ',' . translate('_kindly_select_a_customer_or_fill_up_the_“Add_New_Customer”_form') . '.']);
        }
        $checkProductTypeDigital = $this->cartService->checkProductTypeDigital(cartId: $cartId);
        if ($userId == 0 && $checkProductTypeDigital) {
            return response()->json(['checkProductTypeForWalkingCustomer' => true, 'message' => translate('To_order_digital_product') . ',' . translate('_kindly_fill_up_the_“Add_New_Customer”_form') . '.']);
        }
        // What the sale costs is the server's own figure: worked out from the cart the server holds and the prices in
        // the database, and added up in whole minor units. App\Services\Pos\PosSaleTotal says why neither half of
        // that is optional — `amount` was a figure the browser posted, and the panel's own addition loses a minor unit
        // to binary floats on ordinary carts.
        //
        // It is settled HERE, before the transaction, because the balance a wallet sale is refused on and the money it
        // then takes have to be the same figure, and that refusal happens outside the transaction. This locks nothing
        // and writes nothing, so it changes neither which rows the transaction locks nor the order it does its work
        // in: the ordered product lock is still the first thing inside it, the debit still comes after that lock, and
        // the order id is still chosen inside it after the lock. It reads the product rows once more, unlocked; the
        // read inside the transaction stays where it is, after the lock, so the rows the sale is WRITTEN from are
        // still the locked ones.
        //
        // The one refusal PosSaleTotal can raise — a line that cannot be counted in 64-bit integers — is caught here
        // rather than left to throw. Neither panel's place-order $.post defines an `error:` callback (reviewer B, F6),
        // so an exception out of this action shows the cashier a stopped spinner and nothing else. That is a
        // pre-existing hole this lane does not widen: every refusal it adds answers in a shape the panel displays.
        $cartProducts = $this->cartProductsForPricing(cartId: $cartId, panel: $panel);
        // The figures of the sale are in the money of its goods, and so are converted to the stored unit in it. A panel serves no storefront, so asked
        // bare it would convert dinars at the riyal's rate: 30.702 handed over in cash would be recorded as 8.1872 paid. Nothing is put in force for
        // goods of the default market, or of none. Only a conversion goes in here: the market in force also decides the TAX, and the lines, the tax
        // rows and the screen are taxed outside it.
        $market = StorefrontCatalog::soleMarketOf(products: $cartProducts);
        try {
            $saleTotal = $this->cartService->getPosSaleTotal(
                cartName: $cartId,
                customerId: $userId,
                products: $cartProducts,
            );
        } catch (InvalidArgumentException $exception) {
            Log::warning('POS sale refused: ' . $exception->getMessage(), ['cart' => $cartId]);
            ToastMagic::error(translate('You cannot place an order with an amount of zero. Please enter a valid amount.'));

            return response()->json();
        }
        // Null as the setting ships, and then every figure below is `PosSaleTotal`'s, converted where it always was. Where the tills follow the
        // checkout it is the one figure of this sale instead, already in the unit the order and the wallet are kept in
        // ({@see HowATillCountsASale}).
        $countedSale = HowATillCountsASale::followsTheCheckout()
            ? $this->cartService->getSaleCountedAsTheCheckout(
                cartList: $this->linesInTheOrderTheyAreTaken(cartId: $cartId),
                cartName: $cartId,
                products: $cartProducts,
            )
            : null;
        $saleAmount = $countedSale?->amount ?? $saleTotal->amount();

        // `count($cartListSession) > 0` below counts cart LINES, not lines this till can sell, and the sale's own loop
        // skips a line whose product is no longer in the catalogue. So a cart whose every line names a deleted product
        // wrote an order row with NO lines and charged for it — the posted figure before this branch, and nothing at
        // all after it, with the tendered cash still recorded, which left paid_amount ABOVE order_amount and had the
        // readiness probe count the row as overpaid (reviewer B, F8). The seller app's till was given a refusal for
        // exactly this; these two were not. It is the same key and the same answer shape, so the panel reloads and
        // shows the toast. It cannot pre-empt the `stockShortfall` answer the base's own test pins for a line of fewer
        // than one unit: that line's product EXISTS, so it is priced and counted here and refused where it belongs, by
        // InventoryService::takeForSale.
        if ($saleTotal->lineCount() === 0) {
            ToastMagic::error(translate('a_sale_needs_at_least_one_product'));
            return response()->json();
        }

        // A counter sale is a sale: one order may name one country and one selling company (D1-02). The products the
        // till already loaded to price the cart are judged here, before the stock is taken and before the order and
        // its lines are written, so a till holding two countries' products sells neither of them on one receipt. It
        // sits above the wallet block on purpose: nothing has been written or charged at this point, so a refusal
        // leaves the balance exactly where it was.
        if (OneSellingCompanyPerOrder::productsSpanMoreThanOne(products: $cartProducts)) {
            ToastMagic::error(translate('Product_is_unavailable'));
            return response()->json();
        }

        // And the market of those goods has to be one that may still sell (D1-16, owner decision I2-09: a NEW counter sale follows the
        // country of its products and respects the sale gate and the market's state, while orders already placed keep being processed).
        // Asked of the same products, in the same place and for the same reason as the rule above: nothing has been written or charged
        // here, so a refusal leaves the stock, the balance and the receipt exactly where they were. Silent while storefronts are off,
        // which is every installation today, so a Saudi till is unchanged.
        $marketThatMayNotSell = app(PointOfSaleSaleRule::class)->marketThatMayNotSell(products: $cartProducts);
        if ($marketThatMayNotSell !== null) {
            ToastMagic::error(translate('storefront_not_open_for_checkout_yet'));
            return response()->json();
        }

        // The debit itself is made inside the sale's transaction below. A sale this panel refuses for want of stock must not
        // leave the customer's wallet lighter, which is what a debit taken before the stock was checked would do.
        $payByWallet = $request['type'] == 'wallet' && $userId != 0;
        if ($payByWallet) {
            // The one balance is in the platform's money: goods sold in another market's are paid from it on no storefront, and at no till.
            if (!withinTheMarketOf(market: $market, callback: static fn (): bool => app(StorefrontCurrency::class)->hasAWallet())) {
                ToastMagic::error(translate('the_wallet_is_not_available_in_the_currency_of_this_storefront'));
                return response()->json();
            }
            $customer = $this->tillCustomers->withId(customerId: $userId, sellerId: $shop);
            // What they hold in the country the goods are sold in, which is the balance the debit below is taken from.
            $customerBalance = $customer === null ? null : app(MarketBalanceReader::class)->wallet(customer: $customer, market: $market);
            // A sale that does not cost a positive amount cannot be paid for out of a wallet, and the balance
            // comparison alone does not say so: `$balance < -100` is false of every balance, so a cart discounted past
            // its own lines would pass it and then CREDIT the customer — CustomerWalletWriter treats `order_place`
            // as a debit, and a debit of a negative amount adds to the balance. The panel's own discount route already
            // refuses such a cart (POSController::updateDiscount answers 'amount_low' when the total would go below
            // zero), so this is the second line of that defence rather than the first. It is deliberately NOT applied
            // to the sale as a whole: a line of
            // fewer than one unit also comes to less than nothing, and that is refused where it belongs, by
            // InventoryService::takeForSale, with the `stockShortfall` answer the panel reads.
            if ($saleAmount <= 0) {
                ToastMagic::error(translate('You cannot place an order with an amount of zero. Please enter a valid amount.'));
                return response()->json();
            }
            $isShortOfTheSale = $countedSale !== null
                ? !$countedSale->isCoveredBy(walletBalance: $customerBalance)
                : $customerBalance < withinTheMarketOf(
                    market: $market,
                    callback: static fn (): float|int => currencyConverter(amount: $saleAmount),
                );
            if ($isShortOfTheSale) {
                ToastMagic::error(translate('need_Sufficient_Amount_Balance'));
                return response()->json();
            }
        }

        $taxConfig = self::getTaxSystemType();
        $cart = session($cartId);

        $cartListSession = $this->linesInTheOrderTheyAreTaken(cartId: $cartId);

        if (count($cartListSession) > 0) {
            try {
                $orderId = OrderManager::writeOrderRetryingOnDuplicateId(function () use ($request, $cartId, $cartListSession, $cart, $taxConfig, $userId, $saleTotal, $countedSale, $saleAmount, $paidAmount, $fulfillment, $payByWallet, $panel, $market) {
                // Every product of the sale is locked here, in ascending id order, before a line is priced or taken. See
                // InventoryService::lockProductsForSale for why the order is the point.
                $this->inventoryService->lockProductsForSale(productIds: $cartListSession->pluck('id')->all());

                // The debit comes after that lock, not before it. Two reasons, both measured: the lock is this sale's only
                // ordered lock, and taking the customer's row first put the two in an order nothing else follows; and the
                // debit's unlocked read of the customer was the transaction's first consistent read, which fixed the
                // REPEATABLE READ snapshot the order id is then checked against, so an overlapping sale's order was invisible
                // and its id was chosen again.
                $walletDebit = null;
                if ($payByWallet) {
                    // The answer is checked, because this call is what MAKES the sale paid and it has two ways of
                    // doing nothing and saying so: it returns false outright when the `wallet_status` setting is off,
                    // and false again if its own save throws. Both answers were discarded, so the till wrote an order
                    // marked payment_status 'paid' with no wallet_transactions row and the balance untouched —
                    // measured at this branch's base and at its head alike (reviewer A, F6). Throwing here rolls the
                    // whole sale back the way an InsufficientStockException already does, which is the only honest
                    // answer: a wallet sale that took nothing is not a sale.
                    $walletDebit = $this->debitTheWallet(
                        customerId: $userId,
                        posting: $countedSale !== null
                            ? WalletPosting::ofAStoredFigure(transactionType: 'order_place', amount: $saleAmount, reference: 'order_place_in_pos')
                            : withinTheMarketOf(
                                market: $market,
                                callback: static fn (): WalletPosting => WalletPosting::of(transactionType: 'order_place', amount: $saleAmount, reference: 'order_place_in_pos'),
                            ),
                        panel: $panel,
                        market: $market,
                    );
                    if (!$walletDebit) {
                        throw new WalletDebitFailedException(userId: $userId, amount: $saleAmount);
                    }
                }

                $products = $this->productRepo->getListWithScope(
                    filters: TillProductScope::of(panel: $panel),
                    whereIn: ['id' => $cartListSession->pluck('id')->toArray()],
                    relations: TillPricingRelations::atAPanel(),
                    dataLimit: 'all',
                );
                $totalDiscountedPrice = $this->cartService->getCartTotalDiscountPrice(session($cartId), $products, $userId);

                // Counting the rows and adding one picks the SAME number for two sales that overlap, and the second insert
                // dies on the primary key: a lawful sale lost to a 500. generateNewOrderID is the web checkout's own picker,
                // written for that crash, and its read is a locking one, so the second sale waits and reads the id the first
                // one just wrote.
                $orderId = OrderManager::generateNewOrderID();
                foreach ($cartListSession as $lineKey => $item) {
                    if (is_array($item)) {
                        $product = $products->firstWhere('id', $item['id']);
                        if ($product) {
                            $price = $item['price'];

                            $digitalProductVariation = $this->digitalProductVariationRepo->getFirstWhere(params: ['product_id' => $item['id'], 'variant_key' => $item['variant']], relations: ['storage']);
                            if ($product['product_type'] == 'digital' && $digitalProductVariation) {
                                $price = $digitalProductVariation['price'];

                                if ($product['digital_product_type'] == 'ready_product') {
                                    $getStoragePath = $this->storageRepo->getFirstWhere(params: [
                                        'data_id' => $digitalProductVariation['id'],
                                        "data_type" => "App\Models\DigitalProductVariation",
                                    ]);
                                    $product['digital_file_ready'] = $digitalProductVariation['file'];
                                    $product['storage_path'] = $getStoragePath ? $getStoragePath['value'] : 'public';
                                }
                            } elseif ($product['digital_product_type'] == 'ready_product' && !empty($product['digital_file_ready'])) {
                                $product['storage_path'] = $product['digital_file_ready_storage_type'] ?? 'public';
                            }

                            $cartSubTotalCalculation = $this->cartService->getCartSubtotalCalculation(
                                product: $product,
                                cartItem: $item,
                                totalDiscountedPrice: $totalDiscountedPrice,
                                cartName: $cartId,
                            );
                            $lineTax = $countedSale?->taxOfLine(line: $lineKey) ?? $cartSubTotalCalculation['appliedTaxAmount'];

                            $orderDetail = $this->orderDetailsService->getPOSOrderDetailsData(
                                orderId: $orderId, item: $item,
                                product: $product, price: $price, tax: $lineTax,
                                // The derived discount, not the one the cart froze when the line was added. It is the same
                                // instrument the order's own total is built from, so the line and the sale cannot disagree.
                                discount: $cartSubTotalCalculation['discountOnProduct'],
                                fulfillment: $fulfillment, paymentType: $request['type']
                            );

                            // The shelf, the variant and the movement row in one call, under the lock taken above, by the same
                            // rule the web checkout follows: a line the shelf cannot cover throws and the whole sale rolls back.
                            // The till used to floor the shortfall at zero and sell anyway, charging for units it did not have.
                            if ($product['product_type'] == 'physical') {
                                $this->inventoryService->takeForSale(
                                    productId: $product['id'],
                                    quantity: (int) $item['quantity'],
                                    variant: $item['variant'],
                                    referenceType: 'pos_order',
                                    referenceId: $orderId,
                                );
                            }
                            $this->orderDetailRepo->add(data: $orderDetail);

                            $finalAmount = $cartSubTotalCalculation['productSubtotal'];
                            TillTaxRows::record(
                                orderId: $orderId,
                                product: $product,
                                taxConfig: $taxConfig,
                                goods: $finalAmount,
                                tax: $lineTax,
                                quantity: $item['quantity'],
                                sellerId: $product['seller_id'],
                                sellerType: $product['seller_is'],
                                places: $countedSale?->places,
                            );
                        }
                    }
                }

                $order = $this->orderService->getPOSOrderData(
                    orderId: $orderId,
                    cart: $cart,
                    amount: $saleAmount,
                    // The sale's own integer tax, not the float accumulated beside it: an order charged in whole
                    // minor units recorded a tax that was not one (13.563 on a two-decimal store), so the row did
                    // not add up to itself. Reviewer A's F4 and reviewer B's F3.
                    totalTaxAmount: $countedSale?->taxAmount ?? $saleTotal->taxAmount(),
                    paidAmount: match (true) {
                        $paidAmount === null => $request['type'] == 'cash' ? 0 : $saleAmount,
                        $countedSale !== null => $countedSale->paidInCash(tendered: (float) $paidAmount),
                        default => $paidAmount,
                    },
                    paymentType: $request['type'],
                    addedBy: $panel->value,
                    userId: $userId,
                    fulfillment: $fulfillment,
                    figuresAreStored: $countedSale !== null,
                    market: $market,
                );
                $this->orderRepo->add(data: $order);

                // The market this sale belongs to, taken from the one country of its own lines and never from the request (I2-09, GCC-05).
                // A till sale recorded nothing at all, so a Kuwaiti sale was read everywhere as the default market's: its money, the
                // notifications about it, the company on its invoice and the wallet its refund would reach. The lines are saved above, which
                // is what this reads. It is silent while storefronts are off or before the order column exists, so a Saudi till is unchanged,
                // and it never rewrites a record an order already has.
                $storefrontSnapshot = app(OrderStorefrontSnapshot::class);
                $storefrontSnapshot->record(orderId: $orderId);
                // And then the LINES, which carried no currency at all while the order above carried one. A line's own amount is read by
                // the invoice, the seller's statement and the refund, and every one of them falls back to the platform's settings when the
                // line says nothing -- so a Kuwaiti till sale had its dinars printed as riyals line by line, under an order row that said
                // dinars. The seller API's till already did this (RestAPI/v3/seller/POSController); these two panel tills did not. It has
                // to come AFTER record(), which is what gives it the code to copy, and it writes nothing for an order that records none.
                $storefrontSnapshot->stampTheRowsOfASale(orderId: $orderId);
                // A coupon spent at a counter is a use of it like any other. Silent while the coupon limits are off, and after record() because
                // the use is counted in the store of the sale.
                CouponRedemption::record($orderId);

                // The debit above was taken before this order existed, so the ledger row it wrote named no sale (E-05). It does now: the
                // order is stamped onto it here, inside the same transaction, which also copies the sale's market off the order's own
                // record -- written a line above by the snapshot. Only columns the row does not already carry are filled, and the actor
                // is not named again: the debit recorded who took it, this records what it was for.
                if ($walletDebit instanceof WalletTransaction) {
                    app(LedgerAttribution::class)->nameTheSourceOf(
                        table: 'wallet_transactions',
                        rowId: $walletDebit->getKey(),
                        origin: LedgerOrigin::order(id: $orderId),
                    );
                    app(WhatAPaymentCovered::class)->ofTheOrders(orderIds: [$orderId], paidBy: WhatAPaymentCovered::WALLET, paymentId: $walletDebit->getKey());
                    app(AWalletSaleAtAShopsTill::class)->record(orderId: $orderId, debit: $walletDebit);
                }

                return $orderId;
            });
            } catch (WalletDebitFailedException $exception) {
                // The transaction has rolled back: no order, no order line, no stock taken, and the balance is what it
                // was. The refusal uses the same answer shape and the same message as the balance refusal above, so the
                // panel reloads and shows the toast rather than the operator seeing a 500 with no message at all.
                Log::warning('POS wallet sale refused: ' . $exception->getMessage(), ['user_id' => $exception->userId]);
                ToastMagic::error(translate('need_Sufficient_Amount_Balance'));

                return response()->json();
            } catch (InsufficientStockException $exception) {
                // The transaction has rolled back: no order, no order line, no stock taken and no wallet debit. The cart is
                // left as it was so the cashier can change the quantity and try again.
                Log::warning('POS sale refused: ' . $exception->getMessage(), ['product_id' => $exception->productId, 'requested' => $exception->requested]);
                ToastMagic::error(translate('not_enough_stock_to_place_this_order'));

                return response()->json(['stockShortfall' => true, 'message' => translate('not_enough_stock_to_place_this_order')]);
            }

            // Past the commit: everything from here has a side effect the database cannot undo.
            if ($checkProductTypeDigital) {
                $order = $this->orderRepo->getFirstWhere(params: ['id' => $orderId], relations: ['details.productAllStatus']);
                $customerEmail = $order?->customer?->email;

                // The sale is committed by now, so a customer with no e-mail address may not raise: `$order->customer['email']` on null
                // is an ErrorException and DigitalProductDownloadEvent's $email is typed `string`, so either state was a 500 answered
                // for a sale that went through -- and the place-order $.post defines no `error:` callback, so the cashier saw a stopped
                // spinner over a receipt the books already hold, and rang the sale up again. `users.email` is nullable in production
                // (2024_08_25_130313_modify_email_column_as_nullable_in_users_table), which is what a customer registered by telephone
                // has; the row can also be gone, the account having been closed between the ring-up and this line. The download e-mail
                // is sent when there is an address to send it to, and the sale is reported either way.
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
            session()->forget($cartId);
            session(['last_order' => $orderId]);
            $this->cartService->getNewCartId();
            ToastMagic::success(translate('order_placed_successfully'));
        }

        return response()->json();
    }

    /**
     * The products of the cart, priced before the sale's transaction opens, in the panel's own scope.
     *
     * {@see TillProductScope} is the scope rule, and it is the whole of the difference between the two panels here: a vendor's cart can
     * hold a line for a product that is not theirs, and the sale must neither price it nor take its stock.
     */
    private function cartProductsForPricing(string $cartId, LedgerActor $panel): Collection|LengthAwarePaginator
    {
        return $this->productRepo->getListWithScope(
            filters: TillProductScope::of(panel: $panel),
            whereIn: ['id' => $this->cartService->filterSessionCartList(cart: session($cartId))->pluck('id')->toArray()],
            relations: TillPricingRelations::atAPanel(),
            dataLimit: 'all',
        );
    }

    /**
     * The lines of the cart in ascending product id order, numbered in it.
     *
     * The decrement follows the same order as the lock the sale takes: the lock makes concurrent sales take rows in one order, and taking them
     * in a different order afterwards would put two sales' writes back out of step. PosStockDecrementOrderTest asserts the decrements
     * themselves ascend.
     */
    private function linesInTheOrderTheyAreTaken(string $cartId): CartLines
    {
        return $this->cartService->filterSessionCartList(cart: session($cartId))
            ->sortBy(static fn (array $cartItem): int => (int) ($cartItem['id'] ?? 0))
            ->values();
    }

    /**
     * The debit, through the one locked wallet writer (E-03).
     *
     * The copies called `CustomerTrait::createWalletTransaction`, which is a one-line delegation to this writer for every type but
     * `loyalty_point`; both POS order controllers already imported the writer without using it. The posting is built exactly as that
     * delegation builds it for a sale, so the row, the balance check and the rollback are the ones the copies had. It is taken before the
     * order exists, so it names the market of the goods itself: named afterwards, the money would already have come out of another one's.
     */
    private function debitTheWallet(int $customerId, WalletPosting $posting, LedgerActor $panel, ?string $market): bool|WalletTransaction
    {
        return CustomerWalletWriter::write(customerId: $customerId, posting: $posting, origin: LedgerOrigin::by(actor: $panel, market: $market));
    }
}
