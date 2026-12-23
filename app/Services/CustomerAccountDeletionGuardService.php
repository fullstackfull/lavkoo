<?php

namespace App\Services;

use App\Models\User;
use App\Services\Wallet\MarketBalanceReader;
use App\Enums\Wallet\MarketBalanceKind;

/**
 * Whether a customer's own account deletion has to be refused because the store still holds money for them, asked the same way by the two routes a customer
 * deletes their own account over: RestAPI\v1\CustomerController::account_delete for the customer app and Web\UserProfileController::account_delete for the
 * website. It answers the translation key of the refusal, or null when nothing stands in the way, the way Auction's own deletion guard answers its callers.
 * A third route deletes a customer account, Admin\Customer\CustomerController::deleteCustomer, and deliberately does not ask this: config/gcc.php says why.
 *
 * Switched off by default (`gcc.account_deletion.refuse_while_balance_remains`): while it is off this answers null whatever the customer holds, and both
 * routes delete the account as they do today. Nothing here ever writes: a ledger row is kept whichever way the answer goes.
 */
class CustomerAccountDeletionGuardService
{
    /**
     * The smallest holding that is money a person has. A wallet balance and a point total are kept as DECIMAL(40,20) and read through a float cast, so an
     * addition and a subtraction that should cancel can leave a residual of the order of 1e-16 behind; refusing a deletion over that is a support ticket,
     * not a guard. One halala -- the smallest unit the storefront quotes a price in, and the difference the reconciliation services already treat as the
     * smallest one that is money (App\Services\Marketplace\ReconciliationService) -- is some fourteen orders of magnitude above such a residual and below
     * anything a customer can be credited with: points are credited in whole units (App\Services\Customer\CustomerPointsWriter).
     */
    private const SMALLEST_HOLDING = 0.01;

    /** Of a country that keeps its own balance, in its own money: a fils is money there, and no currency served here has a smaller coin. */
    private const SMALLEST_HOLDING_OF_A_COUNTRY = 0.001;

    public function __construct(private readonly MarketBalanceReader $balances)
    {
    }

    public function blockingReason(User $customer): ?string
    {
        if (!config('gcc.account_deletion.refuse_while_balance_remains')) {
            return null;
        }

        $holdings = $this->holdingsNow(customer: $customer);

        if ($this->isHeldInACountry(kind: MarketBalanceKind::Wallet, customer: $holdings)) {
            return 'you_can_not_delete_account_while_your_wallet_holds_money';
        }

        if ($this->isHeldInACountry(kind: MarketBalanceKind::Loyalty, customer: $holdings)) {
            return 'you_can_not_delete_account_while_you_still_have_loyalty_points';
        }

        return null;
    }

    /**
     * The two columns read again under the customer's own key. Both callers hydrate the customer before they count their orders, ask the Auction addon and
     * delete a profile image, so a refund credited in that window is money the store holds and a guard that trusts the hydrated copy answers from before the
     * credit. Reading the row again does not make the deletion atomic -- only a lock held across the delete would -- but it costs one read on a route that
     * runs once in the life of an account, and it closes the half of the window that is this guard's own. If the row has gone in the meantime, what the
     * caller hydrated is all there is to weigh.
     */
    private function holdingsNow(User $customer): User
    {
        return User::whereKey($customer->getKey())->first(['id', 'wallet_balance', 'loyalty_point']) ?? $customer;
    }

    /** In any country by itself: what is owed in one is not paid by what is held in another. */
    private function isHeldInACountry(MarketBalanceKind $kind, User $customer): bool
    {
        foreach ($this->balances->ofEachMarket(kind: $kind, customer: $customer) as $market => $amount) {
            if ($this->isHeld(amount: (float) $amount, smallest: $market === '' ? self::SMALLEST_HOLDING : self::SMALLEST_HOLDING_OF_A_COUNTRY)) {
                return true;
            }
        }

        return false;
    }

    /** A debt is held as surely as a credit, so what counts is the distance from zero. */
    private function isHeld(float $amount, float $smallest): bool
    {
        return round(abs($amount), 10) >= $smallest;
    }
}
