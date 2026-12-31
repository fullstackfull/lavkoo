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
 * How many customers stand in each group at this moment, asked of the database in one question for all the groups of their page.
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
        $ruled = $segments->filter(static fn (CustomerSegment $segment): bool => $segment->ruleRows() !== []);
        $counts = DB::table('users')->selectRaw('COUNT(users.id) as everybody');
        if ($ruled->isNotEmpty()) {
            $counts->leftJoinSub(OrdersThatCount::byCustomer(), 'bought', 'bought.customer_id', '=', 'users.id');
        }
        foreach ($ruled as $segment) {
            self::countThoseOf(segment: $segment, counts: $counts);
        }
        $counted = $counts->first();

        return [
            'all' => (int) $counted->everybody,
            'of' => $segments->mapWithKeys(static fn (CustomerSegment $segment): array => [$segment->id => (int) ($counted->{'in_' . $segment->id} ?? 0)])->all(),
        ];
    }

    /** The customers of one group at this moment, as a query of `users`. A group without a rule holds nobody. */
    public function membersOf(CustomerSegment $segment): Builder
    {
        $customers = DB::table('users')->leftJoinSub(OrdersThatCount::byCustomer(), 'bought', 'bought.customer_id', '=', 'users.id');
        $rules = $segment->ruleRows();
        array_walk($rules, static fn (array $rule) => self::narrow(customers: $customers, rule: $rule));

        return $rules === [] ? $customers->whereRaw('1 = 0') : $customers;
    }

    /** The rules of a group are written as the conditions of a query and counted as one more figure of the one that is asked. */
    private static function countThoseOf(CustomerSegment $segment, Builder $counts): void
    {
        $customers = DB::table('users');
        foreach ($segment->ruleRows() as $rule) {
            self::narrow(customers: $customers, rule: $rule);
        }
        $conditions = substr($customers->getGrammar()->compileWheres($customers), strlen('where '));
        $counts->selectRaw("SUM(CASE WHEN {$conditions} THEN 1 ELSE 0 END) as in_{$segment->id}", $customers->getRawBindings()['where']);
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
