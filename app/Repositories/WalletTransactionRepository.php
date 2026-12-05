<?php

namespace App\Repositories;

use App\Contracts\Repositories\WalletTransactionRepositoryInterface;
use App\Models\WalletTransaction;
use App\Models\AddFundBonusCategories;
use App\Models\BusinessSetting;
use App\Models\User;
use App\Services\Customer\CustomerBalanceLock;
use App\Services\Customer\WalletMinorUnit;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Wallet\MarketBalanceAuthority;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Wallet\WalletOverdraft;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class WalletTransactionRepository implements WalletTransactionRepositoryInterface
{
    public function __construct(
        private readonly WalletTransaction      $walletTransaction,
        private readonly BusinessSetting        $businessSetting,
        private readonly User                   $user,
        private readonly AddFundBonusCategories $addFundBonusCategories,
    )
    {
    }


    public function add(array $data): string|object
    {
        return $this->walletTransaction->create($data);
    }

    public function getFirstWhere(array $params, array $relations = []): ?Model
    {
        return $this->walletTransaction->where($params)->with($relations)->first();
    }

    public function getList(array $orderBy = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->walletTransaction->with($relations)->when(!empty($orderBy), function ($query) use ($orderBy) {
            $query->orderBy(array_key_first($orderBy), array_values($orderBy)[0]);
        });
        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit);
    }

    public function getListWhere(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        $query = $this->walletTransaction
            ->when(!empty($searchValue), function ($query) use ($searchValue) {
                $query->where(function ($query) use ($searchValue) {
                    $query->where('transaction_id', 'like', '%' . $searchValue . '%')
                        ->orWhere('reference', 'like', '%' . $searchValue . '%')
                        ->orWhereHas('user', function ($q) use ($searchValue) {
                            $q->where('f_name', 'like', '%' . $searchValue . '%')
                                ->orWhere('l_name', 'like', '%' . $searchValue . '%')
                                ->orWhereRaw("CONCAT(f_name, ' ', l_name) like ?", ['%' . $searchValue . '%'])
                                ->orWhere('email', 'like', '%' . $searchValue . '%');
                        });
                });
            })
            ->when(!empty($filters['from']) && !empty($filters['to']), function ($query) use ($filters) {
                $query->whereBetween('created_at', [$filters['from'] . ' 00:00:00', $filters['to'] . ' 23:59:59']);
            })
            ->when(!empty($filters['from']) && empty($filters['to']), function ($query) use ($filters) {
                $query->where('created_at', '>=', $filters['from'] . ' 00:00:00');
            })
            ->when(empty($filters['from']) && !empty($filters['to']), function ($query) use ($filters) {
                $query->where('created_at', '<=', $filters['to'] . ' 23:59:59');
            })
            ->when(!empty($filters['transaction_type']) && $filters['transaction_type'] != 'all', function ($query) use ($filters) {
                $query->where('transaction_type', $filters['transaction_type']);
            })
            ->when(!empty($filters['customer_id']) && $filters['customer_id'] != 'all', function ($query) use ($filters) {
                $query->where('user_id', $filters['customer_id']);
            })->latest();

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends(['searchValue' => $searchValue]);
    }

    public function getListWhereSelect(array $orderBy = [], ?string $searchValue = null, array $filters = [], array $relations = [], int|string $dataLimit = DEFAULT_DATA_LIMIT, ?int $offset = null): Collection|LengthAwarePaginator
    {
        // Two sums over the whole filtered set and no GROUP BY, which is ONE row: a `latest()` on top of that sorted an
        // implicit group by a column the group does not name, and a server with ONLY_FULL_GROUP_BY answers error 1140
        // ("mixing of GROUP columns with no GROUP columns is illegal if there is no GROUP BY clause") -- the wallet report
        // screen was a 500 under strict mode. Sorting one row changes nothing, so the sort is gone and the two figures are
        // the two figures.
        $query = $this->walletTransaction->selectRaw('sum(credit) as total_credit, sum(debit) as total_debit')
            ->when((!empty($filters['from']) && !empty($filters['to'])), function ($query) use ($filters) {
                $query->whereBetween('created_at', [$filters['from'] . ' 00:00:00', $filters['to'] . ' 23:59:59']);
            })
            ->when(!empty($filters['transaction_type']) && $filters['transaction_type'] != 'all', function ($query) use ($filters) {
                $query->where('transaction_type', $filters['transaction_type']);
            })
            ->when(!empty($filters['customer_id']) && $filters['customer_id'] != 'all', function ($query) use ($filters) {
                $query->where('user_id', $filters['customer_id']);
            });

        return $dataLimit == 'all' ? $query->get() : $query->paginate($dataLimit)->appends(['searchValue' => $searchValue]);
    }

    public function addWalletTransaction(string $user_id, float $amount, string $transactionType, ?string $reference = null, array $payment_data = [], ?LedgerOrigin $origin = null): bool|WalletTransaction
    {
        if ($this->businessSetting->where('type', 'wallet_status')->first()->value != 1) return false;

        return CustomerBalanceLock::apply($user_id, function (User $user) use ($user_id, $amount, $transactionType, $reference, $payment_data, $origin) {
            $currentBalance = $user->wallet_balance;

            $wallet_transaction = new WalletTransaction();
            $wallet_transaction['user_id'] = $user->id;
            $wallet_transaction['transaction_id'] = Str::uuid();
            $wallet_transaction['reference'] = $reference;
            $wallet_transaction['transaction_type'] = $transactionType;
            $wallet_transaction['payment_method'] = $payment_data['payment_method'] ?? null;

            $debit = 0.0;
            $credit = 0.0;
            $addFundToWalletBonus = 0;

            if (in_array($transactionType, ['add_fund_by_admin', 'add_fund', 'order_refund', 'loyalty_point', 'return_order_amount_by_admin'])) {
                $credit = $amount;
                if ($transactionType == 'add_fund') {
                    $wallet_transaction['admin_bonus'] = $this->addFundToWalletBonus(amount: currencyConverter(amount: $amount ?? 0));
                    $addFundToWalletBonus = $this->addFundToWalletBonus(amount: currencyConverter(amount: $amount ?? 0));
                } else if ($transactionType == 'loyalty_point') {
                    $credit = (($amount / $this->businessSetting->where('type', 'loyalty_point_exchange_rate')->first()->value) * currencyConverter(1));
                }
            } else if ($transactionType == 'order_place') {
                $debit = $amount;
            }

            // One unit for the credit, whichever writer is asked (E-16). Off as it ships: the amount is handed straight back.
            $credit_amount = WalletMinorUnit::credited(currencyConverter(amount: $credit));
            $debit_amount = currencyConverter(amount: $debit);
            // Read BEFORE the overdraft guard, because it is what says which market this movement belongs to: a market switched over for
            // writes (E-01, GCC-15 slice 4) is judged against ITS OWN account -- the balance the movement is about to be made from --
            // and not against this column, which for such a market is no longer its balance. The market is read off the ROW and not off
            // the request, the way the four other writers of this money read it.
            $wallet_transaction->fill(app(LedgerAttribution::class)->of(table: $wallet_transaction->getTable(), origin: $origin));
            $market = (string) ($wallet_transaction->{MarketBalanceKind::MARKET_COLUMN} ?? '');
            $authority = app(MarketBalanceAuthority::class);
            $balanceBefore = $authority->balanceToJudge(
                kind: MarketBalanceKind::Wallet,
                customerId: $user->id,
                market: $market,
                otherwise: static fn (): float => (float) $currentBalance,
            );

            if (WalletOverdraft::refuses($balanceBefore, $debit_amount)) {
                return false;
            }
            // The row carries the balance the account ENDS with, bonus included (E-16). All four copies of this write set the
            // account to `previous + bonus + credit - debit` and wrote `previous + credit - debit` on the row, so an `add_fund`
            // row that earned a bonus understated the account by exactly the bonus it was printing in the next column -- on the
            // admin wallet report, which prints both on one line, and in the add-fund email, which prints the row's balance as
            // the customer's new balance. One figure, used twice, is why the two cannot disagree again
            // (App\Services\Customer\CustomerWalletWriter already writes it this way). Rows written before this are NOT
            // rewritten and keep the understated figure; they stay reconcilable, because `admin_bonus` is on the row in both
            // eras.
            $balanceAfter = $currentBalance + $addFundToWalletBonus + $credit_amount - $debit_amount;
            $wallet_transaction['credit'] = $credit_amount;
            $wallet_transaction['debit'] = $debit_amount;
            $wallet_transaction['balance'] = $balanceAfter;
            $wallet_transaction['created_at'] = now();
            $wallet_transaction['updated_at'] = now();

            if ($authority->appliesTo($market)) {
                $held = $authority->apply(
                    kind: MarketBalanceKind::Wallet,
                    customerId: $user->id,
                    market: $market,
                    delta: $addFundToWalletBonus + $credit_amount - $debit_amount,
                );

                // No account is open in that market, so nothing is written: not the account, not the column, not the ledger row.
                if ($held === null) {
                    return false;
                }

                // The row carries the balance of the market the movement was in, because a statement of that market is read against it.
                $wallet_transaction['balance'] = $held;
            }

            // And the one column goes on recording every movement exactly as it does today, so no reader of it goes stale and turning
            // `writes_for` off leaves nothing in it that was ever wrong.
            $this->user->where('id', $user_id)->update(['wallet_balance' => $balanceAfter]);
            $wallet_transaction->save();

            if (in_array($transactionType, ['loyalty_point', 'order_place', 'add_fund_by_admin'])) return $wallet_transaction;
            return true;
        });
    }

    public function addFundToWalletBonus(float $amount): string|float
    {
        $bonuses = $this->addFundBonusCategories->where('is_active', 1)
            ->whereDate('start_date_time', '<=', now())
            ->whereDate('end_date_time', '>=', now())
            ->where('min_add_money_amount', '<=', $amount)
            ->get();

        $applicableBonuses = $bonuses->where('min_add_money_amount', $bonuses->max('min_add_money_amount'));

        foreach ($applicableBonuses as $key => $item) {
            $item->applied_bonus_amount = $item->bonus_type == 'percentage' ? ($amount * $item->bonus_amount) / 100 : $item->bonus_amount;

            //max bonus check
            if ($item->bonus_type == 'percentage' && $item->applied_bonus_amount > $item->max_bonus_amount) {
                $item->applied_bonus_amount = $item->max_bonus_amount;
            }
        }
        return $bonuses->max('applied_bonus_amount') ?? 0;
    }
}
