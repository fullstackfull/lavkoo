<?php

namespace App\Utils;

use App\Services\Loyalty\LoyaltyEarning;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\OrderDetail;
use App\Models\SupportTicket;
use App\Models\ProductCompare;
use App\Models\RestockProduct;
use App\Models\ReferralCustomer;
use App\Models\WalletTransaction;
use App\Services\Customer\WalletPosting;
use App\Services\Customer\CustomerWalletWriter;
use App\Models\LoyaltyPointTransaction;
use App\Services\Customer\CustomerBalanceLock;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\LedgerOrigin;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\MarketBalanceAuthority;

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
        $support->save();

        return $support;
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
    public static function create_loyalty_point_transaction($user_id, $reference, $amount, $transaction_type, ?LedgerOrigin $origin = null): bool
    {
        // Read for the MARKET THE ORDER WAS SOLD IN (E-02, J-V2). Reading through getWebConfig was the first half of it: that answers for
        // the market of the REQUEST, and every caller of this is a seller API where the request serves no storefront, so it still earned
        // at the platform rate for an order of any market. Only the order knows which market it was sold in, and LoyaltyEarning asks it --
        // the same rule the repository writer now reads, in one place, because two writers of the same money must not disagree about it.
        $earning = app(LoyaltyEarning::class);

        if (!$earning->programmeIsOn(origin: $origin)) {
            return true;
        }

        $credit = 0;
        $debit = 0;
        if ($transaction_type == 'order_place') {
            $credit = $earning->pointsForAnOrder(amount: $amount, origin: $origin);
        } else if ($transaction_type == 'point_to_wallet' || $transaction_type == 'refund_order') {
            $debit = $amount;
        }

        return CustomerBalanceLock::apply($user_id, function (User $user) use ($reference, $transaction_type, $credit, $debit, $origin) {
            $loyalty_point_transaction = new LoyaltyPointTransaction();
            $loyalty_point_transaction->user_id = $user->id;
            $loyalty_point_transaction->transaction_id = \Str::uuid();
            $loyalty_point_transaction->reference = $reference;
            $loyalty_point_transaction->transaction_type = $transaction_type;
            // Read BEFORE the two point guards below, because it is what says which market's points these are: a market switched over
            // for writes (E-01, GCC-15 slice 4) is judged against ITS OWN account, which is the balance the movement is about to be made
            // from, and not against the one column. The market is read off the ROW and not off the request -- every caller of this is a
            // seller API or an admin page, where the request serves no storefront and only the order knows the market.
            $loyalty_point_transaction->fill(app(LedgerAttribution::class)->of(table: $loyalty_point_transaction->getTable(), origin: $origin));
            $market = (string) ($loyalty_point_transaction->{MarketBalanceKind::MARKET_COLUMN} ?? '');
            $authority = app(MarketBalanceAuthority::class);
            $pointsHeld = $authority->balanceToJudge(
                kind: MarketBalanceKind::Loyalty,
                customerId: $user->id,
                market: $market,
                otherwise: static fn (): float => (float) $user->loyalty_point,
            );

            // The same question as the repository writer's, asked in the same place and answered by the same rule: two
            // writers of one customer's points must not disagree about whether a refund may take them below zero (E-14).
            if ($transaction_type == 'refund_order') {
                $allowed = WhenARefundWouldTakePointsBelowZero::debitFor(held: $pointsHeld, debit: (float) $debit);
                if ($allowed === null) {
                    return false;
                }
                $debit = $allowed;
            }

            $movement = $credit - $debit;

            if ($transaction_type == 'point_to_wallet' && $pointsHeld + $movement < 0) {
                return false;
            }

            $current_balance = $user->loyalty_point + $movement;
            $loyalty_point_transaction->balance = $current_balance;
            $loyalty_point_transaction->credit = $credit;
            $loyalty_point_transaction->debit = $debit;
            $loyalty_point_transaction->created_at = now();
            $loyalty_point_transaction->updated_at = now();

            if ($authority->appliesTo($market)) {
                $held = $authority->apply(kind: MarketBalanceKind::Loyalty, customerId: $user->id, market: $market, delta: $movement);

                // No account is open in that market, so nothing is written: not the account, not the column, not the ledger row.
                if ($held === null) {
                    return false;
                }

                // The row carries the points of the market the movement was in, because a statement of that market is read against it.
                $loyalty_point_transaction->balance = $held;
            }

            // And the one column goes on recording every movement exactly as it does today, so no reader of it goes stale and turning
            // `writes_for` off leaves nothing in it that was ever wrong (option 2 of OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md).
            $user->loyalty_point = $current_balance;

            $user->save();
            $loyalty_point_transaction->save();

            return true;
        });
    }

    public static function countLoyaltyPointForAmount($id): int
    {
        $orderDetails = OrderDetail::find($id);
        $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');
        $loyaltyPoint = 0;
        if ($loyaltyPointStatus == 1) {
            $loyaltyPointItemPurchasePoint = getWebConfig(name: 'loyalty_point_item_purchase_point');
            $subtotal = ($orderDetails->price * $orderDetails->qty) - $orderDetails->discount + $orderDetails->tax;
            return (int)(Convert::default($subtotal) * $loyaltyPointItemPurchasePoint / 100);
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
                    $discount = getProductPriceByType(product: $item['product'], type: 'discounted_amount', result: 'value', price: $item['price']);
                    $totalAmount += ($item['price'] - $discount) * $item['quantity'];
                }
            }
            $couponDiscount = is_null($couponDiscount) ? 0 : (float)$couponDiscount;
            if ($totalAmount > $couponDiscount && $couponDiscount != 0) {
                $totalAmount = $totalAmount - $couponDiscount;
            }

            $referralCustomerCheck = ReferralCustomer::where('user_id', $user['id'])->where('is_used', 0)->first();
            if (!empty($referralCustomerCheck)) {
                $type = $referralCustomerCheck->customer_discount_amount_type;
                $amount = $referralCustomerCheck->customer_discount_amount;
                $validity = $referralCustomerCheck->customer_discount_validity;
                $validityType = $referralCustomerCheck->customer_discount_validity_type;

                $expirationDate = Carbon::parse($referralCustomerCheck->created_at);
                if ($validityType == 'day') {
                    $expirationDate->addDays($validity);
                } else if ($validityType == 'week') {
                    $expirationDate->addWeeks($validity);
                } else if ($validityType == 'month') {
                    $expirationDate->addMonths($validity);
                } else {
                    return 0;
                }

                if (Carbon::now()->greaterThan($expirationDate)) {
                    return 0;
                }
                if ($type == 'flat') {
                    return $amount;
                }
                return ($totalAmount * $amount) / 100;
            }
        }
        return 0;
    }

}
