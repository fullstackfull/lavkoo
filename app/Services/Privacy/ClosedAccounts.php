<?php

namespace App\Services\Privacy;

use App\Models\User;
use App\Services\Platform\Policy;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The accounts that were closed, and what is still kept of them.
 *
 * An account with nothing open is settled the moment it is closed. One with something open keeps its conversations, and the daily round takes them once nothing is
 * open any more, at the latest after the days the owner allows. Accounts that were closed before there was such a list are {@see FormerlyClosedAccounts}.
 */
final class ClosedAccounts
{
    /** The rule of the panel: how long the conversations of a closed account may wait for what is open. */
    public const DAYS_KEPT = 'closed_account_conversations_days';

    public const EMAIL_DOMAIN = '@deleted.invalid';

    /** On the request that closed an account: whose it was. What is counted once the answer is out names them no more. */
    public const OF_THIS_REQUEST = 'closed_customer_account';

    private const TABLE = 'closed_customer_accounts';

    /** Closed on one day and settled by the round of the next. */
    private const HOURS_BEFORE_THE_ROUND = 12;

    private const ACCOUNTS_AT_A_TIME = 100;

    public function __construct(private readonly OpenMattersOfACustomer $openMatters, private readonly ForgetsACustomer $forgetsACustomer, private readonly Policy $policy)
    {
    }

    /** @param bool $wasInUse an account that was brought back and is closed again is closed anew, whatever the list said of the first time */
    public function remember(int $customerId, bool $isSettled, bool $isRowKeptForWhatIsOpen = false, bool $wasInUse = true): void
    {
        if (Schema::hasTable(self::TABLE)) {
            // Closing an account that is closed already does not make what waits wait longer.
            DB::table(self::TABLE)->updateOrInsert(['customer_id' => $customerId], static fn (bool $isKnown): array => [
                'settled_at' => $isSettled ? now() : null, 'is_row_kept_for_what_is_open' => $isRowKeptForWhatIsOpen, ...($isKnown && !$wasInUse ? [] : ['closed_at' => now(), 'was_closed_before_the_list' => false]),
            ]);
        }
    }

    /**
     * @param Closure(User): bool $staysForTheBooks whether the empty row of an account is still needed: a refund may have gone to its wallet since
     * @return int how many accounts were settled
     */
    public function settle(Closure $staysForTheBooks): int
    {
        // An empty list of customers is a broken server and not a shop whose customers all left.
        if (!Schema::hasTable(self::TABLE) || !DB::table('users')->exists()) {
            return 0;
        }
        $settled = 0;
        DB::table(self::TABLE)->where('was_closed_before_the_list', false)->whereNull('settled_at')->where('closed_at', '<=', now()->subHours(self::HOURS_BEFORE_THE_ROUND))
            ->chunkById(self::ACCOUNTS_AT_A_TIME, function (Collection $accounts) use (&$settled, $staysForTheBooks): void {
                $settled += $this->settleThose(accounts: $accounts->keyBy('customer_id'), staysForTheBooks: $staysForTheBooks);
            });

        return $settled;
    }

    private function settleThose(Collection $accounts, Closure $staysForTheBooks): int
    {
        $live = DB::table('users')->whereIn('id', $accounts->keys())->whereNot(self::isClosed(...))->pluck('id');
        DB::table(self::TABLE)->whereIn('customer_id', $live)->delete();
        $closed = $accounts->except($live->all());

        $open = $this->openMatters->ofEach($closed->keys()->all());
        $lastDay = now()->subDays($this->policy->int(self::DAYS_KEPT));
        $due = $closed->filter(static fn (object $account, int $customerId): bool => !isset($open[$customerId]) || Carbon::parse($account->closed_at)->lte($lastDay));
        if ($due->isEmpty()) {
            return 0;
        }

        DB::transaction(function () use ($due, $staysForTheBooks): void {
            $this->forgetsACustomer->forgetClosed(customerIds: $due->keys()->all());
            User::query()->whereIn('id', $due->where('is_row_kept_for_what_is_open', 1)->keys())->get()->reject($staysForTheBooks)->each->delete();
            DB::table(self::TABLE)->whereIn('customer_id', $due->keys())->update(['settled_at' => now()]);
        });

        return $due->count();
    }

    /** What a page asked for names nobody whose account that very request closed. */
    public static function withoutTheNumber(string $path, int $customerId): string
    {
        return implode('/', array_map(static fn (string $part): string => $part === (string) $customerId ? '{id}' : $part, explode('/', $path)));
    }

    private static function isClosed(Builder $account): Builder
    {
        return $account->where('users.email', 'like', '%' . self::EMAIL_DOMAIN);
    }
}
