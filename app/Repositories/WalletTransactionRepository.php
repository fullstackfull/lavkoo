<?php

namespace App\Repositories;

use App\Contracts\Repositories\WalletTransactionRepositoryInterface;
use App\Models\WalletTransaction;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use App\Services\Storefront\LedgerOrigin;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class WalletTransactionRepository implements WalletTransactionRepositoryInterface
{
    public function __construct(
        private readonly WalletTransaction $walletTransaction,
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

    /**
     * Moves money into or out of a customer's wallet and records it, through the one locked writer.
     *
     * The copy of that write this held is gone: {@see CustomerWalletWriter} reads and writes the balance with the customer's row
     * locked, and {@see WalletPosting} shapes the amount. No live caller reaches it since the seller panel's referral credit hands the
     * writer its own posting (e:396). The copy's own loyalty arithmetic was the APPS' reading of what a point is worth, so that is the
     * reading named here; it now comes from {@see \App\Services\Loyalty\WhatAPointIsWorth}, which reads the rate through
     * `getWebConfig`, so a market with its own exchange rate converts at ITS rate (E-02).
     *
     * @param array<string, mixed> $payment_data
     * @return bool|WalletTransaction the row for the types {@see CustomerWalletWriter::RETURNS_THE_ROW} names, `true` for the rest, and
     *                                false when the wallet is switched off, the customer does not exist, the balance would go below
     *                                nothing, or the write failed and was rolled back.
     */
    public function addWalletTransaction(string $user_id, float $amount, string $transactionType, ?string $reference = null, array $payment_data = [], ?LedgerOrigin $origin = null): bool|WalletTransaction
    {
        return CustomerWalletWriter::write(
            customerId: $user_id,
            posting: $transactionType === 'loyalty_point'
                ? WalletPosting::loyaltyPointsConvertedInTheApi(points: $amount, reference: $reference, paymentData: $payment_data)
                : WalletPosting::of(transactionType: $transactionType, amount: $amount, reference: $reference, paymentData: $payment_data),
            origin: $origin,
        );
    }
}
