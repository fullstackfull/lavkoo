<?php

namespace App\Services;

use App\Models\LoyaltyPointTransaction;
use App\Services\Wallet\MarketBalanceReader;
use App\Enums\Wallet\MarketBalanceKind;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Privacy\ClosedAccounts;
use App\Services\Privacy\CopyOfACustomersData;
use App\Services\Privacy\ForgetsACustomer;
use App\Services\Privacy\OpenMattersOfACustomer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Closing a customer account without destroying the money history.
 *
 * A wallet or a loyalty movement is a financial record: it is appended and never edited, and the balance it leaves behind has to stay
 * readable once the customer is gone. The customer row IS that balance record -- `wallet_balance` and `loyalty_point` live on it -- and
 * it is also the only parent the two ledgers have, so an account that holds money, or has ever moved any, is closed by ANONYMISING the
 * row instead of removing it: the personal data goes, the money and its history stay, and nothing can sign in as the account again.
 *
 * An account that holds nothing and has moved nothing is deleted outright, exactly as before: there is no history to keep, and a live
 * store must not start keeping rows it never kept.
 *
 * An ORDER is history of the same kind, and it is weighed here only when `gcc.account_deletion.keep_the_row_an_order_names` says so --
 * off as it ships, because keeping a row for an order is a retention decision rather than an engineering one. config/gcc.php says why.
 *
 * What the shop holds beside the row -- addresses, conversations, what somebody looked at -- goes in either case, by the list of
 * {@see \App\Services\Privacy\RecordsOfACustomer}, which also says what stays and why. Conversations wait while something is open.
 */
class CustomerAccountDeletionService
{
    /** What a closed account carries instead of a name, an address or a telephone number. */
    private const CLOSED = 'deleted';

    /** RFC 2606 reserves `.invalid`, so a closed account's placeholder address can never reach anybody. */
    private const CLOSED_EMAIL_DOMAIN = ClosedAccounts::EMAIL_DOMAIN;

    public function __construct(
        private readonly ForgetsACustomer $forgetsACustomer,
        private readonly CopyOfACustomersData $copyOfTheirData,
        private readonly OpenMattersOfACustomer $openMatters,
        private readonly ClosedAccounts $closedAccounts,
    ) {
    }

    /**
     * What is open between the shop and the customer keeps their conversations, and an empty row for the shop to find them under. {@see settleClosedAccounts()}
     * takes both once nothing is open.
     */
    public function closeAccount(User $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $wasInUse = !str_ends_with((string) $customer->email, self::CLOSED_EMAIL_DOMAIN);
            $isSomethingOpen = $this->openMatters->of(customerId: (int) $customer->id) !== [];
            $this->forgetsACustomer->forget(customer: $customer, keepsTheConversations: $isSomethingOpen);
            $staysForTheBooks = $this->holdsMoneyOrHistory($customer);
            $staysForTheBooks || $isSomethingOpen ? $this->anonymise($customer) : $customer->delete();
            $this->closedAccounts->remember(customerId: (int) $customer->id, isSettled: !$isSomethingOpen, isRowKeptForWhatIsOpen: $isSomethingOpen && !$staysForTheBooks, wasInUse: $wasInUse);
        });
        request()->attributes->set(ClosedAccounts::OF_THIS_REQUEST, (int) $customer->id);
        $this->copyOfTheirData->forget(customerId: $customer->id);
    }

    /** What was kept for something open goes once it is over. @return int how many accounts were settled */
    public function settleClosedAccounts(): int
    {
        return $this->closedAccounts->settle(staysForTheBooks: $this->holdsMoneyOrHistory(...));
    }

    /** A balance either way round is money, so a negative one counts: it is a debt the books have to keep. */
    private function holdsMoneyOrHistory(User $customer): bool
    {
        return $this->holdsSomethingInACountry($customer)
            || WalletTransaction::where('user_id', $customer->id)->exists()
            || LoyaltyPointTransaction::where('user_id', $customer->id)->exists()
            || $this->hasAnOrderToGoOnNaming($customer);
    }

    /** In every country by itself: a debt in one and as much money in another are not nothing, though the one column adds them up to it. */
    private function holdsSomethingInACountry(User $customer): bool
    {
        foreach (MarketBalanceKind::cases() as $kind) {
            if (array_filter(app(MarketBalanceReader::class)->ofEachMarket(kind: $kind, customer: $customer), static fn (mixed $held): bool => (float) $held !== 0.0) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * An order the customer placed, when the platform has been told to keep the row such an order names.
     *
     * Asked through `Order::ownedByCustomer()` rather than by `customer_id` alone, because a GUEST order keeps the guest id in that same
     * column: a registered customer's id can match a guest's order, and closing one account would then keep a row for the other's history.
     * The state of the order is not weighed here -- an ongoing one has already refused the deletion at both of the customer's own routes --
     * so what this reads is the finished orders, which are the ones left behind.
     */
    private function hasAnOrderToGoOnNaming(User $customer): bool
    {
        return (bool) config('gcc.account_deletion.keep_the_row_an_order_names')
            && Order::ownedByCustomer($customer->id)->exists();
    }

    /**
     * The customer's own details are replaced by a marker built from the row's id, so that a unique index on the address or the telephone
     * number is still satisfied and the same person can register again. The balance columns and the ledgers are not touched at all.
     *
     * The password becomes the hash of a secret nobody holds rather than an empty column: the hasher refuses a value that is not a hash
     * of the configured algorithm, and a login path must be able to compare against this row and simply fail.
     */
    private function anonymise(User $customer): void
    {
        $customer->tokens()->update(['revoked' => true]);
        $customer->forceFill([
            'name' => null,
            'f_name' => self::CLOSED,
            'l_name' => self::CLOSED,
            'email' => self::CLOSED . '-' . $customer->id . self::CLOSED_EMAIL_DOMAIN,
            'phone' => self::CLOSED . '-' . $customer->id,
            'password' => Hash::make(Str::random(64)),
            'remember_token' => null,
            'temporary_token' => null,
            'image' => null,
            'street_address' => null,
            'city' => null,
            'zip' => null,
            'country' => null,
            'house_no' => null,
            'apartment_no' => null,
            'cm_firebase_token' => null,
            'cm_firebase_token_web' => null,
            'login_medium' => null,
            'social_id' => null,
            'referral_code' => null,
            'payment_card_last_four' => null,
            'payment_card_brand' => null,
            'payment_card_fawry_token' => null,
            'is_active' => 0,
            'is_phone_verified' => 0,
            'is_email_verified' => 0,
        ])->save();
    }
}
