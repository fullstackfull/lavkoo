<?php

namespace App\Services\Reports;

use App\Models\Admin;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Wallet\WalletRowMoney;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * What the platform added to its customers' top-ups, as the ledger recorded it: `wallet_transactions.admin_bonus`.
 *
 * A bonus is the platform's expense and belongs to no order and to no shop. The ledger does not keep which rule gave it, so the report does not say.
 */
final readonly class WalletBonusReport
{
    private const EVERY_PERIOD = ['this_year', 'this_month', 'this_week', 'today', 'custom_date'];

    private const WALLET_ROWS = 'wallet_transactions';

    public function __construct(private StorefrontMarketRows $marketRows, private StaffCountryScope $staff)
    {
    }

    /** @return array<string, string> each period and what it is called */
    public static function periods(): array
    {
        return [
            'this_year' => translate('this_year'),
            'this_month' => translate('this_month'),
            'this_week' => translate('this_week'),
            'today' => translate('today'),
            'custom_date' => translate('custom_date'),
        ];
    }

    /**
     * What was asked for, with everything that cannot be read left out: a half-typed day or a list in place of a word is no filter.
     *
     * @return array{search: ?string, customer: ?int, country: ?string, payment_method: ?string, period: string, from: ?Carbon, to: ?Carbon}
     */
    public function filtersOf(Request $request): array
    {
        $written = static function (string $field) use ($request): ?string {
            $value = $request->query($field);

            return is_string($value) && trim($value) !== '' && $value !== 'all' ? trim($value) : null;
        };
        $day = static fn (string $field): ?Carbon => Carbon::canBeCreatedFromFormat(date: $written($field), format: 'Y-m-d')
            ? Carbon::createFromFormat('Y-m-d', $written($field))
            : null;
        $period = $written('date_type');
        $country = StorefrontCountry::of((string) $written('country'));

        return [
            'search' => $written('search'),
            'customer' => ctype_digit((string) $written('customer_id')) ? (int) $written('customer_id') : null,
            'country' => $country === '' ? null : $country,
            'payment_method' => $written('payment_method'),
            'period' => in_array($period, self::EVERY_PERIOD, true) ? $period : self::EVERY_PERIOD[0],
            'from' => $day('from'),
            'to' => $day('to'),
        ];
    }

    /** @return Collection<int, User> everybody who was ever given one, of the countries whoever asks may read */
    public function customers(): Collection
    {
        return User::query()
            ->whereIn('id', WalletTransaction::query()->where('admin_bonus', '>', 0)->distinct()->pluck('user_id'))
            ->orderBy('f_name')->get(['id', 'f_name', 'l_name']);
    }

    /** @return Collection<int, string> */
    public function paymentMethods(): Collection
    {
        return WalletTransaction::query()->where('admin_bonus', '>', 0)->whereNotNull('payment_method')->distinct()->orderBy('payment_method')->pluck('payment_method');
    }

    /** @return array<string, string> the name of each country by its code; none while there is one storefront */
    public function countriesOf(?Admin $admin): array
    {
        $resolver = StorefrontResolver::fromConfig();
        if (!$resolver->isEnabled()) {
            return [];
        }
        $served = array_filter($resolver->countriesServed(), $resolver->servesStorefront(...));
        $held = $this->staff->countriesOf(admin: $admin);
        $offered = $held === null ? $served : array_intersect($served, $held);

        return array_combine($offered, array_map(StorefrontChoice::nameOf(...), $offered));
    }

    /**
     * @param array{search: ?string, customer: ?int, country: ?string, payment_method: ?string, period: string, from: ?Carbon, to: ?Carbon} $filters
     *
     * @return Builder<WalletTransaction>
     */
    public function bonuses(array $filters): Builder
    {
        $query = WalletTransaction::query()
            ->where('admin_bonus', '>', 0)
            ->when($filters['customer'], static fn (Builder $query, int $customer): Builder => $query->where('user_id', $customer))
            ->when($filters['payment_method'], static fn (Builder $query, string $method): Builder => $query->where('payment_method', $method))
            ->when($filters['search'], fn (Builder $query, string $typed): Builder => $this->whereFound(query: $query, typed: $typed));

        if ($filters['country'] !== null) {
            $this->marketRows->narrow(query: $query, table: self::WALLET_ROWS, country: $filters['country']);
        }

        return $this->withinThePeriod(query: $query, filters: $filters);
    }

    /**
     * One total per currency, added up by the database: a period can hold every top-up of a year.
     *
     * @param Builder<WalletTransaction> $bonuses
     *
     * @return list<array{currency_code: ?string, currency_rate: ?int, bonus: float, count: int}>
     */
    public function totalsPerCurrency(Builder $bonuses): array
    {
        $rows = $bonuses->clone()->reorder()
            ->selectRaw('storefront_country, currency_code, sum(admin_bonus) as bonus, count(*) as movements')
            ->groupBy('storefront_country', 'currency_code')
            ->toBase()->get()
            ->map(static fn (object $sum): array => [
                ...WalletRowMoney::ofTheBalance($sum), 'bonus' => (float) $sum->bonus, 'movements' => (int) $sum->movements,
            ]);

        return array_map(static fn (array $group): array => [
            'currency_code' => $group['currency_code'],
            'currency_rate' => $group['currency_rate'],
            'bonus' => array_sum(array_column($group['rows'], 'bonus')),
            'count' => array_sum(array_column($group['rows'], 'movements')),
        ], RowsByCurrency::groupsOf(rows: $rows));
    }

    /**
     * @param Builder<WalletTransaction> $query
     *
     * @return Builder<WalletTransaction>
     */
    private function whereFound(Builder $query, string $typed): Builder
    {
        return $query->where(static fn (Builder $found): Builder => $found
            ->where('transaction_id', 'like', "%{$typed}%")
            ->orWhereHas('user', static fn (Builder $customer): Builder => $customer->where(static fn (Builder $named): Builder => $named
                ->whereRaw("CONCAT(f_name, ' ', l_name) like ?", ["%{$typed}%"])
                ->orWhere('email', 'like', "%{$typed}%")
                ->orWhere('phone', 'like', "%{$typed}%"))));
    }

    /**
     * @param Builder<WalletTransaction> $query
     * @param array{period: string, from: ?Carbon, to: ?Carbon} $filters
     *
     * @return Builder<WalletTransaction>
     */
    private function withinThePeriod(Builder $query, array $filters): Builder
    {
        [$from, $to] = match ($filters['period']) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            'this_week' => [now()->startOfWeek(), now()->endOfWeek()],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            'custom_date' => [$filters['from']?->copy()->startOfDay(), $filters['to']?->copy()->endOfDay()],
            default => [now()->startOfYear(), now()->endOfYear()],
        };

        return $query
            ->when($from, static fn (Builder $query, Carbon $first): Builder => $query->where('created_at', '>=', $first))
            ->when($to, static fn (Builder $query, Carbon $last): Builder => $query->where('created_at', '<=', $last));
    }
}
