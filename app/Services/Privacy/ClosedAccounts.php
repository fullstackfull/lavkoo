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
 * open any more, at the latest after the days the owner allows. The round also finds the accounts that were closed before there was such a list: what was left of
 * them goes a day after it is found, and only if the account is still closed then.
 */
final class ClosedAccounts
{
    /** The rule of the panel: how long the conversations of a closed account may wait for what is open. */
    public const DAYS_KEPT = 'closed_account_conversations_days';

    public const EMAIL_DOMAIN = '@deleted.invalid';

    private const TABLE = 'closed_customer_accounts';

    /** Found by the round of one day and settled by that of the next. */
    private const HOURS_BEFORE_THE_ROUND = 12;

    private const ACCOUNTS_AT_A_TIME = 100;

    private const FOUND_IN_ONE_ROUND = 500;

    /** Where somebody who left may still be named, beside what goes. Not in the reviews, which a shop may have brought along without their writers. */
    private const LOOKED_THROUGH = ['analytics_visitors'];

    public function __construct(private readonly OpenMattersOfACustomer $openMatters, private readonly ForgetsACustomer $forgetsACustomer, private readonly Policy $policy)
    {
    }

    public function remember(int $customerId, bool $isSettled, bool $isRowKeptForWhatIsOpen = false): void
    {
        if (Schema::hasTable(self::TABLE)) {
            // An account that is closed twice was closed the first time: what waits does not wait longer for it.
            DB::table(self::TABLE)->updateOrInsert(['customer_id' => $customerId], static fn (bool $isKnown): array => [
                'settled_at' => $isSettled ? now() : null, 'is_row_kept_for_what_is_open' => $isRowKeptForWhatIsOpen, ...($isKnown ? [] : ['closed_at' => now()]),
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
        DB::table(self::TABLE)->whereNull('settled_at')->where('closed_at', '<=', now()->subHours(self::HOURS_BEFORE_THE_ROUND))
            ->chunkById(self::ACCOUNTS_AT_A_TIME, function (Collection $accounts) use (&$settled, $staysForTheBooks): void {
                $settled += $this->settleThose(accounts: $accounts->keyBy('customer_id'), staysForTheBooks: $staysForTheBooks);
            });
        $this->lookForThoseClosedBefore();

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

    private function lookForThoseClosedBefore(): void
    {
        $found = collect();
        foreach (RecordsOfACustomer::byNumber() as $table => $rule) {
            $isLookedThrough = $rule['becomes'] === RecordsOfACustomer::GOES || in_array($table, self::LOOKED_THROUGH, true);
            if ($isLookedThrough && $found->count() < self::FOUND_IN_ONE_ROUND && RecordsOfACustomer::isHeldHere(table: $table, rule: $rule)) {
                $found = $found->merge($this->namedAndClosed(table: $table, rule: $rule))->unique();
            }
        }
        foreach ($found->take(self::FOUND_IN_ONE_ROUND) as $customerId) {
            $this->remember(customerId: (int) $customerId, isSettled: false);
        }
    }

    /** @return Collection<int, int|string> the customers a table names whose account is gone or empty and who are not on the list */
    private function namedAndClosed(string $table, array $rule): Collection
    {
        $names = "{$table}.{$rule['by']}";

        return DB::table($table)->leftJoin('users', 'users.id', '=', $names)
            ->where($names, '>', 0)
            ->where(collect($rule['where'] ?? [])->mapWithKeys(static fn (mixed $value, string $column): array => ["{$table}.{$column}" => $value])->all())
            ->where(static fn (Builder $account): Builder => $account->whereNull('users.id')->orWhere(self::isClosed(...)))
            ->whereNotExists(static fn (Builder $known): Builder => $known->from(self::TABLE)->whereColumn(self::TABLE . '.customer_id', $names))
            ->distinct()->limit(self::FOUND_IN_ONE_ROUND)->pluck($names);
    }

    private static function isClosed(Builder $account): Builder
    {
        return $account->where('users.email', 'like', '%' . self::EMAIL_DOMAIN);
    }
}
