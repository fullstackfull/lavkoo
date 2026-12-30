<?php

namespace App\Services\Privacy;

use App\Exceptions\AuditLineNotWrittenException;
use App\Services\AuditLogger;
use App\Services\Platform\Policy;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What accounts left behind that were closed before the shop kept a list of them ({@see ClosedAccounts}).
 *
 * It cannot be brought back, so nothing goes until somebody turns the rule of the panel on. Then each night takes a few hundred accounts and writes one line in the
 * audit log. An account is only one of these if its number is gone from the list of customers, and a row only goes if it is surely a customer's
 * ({@see RecordsOfACustomer::onlyWhatIsSurelyACustomers()}).
 */
final class FormerlyClosedAccounts
{
    /** The rule of the panel. */
    public const IS_CLEARED = 'clear_what_formerly_closed_accounts_left';

    public const ACCOUNTS_IN_A_NIGHT = 500;

    /** The one that {@see ClosedAccounts} keeps. */
    private const THE_LIST = 'closed_customer_accounts';

    private const ACCOUNTS_AT_A_TIME = 100;

    /** Where somebody who left may still be named, beside what goes. Not in the reviews, which a shop may have brought along without their writers. */
    private const LOOKED_THROUGH = ['analytics_visitors'];

    public function __construct(
        private readonly OpenMattersOfACustomer $openMatters,
        private readonly ForgetsACustomer $forgetsACustomer,
        private readonly Policy $policy,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /**
     * How much the rule would take at most. It only reads.
     *
     * @return array{accounts: int, rows: int}|null null where this shop cannot tell
     */
    public function whatIsLeft(): ?array
    {
        $highest = $this->highestCustomer();
        if ($highest === null) {
            return null;
        }
        $numbers = null;
        $rows = 0;
        foreach ($this->tables() as $table => $rule) {
            $ofGoneAccounts = $this->ofGoneAccounts(table: $table, rule: $rule, highest: $highest, known: static fn (Builder $known): Builder => $known->whereNotNull('settled_at'));
            // As a number everywhere: one table writes it as a text, and a text and a number are two accounts to a union.
            $itsNumbers = (clone $ofGoneAccounts)->selectRaw("{$table}.{$rule['by']} + 0 as customer")->distinct();
            $numbers = $numbers?->union($itsNumbers) ?? $itsNumbers;
            $rows += $rule['becomes'] === RecordsOfACustomer::GOES ? $this->rowsWithWhatBelongsToThem(table: $table, rows: $ofGoneAccounts) : 0;
        }

        return ['accounts' => $numbers === null ? 0 : DB::query()->fromSub($numbers, 'gone')->distinct()->count('customer'), 'rows' => $rows];
    }

    /** @return int how many accounts were cleared: none as long as the rule is off */
    public function clear(): int
    {
        $highest = $this->policy->get(self::IS_CLEARED) ? $this->highestCustomer() : null;
        if ($highest === null) {
            return 0;
        }
        $this->writeDownWhoIsFound(highest: $highest);
        $due = $this->due(highest: $highest);
        if ($due->isEmpty()) {
            return 0;
        }

        try {
            DB::transaction(function () use ($due): void {
                $rows = 0;
                foreach ($due->chunk(self::ACCOUNTS_AT_A_TIME) as $some) {
                    $rows += $this->forgetsACustomer->forgetFormerlyClosed(customerIds: $some->values()->all());
                    DB::table(self::THE_LIST)->whereIn('customer_id', $some)->update(['settled_at' => now()]);
                }
                $this->auditLogger->recordOrFail(action: 'privacy.formerly_closed_accounts_cleared', after: ['accounts' => $due->count(), 'rows_deleted' => $rows]);
            });
        } catch (AuditLineNotWrittenException $notWritten) {
            // Nothing is taken that nobody can trace, and the rest of the nightly round goes on.
            report($notWritten);

            return 0;
        }

        return $due->count();
    }

    /** A number above the highest one was never seen to be a customer's. An empty list is a broken server and not a shop whose customers all left. */
    private function highestCustomer(): ?int
    {
        $highest = Schema::hasTable(self::THE_LIST) ? DB::table('users')->max('id') : null;

        return $highest === null ? null : (int) $highest;
    }

    /** @return array<string, array<string, mixed>> */
    private function tables(): array
    {
        return array_filter(
            RecordsOfACustomer::byNumber(),
            static fn (array $rule, string $table): bool => ($rule['becomes'] === RecordsOfACustomer::GOES || in_array($table, self::LOOKED_THROUGH, true))
                && RecordsOfACustomer::isHeldHere(table: $table, rule: $rule),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @param Closure(Builder): Builder $known which accounts of the list are left out */
    private function ofGoneAccounts(string $table, array $rule, int $highest, Closure $known): Builder
    {
        $names = "{$table}.{$rule['by']}";

        return RecordsOfACustomer::onlyWhatIsSurelyACustomers(table: $table, rows: DB::table($table)->where($rule['where'] ?? []))
            ->where($names, '>', 0)->whereRaw("{$names} + 0 <= ?", [$highest])
            ->whereNotExists(static fn (Builder $customer): Builder => $customer->from('users')->whereColumn('users.id', $names))
            ->whereNotExists(static fn (Builder $account): Builder => $known($account->from(self::THE_LIST)->whereColumn(self::THE_LIST . '.customer_id', $names)));
    }

    private function rowsWithWhatBelongsToThem(string $table, Builder $rows): int
    {
        $count = (clone $rows)->count();
        foreach (RecordsOfACustomer::belonging() as $child => $rule) {
            if ($count > 0 && $rule['of'] === $table && Schema::hasTable($child)) {
                $count += DB::table($child)->whereIn($rule['by'], (clone $rows)->select("{$table}.{$rule['from']}"))->count();
            }
        }

        return $count;
    }

    private function writeDownWhoIsFound(int $highest): void
    {
        $found = collect();
        foreach ($this->tables() as $table => $rule) {
            if ($found->count() < self::ACCOUNTS_IN_A_NIGHT) {
                $found = $found->merge($this->ofGoneAccounts(table: $table, rule: $rule, highest: $highest, known: static fn (Builder $known): Builder => $known)
                    ->distinct()->limit(self::ACCOUNTS_IN_A_NIGHT)->pluck("{$table}.{$rule['by']}")->map(static fn (int|string $number): int => (int) $number))->unique();
            }
        }
        DB::table(self::THE_LIST)->insertOrIgnore($found->take(self::ACCOUNTS_IN_A_NIGHT)
            ->map(static fn (int $customerId): array => ['customer_id' => $customerId, 'closed_at' => now(), 'was_closed_before_the_list' => true])->values()->all());
    }

    /**
     * Every number of the list is asked again: what goes cannot be brought back, so a line that names nobody or somebody who has an account is thrown away.
     * Who waits for something open waits like everybody else: at most the days the owner allows, counted from the night they were found.
     *
     * @return Collection<int, int> the numbers of the accounts
     */
    private function due(int $highest): Collection
    {
        $due = collect();
        $lastDay = now()->subDays($this->policy->int(ClosedAccounts::DAYS_KEPT));
        DB::table(self::THE_LIST)->where('was_closed_before_the_list', true)->whereNull('settled_at')
            ->chunkById(self::ACCOUNTS_AT_A_TIME, function (Collection $accounts) use (&$due, $lastDay, $highest): bool {
                $found = $accounts->pluck('closed_at', 'customer_id');
                $haveAnAccount = DB::table('users')->whereIn('id', $found->keys())->pluck('id', 'id');
                $gone = $found->filter(static fn (?string $since, int $customerId): bool => $customerId > 0 && $customerId <= $highest && !$haveAnAccount->has($customerId));
                DB::table(self::THE_LIST)->whereIn('customer_id', $found->diffKeys($gone)->keys())->delete();
                $open = $this->openMatters->ofEach($gone->keys()->all());
                $due = $due->merge($gone
                    ->filter(static fn (?string $since, int $customerId): bool => !isset($open[$customerId]) || Carbon::parse($since)->lte($lastDay))->keys());

                return $due->count() < self::ACCOUNTS_IN_A_NIGHT;
            });

        return $due->take(self::ACCOUNTS_IN_A_NIGHT);
    }
}
