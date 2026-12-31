<?php

use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\DueOfAnEditedOrder;
use App\Services\Payments\PricesAPaymentStartedWith;
use App\Enums\Address\AddressChannel;
use App\Events\AddFundToWalletEvent;
use App\Models\AdminWallet;
use App\Services\Marketplace\PlatformWalletChain;
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\Address\OrderAddressService;
use App\Services\Checkout\BundleOffers;
use App\Services\Checkout\OrderRefused;
use App\Services\Identity\CustomerPhone;
use App\Services\Identity\RegisteredCustomer;
use App\Services\Identity\PasswordOfAPendingAccount;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Notification\MessageLanguage;
use App\Services\Payments\AuctionCommissionRegister;
use App\Services\Payments\OneAccountPerRegistration;
use App\Services\Payments\PaymentFollowUps;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Payments\PaymentThatKeptNoBasket;
use App\Services\Payments\VisitOfAPayment;
use App\Services\Profiles\Credit\OrderCredit;
use App\Services\Payments\WhatWasPaidMatchesTheOrder;
use App\Services\Payments\WalletTopUpRegister;
use App\Services\Payments\WhatAPaymentIsWorth;
use App\Services\Settings\StoredCredentials;
use App\Services\Storefront\AcceptedLegalTexts;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\PaymentStorefront;
use App\Services\Storefront\StorefrontTax;
use App\Utils\Convert;
use App\Utils\OrderManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use Modules\TaxModule\app\Models\Tax;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use App\Services\Checkout\UnitsHeldWhilePaying;

if (!function_exists('digital_payment_success')) {
    /** The gateway reports back in a request that names no storefront, so the order is built in the storefront the payment was started in. */
    function digital_payment_success($paymentData): void
    {
        PaymentStorefront::ofThePayment(payment: $paymentData, callback: static function () use ($paymentData): void {
            if (app(PaymentThatKeptNoBasket::class)->isLeftToAPerson(payment: $paymentData)) {
                Log::critical('payments.paid_and_its_basket_was_not_kept', ['payment' => $paymentData['id'] ?? null, 'reference' => $paymentData['transaction_id'] ?? null]);
                app(PaymentFollowUps::class)->orderWasNotBuilt(payment: $paymentData, why: PaymentFollowUps::BASKET_NOT_KEPT);

                return;
            }

            try {
                app(VisitOfAPayment::class)->during(payment: $paymentData, callback: static fn () => digital_payment_place_orders($paymentData));
            } catch (\Throwable $failure) {
                // The money is taken: written down first, and then whoever settled the payment is told as before.
                app(PaymentFollowUps::class)->orderWasNotBuilt(payment: $paymentData, why: $failure);

                throw $failure;
            }
        });
    }
}

if (!function_exists('digital_payment_place_orders')) {
    function digital_payment_place_orders($paymentData): void
    {
        if (!isset($paymentData) || $paymentData['is_paid'] != 1) {
            return;
        }

        // A gateway delivers a callback more than once and a recovery asks again: one payment builds one order.
        if (PaymentSettlementScope::hasOrderFor(transactionId: $paymentData['transaction_id'] ?? null)) {
            app(PaymentFollowUps::class)->ordersStandAgainst(payment: $paymentData);

            return;
        }

        $additionalData = json_decode($paymentData['additional_data'], true);

        $newCustomer = null;
        $holder = null;
        $newCustomerInfo = $additionalData['new_customer_info'] ?? null;

        if ($newCustomerInfo) {
            // One guest asking to be registered while paying gets ONE account. This find-or-create sits before and outside
            // every transaction of the settlement, so two deliveries of one callback both missed the lookup and both
            // inserted: the orders of a payment were already single (App\Services\Payments\OneOrderPerPayment, claimed
            // inside the order's transaction) while the customer was still double. The claim is dormant until its own
            // migration has run.
            $newCustomer = app(OneAccountPerRegistration::class)->registerOnce(
                email: $newCustomerInfo['email'] ?? null,
                phone: $newCustomerInfo['phone'] ?? null,
                find: static fn () => RegisteredCustomer::under(email: $newCustomerInfo['email'], phone: $newCustomerInfo['phone']),
                create: static fn () => User::create([
                    'name' => $newCustomerInfo['name'],
                    'f_name' => $newCustomerInfo['name'],
                    'l_name' => $newCustomerInfo['l_name'],
                    'email' => $newCustomerInfo['email'],
                    'phone' => $newCustomerInfo['phone'],
                    'is_active' => 1,
                    'password' => PasswordOfAPendingAccount::hashIn($newCustomerInfo),
                    'referral_code' => $newCustomerInfo['referral_code'],
                ]),
            );
            // An account that was there before this payment keeps what its holder chose: whoever paid has not proved to be them.
            if ($newCustomer->wasRecentlyCreated) {
                app(MarketingConsentChoice::class)->recordTheCarriedAnswers(
                    customerId: (int) $newCustomer->id,
                    answers: $newCustomerInfo['marketing_consent'] ?? null,
                );
            }

            // An account that was there before this payment receives the order and nothing else. A number typed at a checkout does not prove whose
            // it is, so the typed address does not join the account's address book, and what is written about the order goes to the e-mail address
            // the ACCOUNT holds. Nobody is signed in by a settlement, whichever of the two it is.
            $holder = CustomerPhone::isChecked() && !$newCustomer->wasRecentlyCreated ? $newCustomer : null;

            if ($additionalData['is_guest'] && $holder === null) {
                foreach ([$additionalData['address_id'] ?? null, $additionalData['billing_address_id'] ?? null] as $guestAddressId) {
                    ShippingAddress::where(['customer_id' => $additionalData['customer_id'], 'is_guest' => 1, 'id' => $guestAddressId])
                        ->update(['customer_id' => $newCustomer['id'], 'is_guest' => 0]);
                }
            }
        }

        session()->put('payment_mode', $additionalData['payment_mode'] ?? 'web');

        $customerId = $additionalData['customer_id'] ?? null;
        $isGuestInOrder = ($additionalData['is_guest_in_order'] ?? 0) == 1;

        // Some gateways call back once the session is gone, and a guest's customer_id can then be missing from the payment.
        // The address of a guest keeps the id the cart was made under.
        if ($isGuestInOrder && empty($customerId) && !empty($additionalData['address_id'])) {
            $customerId = ShippingAddress::where('id', $additionalData['address_id'])->value('customer_id');
        }

        if ($isGuestInOrder && empty($customerId)) {
            throw new \RuntimeException('Guest customer ID could not be resolved for digital payment.');
        }

        // Who pays comes from the stored payment alone. The request that delivers the callback names nobody: it can be a gateway's
        // server call, a replay, the browser of another customer, or one of many payments a recovery settles in one process.
        $registeredPayer = isset($additionalData['is_guest']) && $additionalData['is_guest'] == 0
            ? User::where(['id' => $customerId])->first()
            : null;
        $guestId = $registeredPayer === null && !empty($customerId) ? $customerId : null;

        $requestObj = [
            'customer_id' => $customerId,
            'is_guest' => $additionalData['is_guest'] ?? 0,
            'guest_id' => $guestId,
            'payment_request_from' => $additionalData['payment_mode'] ?? 'web',
            // Set even when the payment kept none: like the payer, what was accepted comes from the payment and never from the request that delivers the callback.
            AcceptedLegalTexts::FIELD => $additionalData[AcceptedLegalTexts::FIELD] ?? [],
        ];
        request()->merge($requestObj + ['user' => $registeredPayer]);

        $settlement = new PaymentSettlementScope(
            registeredPayer: $registeredPayer,
            guestId: $guestId,
            addressId: $additionalData['address_id'] ?? null,
            billingAddressId: $additionalData['billing_address_id'] ?? null,
            newCustomer: $newCustomer,
            bundleOffers: $additionalData[BundleOffers::KEPT_WITH_A_PAYMENT_AS] ?? [],
            prices: new PricesAPaymentStartedWith(lines: $additionalData[PricesAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS] ?? []),
            basket: BasketAPaymentStartedWith::ofThePayment(additionalData: $additionalData),
            credit: $additionalData[OrderCredit::KEPT_WITH_A_PAYMENT_AS] ?? null,
            startedAt: empty($paymentData['created_at']) ? null : Carbon::parse($paymentData['created_at']),
        );
        $settlement->run(function () use ($additionalData, $paymentData, $newCustomer, $holder, $customerId, $isGuestInOrder, $requestObj) {
            $orderIds = OrderManager::generateOrder(data: [
                'is_guest' => $isGuestInOrder && $holder === null ? 1 : 0,
                'guest_id' => $isGuestInOrder ? $customerId : null,
                // Somebody who asked for an account while paying was a guest, so the payment names them by a GUEST id. That id is never looked up
                // among the customers, where the same number is another person's account: the new customer is named below.
                'customer_id' => $newCustomer === null ? $customerId : $holder?->getKey(),
                'order_status' => 'confirmed',
                'payment_method' => $paymentData['payment_method'],
                'payment_status' => 'paid',
                'transaction_ref' => $paymentData['transaction_id'],

                // The payment's own row, whose lock is what stops two deliveries of this callback building two orders
                // (App\Services\Payments\OneOrderPerPayment, claimed inside the order's transaction).
                'payment_record_id' => $paymentData['id'] ?? null,
                'payment_taken' => ['amount' => $paymentData['payment_amount'] ?? null, 'currency' => $paymentData['currency_code'] ?? null],
                'new_customer_id' => $newCustomer ? $newCustomer['id'] : ($additionalData['new_customer_id'] ?? null),
                'newCustomerRegister' => $newCustomer,

                'order_note' => $additionalData['order_note'],
                'coupon_code' => $additionalData['coupon_code'] ?? null,
                'address_id' => $additionalData['address_id'] ?? null,
                'billing_address_id' => $additionalData['billing_address_id'] ?? null,
                'requestObj' => $requestObj,

                // Paid already: the order is never refused over its address. It only never keeps an address that is not the customer's.
                'enforce_address_rules' => false,
                'address_channel' => $requestObj['payment_request_from'] === 'app' ? AddressChannel::Api : AddressChannel::Web,

                // The gateway has already taken the money by the time this runs. Refusing the order
                // for want of stock would leave the customer paid with nothing to show for it —
                // strictly worse than an oversold line, which a human can reconcile against a real
                // payment record. So this path allows the oversell; every unpaid path rejects it.
                'stock_policy' => 'allow_oversell',
            ]);

            // Nothing built AND an order carrying this reference exists: another delivery of this callback built it while this one was
            // waiting on the payment's row, which is the guard doing its job and not a failure. Without this distinction the critical
            // log would fire on every simultaneous delivery and the one case it was written for -- a paid payment whose order could not
            // be built at all -- would be lost among them.
            if ($orderIds === [] && !PaymentSettlementScope::hasOrderFor(transactionId: $paymentData['transaction_id'] ?? null)) {
                Log::critical('A paid payment was settled without building an order.', [
                    'transaction_id' => $paymentData['transaction_id'],
                    'customer_id' => $customerId,
                    // Which rule refused it, where the order writer named one (I1-14). This path never refuses over a coupon -- the money
                    // has already moved, so an exhausted coupon is reported and allowed -- so a reason here is a refusal of another kind
                    // and the one thing worth knowing about a paid payment with no order.
                    'refusal' => OrderRefused::reason(),
                ]);
                app(PaymentFollowUps::class)->orderWasNotBuilt(payment: $paymentData, why: PaymentFollowUps::NOTHING_TO_ORDER);
            }
            // What the gateway took against what the orders add up to (D2). Nothing compared them, so a basket that moved
            // between the payment starting and the callback arriving produced an order whose total is not the figure the
            // customer was charged, with both records saying `paid`. It REPORTS and never refuses: the money has already
            // moved, and refusing would leave the customer paid with nothing to show for it.
            app(WhatWasPaidMatchesTheOrder::class)->report(
                paymentId: $paymentData['id'] ?? null,
                paymentAmount: $paymentData['payment_amount'] ?? null,
                currencyCode: isset($paymentData['currency_code']) ? (string) $paymentData['currency_code'] : null,
                orderIds: $orderIds,
                basket: PaymentSettlementScope::current()?->basket,
            );
            if ($orderIds !== []) {
                app(PaymentFollowUps::class)->ordersWereBuilt(payment: $paymentData, orderIds: $orderIds, basket: PaymentSettlementScope::current()?->basket);
            }

            foreach ($orderIds as $orderId) {
                OrderManager::generateReferBonusForFirstOrder(orderId: $orderId);
            }
        });
    }
}

if (!function_exists('digital_payment_fail')) {
    /**
     * A gateway said no, and until now nobody was told.
     *
     * This hook is the failure half of the pair the payment module calls, and its body was empty.
     * A declined card, a timed-out gateway and a shopper who closed the tab therefore left three
     * byte-identical rows: payment_requests with is_paid = 0 and nothing else. That is why no
     * screen in this system can show a payment success rate — the denominator was never recorded.
     *
     * It records the failure and nothing more. It does not retry, does not notify, and does not
     * touch an order: the customer is looking at the gateway's own error page, and the one thing
     * this shop needs from that moment is to know it happened.
     */
    function digital_payment_fail($payment_data): void
    {
        try {
            // Read as an array and never cast to one: this hook is handed a PaymentRequest, and a cast model keeps its columns under names nobody reads, so
            // every failure was recorded against the gateway `unknown` for nothing.
            $data = $payment_data;
            $additional = json_decode((string) ($data['additional_data'] ?? '{}'), true) ?: [];

            app(UnitsHeldWhilePaying::class)->letGo(
                shopperId: $additional['customer_id'] ?? null,
                isGuest: ($additional['is_guest_in_order'] ?? $additional['is_guest'] ?? 0) == 1,
            );

            app(\App\Services\Analytics\Analytics::class)->paymentAttempted(
                gateway: (string) ($data['payment_method'] ?? 'unknown'),
                outcome: 'failed',
                amount: (float) ($data['payment_amount'] ?? 0),
                orderId: isset($additional['order_id']) ? (int) $additional['order_id'] : null,
                // The gateway's own reason when it gave one. Never the raw callback payload: it
                // carries card data on some gateways, and analytics never stores that.
                failureReason: \Illuminate\Support\Str::limit((string) ($data['failure_reason'] ?? 'declined_or_abandoned'), 60, ''),
                currency: $data['currency_code'] ?? null,
            );

            app(\App\Services\Analytics\Analytics::class)->flush();
        } catch (\Throwable $exception) {
            // The shopper is already on the gateway's error page. Nothing here may add to that.
            report($exception);
        }
    }
}
if (!function_exists('customer_order_edit_pay_due_amount_success')) {
    /**
     * The customer paid what an edit of their order added: the order is written and the seller is told, in the storefront the payment was
     * started in.
     *
     * @throws Throwable
     */
    function customer_order_edit_pay_due_amount_success($payment_data): void
    {
        PaymentStorefront::ofThePayment(payment: $payment_data, callback: static fn () => customer_order_edit_record_due_payment($payment_data));
    }
}
if (!function_exists('customer_order_edit_record_due_payment')) {
    /**
     * @throws Throwable
     */
    function customer_order_edit_record_due_payment($payment_data): void
    {
        if (!isset($payment_data) || ($payment_data['is_paid'] ?? 0) != 1) {
            return;
        }
        $order = app(DueOfAnEditedOrder::class)->recordPaid(payment: $payment_data);
        if ($order !== null) {
            OrderManager::sendPushNotificationAfterDuePayment(order: $order);
        }
    }
}
if (!function_exists('customer_order_edit_pay_due_amount_failed')) {
    function customer_order_edit_pay_due_amount_failed($payment_data): void
    {
        if (!isset($payment_data)) {
            return;
        }
        $additionalData = json_decode($payment_data['additional_data'] ?? '', true);
        if (empty($additionalData['order_id'])) {
            return;
        }
        OrderEditHistory::where('order_id', $additionalData['order_id'])
            ->latest('id')
            ->limit(1)
            ->update([
                'order_due_payment_status' => 'unpaid',
                'order_due_transaction_ref' => $payment_data['transaction_id'] ?? '',
            ]);
    }
}

// Add Fund To Wallet - Success
if (!function_exists('add_fund_to_wallet_success')) {
    /** The credit, its ledger row and the customer's e-mail are written in the storefront the top-up was started in. */
    function add_fund_to_wallet_success($payment_data): void
    {
        PaymentStorefront::ofThePayment(payment: $payment_data, callback: static fn () => add_fund_to_wallet_credit($payment_data));
    }
}

if (!function_exists('add_fund_to_wallet_credit')) {
    function add_fund_to_wallet_credit($payment_data): void
    {
        if (isset($payment_data) && $payment_data['is_paid'] == 1) {
            $additional_data = json_decode($payment_data['additional_data'], true);
            session()->put('payment_mode', ($additional_data['payment_mode'] ?? 'web'));

            // What a payment is worth is already in the unit the wallet is kept in, so it is handed over as it is (e:396).
            //
            // It used to be multiplied by the default currency's rate for the writer to divide it again, and the pair was not the nothing it
            // looks like. Multiplied through `usdToDefaultCurrency()`, it was cut to the decimals the operator chose to SHOW amounts with: a
            // customer charged 100.50 riyals was credited 100 in a shop that shows none. Multiplied by `defaultCurrencyRate()`, it cancelled
            // only while both halves read one rate, and they read two: that function keeps the rate the customer's session began with and the
            // writer reads the row, so after an operator moved the riyal from 3.75 to 4.00 a payment worth 25 was credited 23.4375.
            //
            // `alreadyInTheStoredUnit()` is NOT the answer here: it also settles the balance to two decimals, which is right for a checkout
            // debit of an exact minor-unit figure and wrong for a top-up, whose stored figure is 26.666667 of a unit for a 100 riyal payment
            // under the correction of E-V2 -- WhatAPaymentIsWorthTest reads that back as 100 riyals and settling it would read 100.01.
            //
            // And the figure is asked for through the guard, not through `Convert::usdPaymentModule` directly: under
            // `multi_currency` that conversion reads a payment made in the store's own currency as though it were already dollars
            // (E-V1), and a credit must not be written at a figure nobody has decided. The guard answers today's figure wherever the
            // two readings agree -- every configuration this platform runs in -- and refuses instead of crediting where they do not.
            //
            // A payment whose conversion finds no rate has no figure at all, so that is asked before a figure is asked for. The payment has been taken by now: it
            // stays paid and is credited once the rate is back (HookOfASettledPayment).
            WhatAPaymentIsWorth::assertTheCurrencyPaidHasARate(
                amount: floatval($payment_data['payment_amount']),
                currency: $payment_data['currency_code'],
                path: 'wallet_top_up_credit',
            );
            $worthOfThePayment = WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves(
                amount: floatval($payment_data['payment_amount']),
                currency: $payment_data['currency_code'],
                path: 'wallet_top_up_credit',
            );
            $wallet_transaction = app(WalletTopUpRegister::class)->creditOnce(
                paymentId: (string) $payment_data['id'],
                customerId: (int) $payment_data['payer_id'],
                credit: fn () => CustomerWalletWriter::write(
                    customerId: $payment_data['payer_id'],
                    posting: WalletPosting::ofAStoredFigure(
                        transactionType: 'add_fund',
                        amount: $worthOfThePayment,
                        reference: 'add_funds_to_wallet',
                        paymentData: $payment_data,
                    ),
                    origin: LedgerOrigin::payment(id: $payment_data['id']),
                ),
            );

            if ($wallet_transaction) {
                try {
                    $email = $wallet_transaction->user['email'];
                    // The two lines written here travel with the event, so they are written as the customer reads: the request belongs to
                    // the gateway, and its language is nobody's choice.
                    $title = app(MessageLanguage::class)->asTheRecipientReads(
                        userType: 'customer',
                        sentTo: $email,
                        callback: static fn (): string => translate('add_fund_to_wallet'),
                    );
                    $data = [
                        'walletTransaction' => $wallet_transaction,
                        'userName' => $wallet_transaction->user['f_name'],
                        'userType' => 'customer',
                        'templateName' => 'add-fund-to-wallet',
                        'subject' => $title,
                        'title' => $title,
                    ];
                    event(new AddFundToWalletEvent(email: $email, data: $data));
                } catch (Exception $ex) {
                    info($ex);
                }
            }
        }
    }
}

// Add Fund To Wallet - Fail
if (!function_exists('add_fund_to_wallet_fail')) {
    function add_fund_to_wallet_fail($payment_data)
    {

    }
}

// Auction Entry Fee - Success
if (!function_exists('auction_entry_fee_success')) {
    /** The entry fee of a bidder, recorded in the storefront it was paid in. */
    function auction_entry_fee_success($payment_data): void
    {
        PaymentStorefront::ofThePayment(payment: $payment_data, callback: static fn () => auction_entry_fee_record($payment_data));
    }
}

if (!function_exists('auction_entry_fee_record')) {
    function auction_entry_fee_record($payment_data): void
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return;
        }
        if (!isset($payment_data) || $payment_data['is_paid'] != 1) {
            return;
        }

        $additionalData = json_decode($payment_data['additional_data'], true);
        $auctionProductId = $additionalData['auction_product_id'] ?? null;
        $userId = $payment_data['payer_id'];

        if (!$auctionProductId || !$userId) {
            return;
        }

        $alreadyPaid = \Modules\Auction\app\Models\AuctionParticipant::where([
            'auction_product_id' => $auctionProductId,
            'user_id' => $userId,
            'entry_fee_paid_status' => \Modules\Auction\app\Enums\PaymentStatus::PAID,
        ])->exists();

        if ($alreadyPaid) {
            return;
        }

        $wasNew = false;

        DB::transaction(function () use ($userId, $auctionProductId, $payment_data, $additionalData, &$wasNew) {
            $alreadyExists = \Modules\Auction\app\Models\AuctionParticipant::where([
                'auction_product_id' => $auctionProductId,
                'user_id' => $userId,
            ])->exists();

            \Modules\Auction\app\Models\AuctionParticipant::updateOrCreate(
                ['auction_product_id' => $auctionProductId, 'user_id' => $userId],
                [
                    'entry_fee_paid_status' => \Modules\Auction\app\Enums\PaymentStatus::PAID,
                    'entry_fee_paid_amount' => $additionalData['base_amount'] ?? $payment_data['payment_amount'],
                    'entry_fee_payment_method' => $payment_data['payment_method'],
                    'entry_fee_payment_status' => \Modules\Auction\app\Enums\PaymentStatus::VERIFIED,
                    'joined_at' => now(),
                ]
            );

            $wasNew = !$alreadyExists;

            if ($wasNew) {
                \Modules\Auction\app\Models\AuctionProduct::where('id', $auctionProductId)->increment('total_participants');
            }

            \Modules\Auction\app\Models\AuctionTransaction::updateOrCreate(
                ['auction_product_id' => $auctionProductId, 'user_id' => $userId, 'type' => 'entry_fee'],
                [
                    'amount' => $additionalData['base_amount'] ?? 0,
                    'payment_status' => \Modules\Auction\app\Enums\PaymentStatus::PAID,
                    'payment_method' => $payment_data['payment_method'] ?? null,
                    'transaction_ref' => $payment_data['transaction_id'],
                ]
            );
        });

        if ($wasNew) {
            $auctionProduct = \Modules\Auction\app\Models\AuctionProduct::find($auctionProductId);
            if ($auctionProduct) {
                \Modules\Auction\app\Events\AuctionNewParticipationEvent::dispatch(
                    $auctionProduct,
                    (int)$userId,
                    true,
                );
            }
        }
    }
}

// Auction Entry Fee - Fail
if (!function_exists('auction_entry_fee_fail')) {
    function auction_entry_fee_fail($payment_data): void
    {
    }
}

// The address a claim was paid with. The claim page (a view of this repository) still posts the old fields, a typed city and ZIP, to the auction module's own
// route, which is not in this repository, so a claim keeps exactly the keys it was given; only one that already names a city of the list is turned into
// a copy that also carries the names of its region and city.
if (!function_exists('auction_address_snapshot')) {
    function auction_address_snapshot(mixed $addressInfo): mixed
    {
        return is_array($addressInfo) && !empty($addressInfo['city_id']) ? (app(OrderAddressService::class)->snapshot(address: $addressInfo) ?? $addressInfo) : $addressInfo;
    }
}

// Auction Claim Payment - Success
if (!function_exists('auction_claim_payment_success')) {
    /** What the winner of an auction paid, recorded in the storefront it was paid in. */
    function auction_claim_payment_success($payment_data): void
    {
        PaymentStorefront::ofThePayment(payment: $payment_data, callback: static fn () => auction_claim_payment_record($payment_data));
    }
}

if (!function_exists('auction_claim_payment_record')) {
    function auction_claim_payment_record($payment_data): void
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return;
        }
        if (!isset($payment_data) || $payment_data['is_paid'] != 1) {
            return;
        }

        $additionalData = json_decode($payment_data['additional_data'], true);
        $auctionProductId = $additionalData['auction_product_id'] ?? null;
        $userId = $payment_data['payer_id'];
        $winningBidId = $additionalData['winning_bid_id'] ?? null;

        if (!$auctionProductId || !$userId || !$winningBidId) {
            return;
        }

        $alreadyProcessed = \Modules\Auction\app\Models\AuctionTransaction::where([
            'auction_product_id' => $auctionProductId,
            'user_id' => $userId,
            'type' => \Modules\Auction\app\Enums\TransactionType::AUCTION_PAYMENT,
            'payment_status' => \Modules\Auction\app\Enums\PaymentStatus::PAID,
        ])->exists();

        if ($alreadyProcessed) {
            return;
        }

        $auctionProduct = \Modules\Auction\app\Models\AuctionProduct::find($auctionProductId);
        if (!$auctionProduct) {
            return;
        }

        $eligibleBid = \Modules\Auction\app\Models\AuctionBid::find($winningBidId);
        if (!$eligibleBid) {
            return;
        }

        $commission = \Modules\Auction\app\Utils\AuctionCheckoutManager::calculateAuctionAdminCommission(
            product: $auctionProduct,
            eligibleBid: $eligibleBid,
        );

        $shippingAddressId = $additionalData['shipping_address_id'] ?? null;
        $shippingAddressInfo = auction_address_snapshot($additionalData['shipping_address_info'] ?? null);
        $billingAddressId = $additionalData['billing_address_id'] ?? null;
        $billingAddressInfo = auction_address_snapshot($additionalData['billing_address_info'] ?? null);

        DB::transaction(function () use (
            $userId, $auctionProduct, $eligibleBid, $payment_data, $additionalData, $commission,
            $shippingAddressId, $shippingAddressInfo, $billingAddressId, $billingAddressInfo,
        ) {
            $claimTransaction = \Modules\Auction\app\Models\AuctionTransaction::updateOrCreate([
                'auction_product_id' => $auctionProduct->id,
                'user_id' => $userId,
                'type' => \Modules\Auction\app\Enums\TransactionType::AUCTION_PAYMENT,
            ], [
                'bid_id' => $eligibleBid->id,
                'amount' => $additionalData['base_amount'] ?? 0,
                'payment_method' => $payment_data['payment_method'] ?? null,
                'payment_status' => \Modules\Auction\app\Enums\PaymentStatus::PAID,
                'transaction_ref' => $payment_data['transaction_id'],
            ]);

            $auctionProduct->update([
                'winner_user_id' => $userId,
                'winning_bid_id' => $eligibleBid->id,
                'admin_commission' => $commission,
                'delivery_status' => null,
                'shipping_address_id' => $shippingAddressId,
                'shipping_address_info' => $shippingAddressInfo,
                'billing_address_id' => $billingAddressId,
                'billing_address_info' => $billingAddressInfo,
            ]);

            \Modules\Auction\app\Utils\AuctionCheckoutManager::persistAuctionClaimTaxDetails(
                auctionProduct: $auctionProduct,
                claimTransaction: $claimTransaction,
                generatedData: \Modules\Auction\app\Utils\AuctionCheckoutManager::processAuctionClaimGenerateData(
                    auction: $auctionProduct,
                    bid: $eligibleBid,
                ),
            );
        });

        \Modules\Auction\app\Events\AuctionItemClaimedEvent::dispatch($auctionProduct);
        cacheRemoveByType(type: 'auction_products');

    }
}

// Auction Claim Payment - Fail
if (!function_exists('auction_claim_payment_fail')) {
    function auction_claim_payment_fail($payment_data): void
    {
    }
}

// Whether this payment is the one commission an auction product owes. The product is held while it is asked, so two payments are asked one after the other.
if (!function_exists('auction_commission_is_settled_by')) {
    function auction_commission_is_settled_by($payment_data, int $auctionProductId, float $commission): bool
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return false;
        }

        $isGiven = (bool) \Modules\Auction\app\Models\AuctionProduct::where('id', $auctionProductId)->lockForUpdate()->value('admin_commission_given');
        $recorded = \Modules\Auction\app\Models\AuctionCommissionPayment::where('auction_product_id', $auctionProductId)
            ->where('payment_status', \Modules\Auction\app\Enums\CommissionPaymentStatus::PAID);

        return app(AuctionCommissionRegister::class)->settles(
            payment: $payment_data,
            auctionProductId: $auctionProductId,
            commission: $commission,
            isGivenAlready: $isGiven,
            referenceGiven: $isGiven ? $recorded->value('transaction_ref') : null,
        );
    }
}

// Auction COD Commission Payment - Success (digital gateway callback)
if (!function_exists('auction_cod_commission_success')) {
    /** The commission an auction's owner paid, recorded in the storefront it was paid in. */
    function auction_cod_commission_success($payment_data): void
    {
        PaymentStorefront::ofThePayment(payment: $payment_data, callback: static fn () => auction_cod_commission_record($payment_data));
    }
}

if (!function_exists('auction_cod_commission_record')) {
    function auction_cod_commission_record($payment_data): void
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return;
        }
        if (!isset($payment_data) || $payment_data['is_paid'] != 1) {
            return;
        }

        $additionalData = json_decode($payment_data['additional_data'] ?? '', true);
        $auctionProductId = $additionalData['auction_product_id'] ?? null;
        $userId = $payment_data['payer_id'];

        if (!$auctionProductId || !$userId) {
            return;
        }

        $auctionProduct = \Modules\Auction\app\Models\AuctionProduct::find($auctionProductId);
        if (!$auctionProduct) {
            return;
        }

        $isTheCommission = DB::transaction(function () use ($userId, $auctionProductId, $auctionProduct, $payment_data): bool {
            // The claim is the first write and decides everything after it: a payment reported again, and a second payment, move no money here.
            if (!auction_commission_is_settled_by($payment_data, (int) $auctionProductId, (float) $auctionProduct['admin_commission'])) {
                return false;
            }

            OrderManager::getCheckOrCreateAdminWallet();
            // Added to the row by the database, not worked out in PHP from a read above it: the commissions of two products confirmed at the
            // same instant would each read the same `commission_earned`, and the second would write its own total over the first.
            PlatformWalletChain::theBaseChain()
                ->rowOf(AdminWallet::where('admin_id', 1))
                ->increment('commission_earned', (float) $auctionProduct['admin_commission']);

            \Modules\Auction\app\Models\AuctionTransaction::updateOrCreate(
                [
                    'auction_product_id' => $auctionProductId,
                    'user_id' => $userId,
                    'type' => \Modules\Auction\app\Enums\TransactionType::COMMISSION_PAYMENT,
                ],
                [
                    'amount' => $auctionProduct['admin_commission'],
                    'payment_method' => $payment_data['payment_method'] ?? null,
                    'payment_status' => \Modules\Auction\app\Enums\PaymentStatus::PAID,
                    'transaction_ref' => $payment_data['transaction_id'] ?? null,
                ]
            );

            \Modules\Auction\app\Models\AuctionCommissionPayment::updateOrCreate(
                [
                    'auction_product_id' => $auctionProductId,
                    'owner_type' => $auctionProduct->owner_type,
                    'owner_id' => $auctionProduct->owner_id,
                ],
                [
                    'amount' => $auctionProduct['admin_commission'],
                    'payment_method' => $payment_data['payment_method'] ?? null,
                    'payment_status' => \Modules\Auction\app\Enums\CommissionPaymentStatus::PAID,
                    'transaction_ref' => $payment_data['transaction_id'] ?? null,
                ]
            );

            \Modules\Auction\app\Models\AuctionProduct::where('id', $auctionProductId)
                ->update(['admin_commission_given' => true]);

            return true;
        });

        if ($isTheCommission) {
            \Modules\Auction\app\Events\AuctionCommissionPaymentVerifiedEvent::dispatch($auctionProduct);
        }
    }
}

// Auction COD Commission Payment - Fail (digital gateway callback)
if (!function_exists('auction_cod_commission_fail')) {
    function auction_cod_commission_fail($payment_data): void
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return;
        }
        if (!isset($payment_data)) {
            return;
        }

        $additionalData = json_decode($payment_data['additional_data'] ?? '', true);
        $auctionProductId = $additionalData['auction_product_id'] ?? null;
        $userId = $payment_data['payer_id'] ?? null;

        if (!$auctionProductId || !$userId) {
            return;
        }

        $try = [
            'auction_product_id' => $auctionProductId,
            'user_id' => $userId,
            'type' => \Modules\Auction\app\Enums\TransactionType::COMMISSION_PAYMENT,
        ];

        DB::transaction(function () use ($auctionProductId, $try, $additionalData, $payment_data): void {
            // One row stands for every try. Once a payment settled the commission, a try that failed beside it does not call that row denied.
            $isGiven = (bool) \Modules\Auction\app\Models\AuctionProduct::where('id', $auctionProductId)->lockForUpdate()->value('admin_commission_given');
            if ($isGiven || app(AuctionCommissionRegister::class)->isSettled(auctionProductId: (int) $auctionProductId)) {
                return;
            }

            \Modules\Auction\app\Models\AuctionTransaction::updateOrCreate($try, [
                'amount' => $additionalData['base_amount'] ?? 0,
                'payment_method' => $payment_data['payment_method'] ?? null,
                'payment_status' => \Modules\Auction\app\Enums\PaymentStatus::DENIED,
                'transaction_ref' => $payment_data['transaction_id'] ?? null,
            ]);
        });
    }
}

// Auction Seller Commission Payment - Success (digital gateway callback)
if (!function_exists('auction_commission_payment_success')) {
    function auction_commission_payment_success($payment_data): void
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return;
        }
        if (!isset($payment_data) || $payment_data['is_paid'] != 1) {
            return;
        }

        $additionalData = json_decode($payment_data['additional_data'] ?? '', true);
        $auctionProductId = $additionalData['auction_product_id'] ?? null;
        $sellerId = $payment_data['payer_id'] ?? null;

        if (!$auctionProductId || !$sellerId) {
            return;
        }

        DB::transaction(function () use ($sellerId, $auctionProductId, $payment_data, $additionalData) {
            if (!auction_commission_is_settled_by($payment_data, (int) $auctionProductId, (float) ($additionalData['base_amount'] ?? 0))) {
                return;
            }

            \Modules\Auction\app\Models\AuctionCommissionPayment::updateOrCreate(
                [
                    'auction_product_id' => $auctionProductId,
                    'owner_type' => \Modules\Auction\app\Enums\OwnerType::SELLER,
                    'owner_id' => $sellerId,
                ],
                [
                    'amount' => $additionalData['base_amount'] ?? 0,
                    'payment_method' => $payment_data['payment_method'] ?? null,
                    'payment_status' => \Modules\Auction\app\Enums\CommissionPaymentStatus::PAID,
                    'transaction_ref' => $payment_data['transaction_id'] ?? null,
                ]
            );

            \Modules\Auction\app\Models\AuctionProduct::where('id', $auctionProductId)
                ->update(['admin_commission_given' => true]);
        });
    }
}

// Auction Seller Commission Payment - Fail (digital gateway callback)
if (!function_exists('auction_commission_payment_fail')) {
    function auction_commission_payment_fail($payment_data): void
    {
    }
}

if (!function_exists('config_settings')) {
    function config_settings($key, $settings_type)
    {
        try {
            $config = DB::table('addon_settings')->where('key_name', $key)
                ->where('settings_type', $settings_type)->first();
        } catch (Exception $exception) {
            return null;
        }
        return app(StoredCredentials::class)->row(row: $config);
    }
}

if (!function_exists('getCheckAddonPublishedStatus')) {
    function getCheckAddonPublishedStatus(string $moduleName): int
    {
        try {
            $statusFile = base_path('modules_statuses.json');
            if (file_exists($statusFile)) {
                $statuses = json_decode((string)file_get_contents($statusFile), true);
                if (is_array($statuses) && array_key_exists($moduleName, $statuses) && $statuses[$moduleName] !== true) {
                    return 0;
                }
            }

            if (file_exists(base_path("Modules/{$moduleName}/Addon/info.php"))) {
                $full_data = include(base_path("Modules/{$moduleName}/Addon/info.php"));
                return $full_data['is_published'] == 1 ? 1 : 0;
            }
        } catch (Exception $exception) {
        }
        return 0;
    }
}

if (!function_exists('getTaxModuleSystemTypesConfig')) {
    function getTaxModuleSystemTypesConfig($getTaxVatList = true, $tax_payer = 'vendor'): array
    {
        $storefrontTax = app(StorefrontTax::class);
        $cacheKey = $storefrontTax->cacheKey(payer: $tax_payer, withVat: $getTaxVatList);

        $cacheKeys = Cache::get('cache_tax_system_types_and_config', []);
        if (!in_array($cacheKey, $cacheKeys)) {
            $cacheKeys[] = $cacheKey;
            Cache::put('cache_tax_system_types_and_config', $cacheKeys, 60 * 60 * 24 * 7);
        }

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($getTaxVatList, $tax_payer, $storefrontTax) {
            if (getCheckAddonPublishedStatus('TaxModule')) {
                $systemTaxVat = $storefrontTax->setupInForce(payer: $tax_payer);

                if (!$systemTaxVat) {
                    $systemTaxVat = SystemTaxSetup::create([
                        'tax_type' => 'order_wise',
                        'country_code' => null,
                        'tax_payer' => 'vendor',
                        'is_default' => true,
                        'is_active' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    return [
                        'SystemTaxVat' => $systemTaxVat ?? null,
                        'SystemTaxVatType' => $systemTaxVat?->tax_type ?? 'order_wise',
                        'is_included' => $systemTaxVat?->is_included ?? 0,
                        'productWiseTax' => false,
                        'categoryWiseTax' => false,
                        'taxVats' => []
                    ];
                }

                if ($getTaxVatList) {
                    $taxVats = Tax::where('is_active', 1)->where('is_default', 1)->get();
                }

                if ($systemTaxVat?->tax_type == 'product_wise') {
                    $productWiseTax = true;
                } elseif ($systemTaxVat?->tax_type == 'category_wise') {
                    $categoryWiseTax = true;
                }
            }

            return [
                'SystemTaxVat' => $systemTaxVat ?? null,
                'SystemTaxVatType' => $systemTaxVat?->tax_type ?? 'order_wise',
                'is_included' => $systemTaxVat?->is_included ?? 0,
                'productWiseTax' => $productWiseTax ?? false,
                'categoryWiseTax' => $categoryWiseTax ?? false,
                'taxVats' => $taxVats ?? []
            ];
        });
    }
}

if (!function_exists('getModuleDynamicAsset')) {
    function getModuleDynamicAsset(string $path): string
    {
        if (getModuleAssetsProcessingDirectory() == 'public') {
            $position = strpos($path, 'public/');
            $result = $path;
            if ($position === 0) {
                $result = preg_replace('/public/', '', $path, 1);
            }
        } else {
            $result = $path;
        }
        return asset($result);
    }
}

if (!function_exists('getModuleDynamicStorage')) {
    function getModuleDynamicStorage(string $path): string
    {
        if (getModuleAssetsProcessingDirectory() == 'public') {
            $result = str_replace('storage/app/public', 'storage', $path);
        } else {
            $result = $path;
        }
        return asset($result);
    }
}

if (!function_exists('getModuleAssetsProcessingDirectory')) {
    function getModuleAssetsProcessingDirectory(): string
    {
        $cacheKey = 'SYSTEM_DOMAIN_POINTED_DIRECTORY_' . md5($_SERVER['SCRIPT_FILENAME']);
        $asksTheFolders = function () {
            $scriptPath = realpath(dirname($_SERVER['SCRIPT_FILENAME']));
            $basePath = realpath(base_path());
            $publicPath = realpath(public_path());

            if ($scriptPath === $publicPath) {
                return 'public';
            } elseif ($scriptPath === $basePath) {
                return 'root';
            }
            return 'unknown';
        };

        try {
            return Cache::rememberForever($cacheKey, $asksTheFolders);
        } catch (Throwable $exception) {
            // Asked while the modules are read, so without this a store that is away ends every command and every page here. Said once per process.
            static $wasSaid = false;
            $wasSaid || Log::error('The store of the cache does not answer: ' . $exception->getMessage());
            $wasSaid = true;

            return $asksTheFolders();
        }
    }
}