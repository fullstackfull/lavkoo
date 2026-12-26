<?php

namespace App\Utils;

use App\Services\Checkout\WholeCoins;
use App\Models\Wishlist;
use App\Models\OrderDetail;
use App\Models\SupportTicket;
use App\Models\ProductCompare;
use App\Models\RestockProduct;
use App\Models\ReferralCustomer;
use App\Models\WalletTransaction;
use App\Services\Customer\WalletPosting;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\CustomerPointsWriter;
use App\Services\Loyalty\PointsRecordedOnTheLines;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Services\Loyalty\WhatPointsAreCountedFrom;
use App\Services\Referral\ReferralDiscount;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\StorefrontMarketRows;

class CustomerManager
{
    public static function create_support_ticket($data)
    {
        $support = new SupportTicket();
        $support->customer_id = $data['customer_id'];
        $support->subject = $data['subject'];
        $support->type = $data['type'];
        $support->priority = $data['priority'];
        $support->description = $data['description'];
        $support->attachment = $data['attachment'];
        $support->status = $data['status'];
        $support->forceFill(self::marketOfANewTicket())->save();

        return $support;
    }

    /** @return array<string, string> the market a ticket is written in, as the column that keeps it; nothing while tickets carry none */
    public static function marketOfANewTicket(): array
    {
        return array_filter([StorefrontMarketRows::COLUMN => app(StorefrontMarketRows::class)->stampFor(table: 'support_tickets')]);
    }

    /**create_wallet_transaction -> function on Customer trait -> createWalletTransaction*/
    /**
     * Moves money into or out of a customer's wallet and records it, through the one locked writer.
     *
     * The 100-line copy of that write this held is gone: {@see CustomerWalletWriter} reads and writes the balance with the customer's
     * row locked, and {@see WalletPosting} shapes the amount. Everything this copy did differently is kept and named here --
     * the API's reading of what a point is worth, and `$amountInUsd` for a caller that already holds the figure in the stored unit.
     *
     * @param array<string, mixed> $payment_data
     * @return bool|WalletTransaction the row for the types {@see CustomerWalletWriter::RETURNS_THE_ROW} names, `true` for the rest,
     *                                and false when the wallet is switched off, the customer does not exist, the balance would go
     *                                below nothing, or the write failed and was rolled back.
     */
    public static function create_wallet_transaction($user_id, float $amount, $transaction_type, $reference, $payment_data = [], bool $amountInUsd = false, ?LedgerOrigin $origin = null): bool|WalletTransaction
    {
        return CustomerWalletWriter::write(
            customerId: $user_id,
            posting: self::whatThisMovementIs(
                transactionType: $transaction_type,
                amount: $amount,
                reference: $reference,
                paymentData: $payment_data,
                amountIsAlreadyStored: $amountInUsd,
            ),
            origin: $origin,
        );
    }

    /**
     * Which shape of posting this write is, and the one place that answers it for this entry point.
     *
     * An `if` chain and deliberately NOT a `match`: a `match` arm is written `'loyalty_point' => ...`, which the balance-write scanner
     * reads as an array key being given the column's value and reports as a write of `users.loyalty_point`
     * ({@see \Tests\Support\PlatformWriteScanner}). The scanner fails open by design, so the false alarm is the guard working as
     * built; writing the condition where it cannot be mistaken for a write costs nothing and keeps the guard's list to real writers.
     *
     * @param array<string, mixed>|object $paymentData
     */
    private static function whatThisMovementIs(string $transactionType, float $amount, ?string $reference, array|object $paymentData, bool $amountIsAlreadyStored): WalletPosting
    {
        // The API's reading of what a point is worth (E-14, LF-1), which is the formula this copy used: the points over the rate in
        // dollars, taken to the store's currency. Asked first because a conversion is handed POINTS and not money, so it is not a
        // figure `$amountIsAlreadyStored` can describe, and no caller passes the two together.
        if ($transactionType === 'loyalty_point') {
            return WalletPosting::loyaltyPointsConvertedInTheApi(points: $amount, reference: $reference, paymentData: $paymentData);
        }

        if ($amountIsAlreadyStored) {
            return WalletPosting::alreadyInTheStoredUnit(transactionType: $transactionType, amount: $amount, reference: $reference, paymentData: $paymentData);
        }

        return WalletPosting::of(transactionType: $transactionType, amount: $amount, reference: $reference, paymentData: $paymentData);
    }

    /**
     * Moves points into or out of a customer's balance and records it.
     *
     * The write itself lives in {@see CustomerPointsWriter}, which is the one place a customer's points are read and written: this
     * method and `App\Repositories\LoyaltyPointTransactionRepository::addLoyaltyPointTransaction()` each held a copy of it, and two
     * writers of one customer's points are two answers to every question asked about them. What each copy did differently, and which
     * answer the one writer keeps, is named in that class.
     */
    public static function create_loyalty_point_transaction($user_id, $reference, $amount, $transaction_type, ?LedgerOrigin $origin = null): bool
    {
        return CustomerPointsWriter::write(
            customerId: $user_id,
            reference: $reference,
            amount: $amount,
            transactionType: $transaction_type,
            origin: $origin,
        );
    }

    /**
     * How many points a refund of this order line would take back, as the two refund-request gates ask it.
     *
     * The conversion asks whether the store holds a factor to convert at, and answers NOTHING where it does not
     * ({@see \App\Services\Loyalty\WhatPointsAreCountedFrom}). This is the fourth site of that decision and the only one that is a
     * GATE rather than a credit: both callers compare the answer against the customer's balance and refuse the refund REQUEST when it
     * is the larger. In the store with no `USD` row the conversion answered 3.75 times the figure meant, so a customer holding points
     * enough for the real figure was told they had not got enough; in the other three unusable stores it threw, which was a 500 on the
     * refund-request page and on the v1 endpoint. Zero is the answer the decision gives here, which is what this method already returns
     * when the loyalty programme is off: a gate with nothing to say lets the request through, and the points half of the refund is
     * judged downstream by {@see \App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero}, which allows the debit in full today
     * whatever the balance.
     *
     * With {@see PointsRecordedOnTheLines} in force nothing is counted again: the answer is what the line's refund takes back.
     */
    public static function countLoyaltyPointForAmount($id): int
    {
        $orderDetails = OrderDetail::find($id);
        $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');
        $loyaltyPoint = 0;
        if ($loyaltyPointStatus == 1 && PointsRecordedOnTheLines::areInForce()) {
            $reward = app(TheOrdersLoyaltyReward::class);

            return (int) $reward->pointsOfTheLine($reward->rowForOrderLine($id));
        }
        if ($loyaltyPointStatus == 1) {
            $loyaltyPointItemPurchasePoint = getWebConfig(name: 'loyalty_point_item_purchase_point');
            $subtotal = ($orderDetails->price * $orderDetails->qty) - $orderDetails->discount + $orderDetails->tax;
            $countedFrom = WhatPointsAreCountedFrom::theOrdersMoney(
                orderId: $orderDetails?->order_id,
                beforeConversion: $subtotal,
                surface: 'refund_request_gate',
            );

            return $countedFrom === null ? 0 : (int)($countedFrom * $loyaltyPointItemPurchasePoint / 100);
        }
        return $loyaltyPoint;
    }

    public static function updateCustomerSessionData($userId): void
    {
        session()->forget('coupon_code');
        session()->forget('coupon_type');
        session()->forget('coupon_bearer');
        session()->forget('coupon_discount');
        session()->forget('payment_method');
        session()->forget('shipping_method_id');
        session()->forget('billing_address_id');
        session()->forget('order_id');
        session()->forget('cart_group_id');
        session()->forget('order_note');
        session()->forget('wish_list');
        session()->forget('compare_list');

        $compareListArray = ProductCompare::whereHas('product')->where('user_id', $userId)->pluck('product_id')->toArray();
        $wishList = Wishlist::whereHas('wishlistProduct', function ($query) {
            return $query->active();
        })->where('customer_id', $userId)->pluck('product_id')->toArray();

        session()->forget('customer_fcm_topic');
        session()->put('wish_list', $wishList);
        session()->put('compare_list', $compareListArray);


        $restockProductList = RestockProduct::whereHas('restockProductCustomers', function ($query) use ($userId) {
            return $query->where('customer_id', $userId);
        })->get();

        if ($restockProductList) {
            $customerFCMTopics = [];
            foreach ($restockProductList as $restockProduct) {
                $customerFCMTopics[] = getRestockProductFCMTopic(restockRequest: $restockProduct);
            }
            session()->put('customer_fcm_topic', $customerFCMTopics);
        }
    }

    public static function onlyUpdateCustomerCompareAndWishListSession($userId): void
    {
        $compareListArray = ProductCompare::whereHas('product')->where('user_id', $userId)->pluck('product_id')->toArray();
        $wishList = Wishlist::whereHas('wishlistProduct', function ($query) {
            return $query->active();
        })->where('customer_id', $userId)->pluck('product_id')->toArray();

        session()->put('wish_list', $wishList);
        session()->put('compare_list', $compareListArray);
    }


    public static function getReferralDiscountAmount($user = null, $couponDiscount = null)
    {
        if ($user && isset($user['id'])) {
            $cart = CartManager::getCartListQuery(type: 'checked');
            $totalAmount = 0;
            if (!empty($cart)) {
                foreach ($cart as $item) {
                    $totalAmount += CartManager::costOfALine(line: $item);
                }
            }
            $couponDiscount = is_null($couponDiscount) ? 0 : (float)$couponDiscount;
            if ($totalAmount > $couponDiscount && $couponDiscount != 0) {
                $totalAmount = $totalAmount - $couponDiscount;
            }

            $referralCustomerCheck = ReferralCustomer::where('user_id', $user['id'])->where('is_used', 0)->first();

            // The whole cart is one group here, so the figure quoted is the figure the order writer charges: the same reader answers both.
            return WholeCoins::of(amount: ReferralDiscount::of(referralCustomer: $referralCustomerCheck, totalAmount: $totalAmount, groupAmount: $totalAmount));
        }
        return 0;
    }

}
