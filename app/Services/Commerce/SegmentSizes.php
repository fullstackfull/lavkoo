<?php

namespace App\Services\Commerce;

use App\Models\Admin;
use App\Models\CustomerSegment;
use App\Models\User;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How many customers stand in each group at this moment, asked of the database in one question for the head of their page.
 *
 * It answers the way {@see SegmentRules::holds()} does for one customer: a rule that reads something a customer does not have (the days since an
 * order never placed) does not hold, a day counts once it is whole, and a group without a rule holds nobody.
 */
final class SegmentSizes
{
    /** The permission of the screens that show the customers themselves. */
    private const PERMISSION_OF_THE_CUSTOMER_SCREENS = 'people';

    public function __construct(private readonly StaffModuleAccess $access, private readonly StaffCountryScope $scope)
    {
    }

    /** Whether this employee may read how many customers the whole shop has: whoever sees every one of them on the customer screens. */
    public function mayBeReadBy(?Admin $employee): bool
    {
        return $employee !== null
            && $this->access->somewhere(admin: $employee, permissions: [self::PERMISSION_OF_THE_CUSTOMER_SCREENS])
            && $this->scope->countriesOf(admin: $employee) === null;
    }

    /**
     * @param Collection<int, CustomerSegment> $segments
     * @return array{all: int, of: array<int, int>} the customers of the shop, and those of each group by its id
     */
    public function of(Collection $segments): array
    {
        $orders = DB::table('orders')->where('is_guest', 0)->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as orders_count, MAX(created_at) as last_order_at, COALESCE(SUM(order_amount), 0) as total_spent');
        $count = static fn (?CustomerSegment $segment): int => (int) DB::table('users')
            ->when($segment?->ruleRows(), static function (Builder $customers, array $rules) use ($orders): void {
                $customers->leftJoinSub($orders, 'bought', 'bought.customer_id', '=', 'users.id');
                array_walk($rules, static fn (array $rule) => self::narrow(customers: $customers, rule: $rule));
            })
            ->count('users.id');

        return [
            'all' => $count(null),
            'of' => $segments->mapWithKeys(static fn (CustomerSegment $segment): array => [$segment->id => $segment->ruleRows() === [] ? 0 : $count($segment)])->all(),
        ];
    }

    /** @param array<string, mixed> $rule */
    private static function narrow(Builder $customers, array $rule): void
    {
        $value = $rule['value'] ?? null;
        [$least, $most] = is_array($value) ? [(float) ($value[0] ?? 0), (float) ($value[1] ?? 0)] : [(float) $value, (float) $value];
        $operator = $rule['operator'] ?? '';

        match ($rule['field'] ?? '') {
            'orders_count' => self::narrowByNumber($customers, 'COALESCE(bought.orders_count, 0)', $operator, $least, $most),
            'total_spent' => self::narrowByNumber($customers, 'COALESCE(bought.total_spent, 0)', $operator, $least, $most),
            'days_since_last_order' => self::narrowByDays($customers, 'bought.last_order_at', $operator, $least, $most),
            'days_since_registration' => self::narrowByDays($customers, 'users.created_at', $operator, $least, $most),
            default => $customers->whereRaw('1 = 0'),
        };
    }

    /** A bound number arrives as text; the sum makes it a number again wherever a database would compare it as text. */
    private static function narrowByNumber(Builder $customers, string $number, string $operator, float $least, float $most): void
    {
        match ($operator) {
            'equals' => $customers->whereRaw("$number = ? + 0", [$least]),
            'not_equals' => $customers->whereRaw("$number <> ? + 0", [$least]),
            'greater_than' => $customers->whereRaw("$number > ? + 0", [$least]),
            'greater_than_or_equal' => $customers->whereRaw("$number >= ? + 0", [$least]),
            'less_than' => $customers->whereRaw("$number < ? + 0", [$least]),
            'less_than_or_equal' => $customers->whereRaw("$number <= ? + 0", [$least]),
            'between' => $customers->whereRaw("$number >= ? + 0 and $number <= ? + 0 + 0", [$least, $most]),
            default => $customers->whereRaw('1 = 0'),
        };
    }

    /** Whole days since a moment, asked as "not later than": n days have passed once the moment is n times 24 hours old. */
    private static function narrowByDays(Builder $customers, string $moment, string $operator, float $least, float $most): void
    {
        $passed = static fn (int $days): string => now()->subDays($days)->format('Y-m-d H:i:s');
        $atLeast = static fn (int $days) => $customers->where($moment, '<=', $passed($days));
        $fewerThan = static fn (int $days) => $customers->where($moment, '>', $passed($days));
        $isWhole = floor($least) === $least;
        $customers->whereNotNull($moment);

        match ($operator) {
            'equals' => $isWhole ? [$atLeast((int) $least), $fewerThan((int) $least + 1)] : $customers->whereRaw('1 = 0'),
            'not_equals' => !$isWhole ?: $customers->where(static fn (Builder $either): Builder => $either
                ->where($moment, '>', $passed((int) $least))->orWhere($moment, '<=', $passed((int) $least + 1))),
            'greater_than' => $atLeast((int) floor($least) + 1),
            'greater_than_or_equal' => $atLeast((int) ceil($least)),
            'less_than' => $fewerThan((int) ceil($least)),
            'less_than_or_equal' => $fewerThan((int) floor($least) + 1),
            'between' => [$atLeast((int) ceil($least)), $fewerThan((int) floor($most) + 1)],
            default => $customers->whereRaw('1 = 0'),
        };
    }
}
