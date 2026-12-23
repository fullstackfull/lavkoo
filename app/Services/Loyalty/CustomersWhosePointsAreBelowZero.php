<?php

namespace App\Services\Loyalty;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Models\User;
use App\Services\Staff\StaffCountryScope;
use App\Services\Wallet\MarketBalanceReader;

/**
 * The customers whose points are below zero, for the operator's loyalty report (E-14, the "report" half of decision 5).
 *
 * A refund can take back more points than the customer still holds, and their new points then only pay that back
 * ({@see WhenARefundWouldTakePointsBelowZero}). The customer's page printed "-20" about it, and no screen said there was anybody to look for.
 *
 * A restricted employee is answered null before the customers are read: the balance is one figure for every market together, so it is not
 * theirs to see (G-07), and the read goes through the whole customers table.
 */
final class CustomersWhosePointsAreBelowZero
{
    /** How many are named. The others are only counted, so the report stays one short page however many there are. */
    private const LISTED = 10;

    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepo,
        private readonly StaffCountryScope $staffCountries,
        private readonly MarketBalanceReader $balances,
    ) {
    }

    /**
     * How many there are, how far below zero they are together, the furthest below by name, and how many that leaves unnamed. Null when
     * there is nobody to report, or nobody this employee may be told about.
     *
     * @return array{customers: int, points: float, listed: list<array{id: int, name: string, market: string, points: float|int|null}>, unlisted: int}|null
     */
    public function report(): ?array
    {
        if ($this->staffCountries->restricts()) {
            return null;
        }

        $listedMarkets = $this->balances->listedMarkets();
        $customers = $listedMarkets === []
            ? $this->customerRepo->getListWithPointsBelowZero(dataLimit: self::LISTED)
            : $this->customerRepo->getListWithPointsBelowZeroInACountry(dataLimit: self::LISTED, listedMarkets: $listedMarkets);

        if ($customers->isEmpty()) {
            return null;
        }

        $inAll = $customers->first();

        return [
            'customers' => (int) $inAll->customers_below_zero,
            'points' => abs((float) $inAll->points_below_zero),
            'listed' => $customers->map(fn (User $customer): array => [
                'id' => $customer->id,
                'name' => trim($customer->f_name . ' ' . $customer->l_name),
                'market' => (string) $customer->market,
                'points' => $listedMarkets === [] ? $this->balances->points(customer: $customer) : (float) $customer->points,
            ])->all(),
            'unlisted' => (int) $inAll->customers_below_zero - $customers->unique('id')->count(),
        ];
    }
}
