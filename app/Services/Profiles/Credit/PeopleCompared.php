<?php

namespace App\Services\Profiles\Credit;

use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Commission\CommissionFigures;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileSettings;
use App\Services\Reports\RowsByCurrency;
use Illuminate\Support\Collection;

/**
 * Everybody who shares something, one beside the other for the same time. The figures are those of {@see CreditFigures}, so a line of it says what the page of that
 * person says. A customer is new where the first order that stands of all they ever made here is one this person brought in that time, and guests are neither.
 */
class PeopleCompared
{
    /** How few customers are told as a number to nobody. */
    public const FEW = 'few';

    public function __construct(private readonly ProfileSettings $settings, private readonly CreditFigures $figures, private readonly CommissionFigures $commission, private readonly ProfileNames $names)
    {
    }

    public function isOn(): bool
    {
        return $this->settings->get('links.on') && $this->settings->get('compare.on');
    }

    /**
     * @param list<string>|null $countries those of an employee who works with some countries only; null for all
     * @return Collection<int, array{
     *     profile: PublicProfile, name: string, type: string, openings: int|null, orders: int, back: int, new: int|string, again: int|string,
     *     sales: array<string, float>, earned: array<string, float>
     * }> one for each person; sums by currency, each order at its own rate, and `earned` empty unless it was asked for
     */
    public function of(int $days, ?array $countries, bool $withEarnings): Collection
    {
        $since = now()->subDays($days)->startOfDay();
        $openings = $this->figures->openingsOfEverybody($since);
        $rows = $this->figures->ofEverybody($since, $countries);
        $first = $this->figures->firstOrdersOf($since);
        $earned = $withEarnings ? $this->commission->earnedOfOrdersSince($since) : collect();
        $least = $this->figures->least();

        return PublicProfile::query()->with(['type', 'shop', 'translations'])
            ->where(static fn ($either) => $either->whereHas('links')->orWhereHas('coupons')->orWhereIn('id', $rows->keys()))
            ->orderBy('sort')->orderBy('id')->get()
            ->map(function (PublicProfile $profile) use ($rows, $openings, $first, $earned, $least): array {
                $all = $rows->get($profile->id, collect());
                $stand = $all->reject(static fn (object $row): bool => $row->is_lost);
                [$new, $again] = $stand->filter(static fn (object $row): bool => !$row->is_guest && $row->customer_id > 0)->groupBy('customer_id')
                    ->partition(static fn (Collection $orders, int $customer): bool => $orders->contains('order_id', $first->get($customer)))->map->count()->all();

                return [
                    'profile' => $profile,
                    'name' => $profile->displayName() ?: $profile->slug,
                    'type' => $this->names->of($profile->type, 'one'),
                    'openings' => $openings === null ? null : (int) $openings->get($profile->id, 0),
                    'orders' => $stand->count(),
                    'back' => $all->filter(static fn (object $row): bool => $row->lines_back > 0)->count(),
                    'new' => $new >= $least ? $new : self::FEW,
                    'again' => $again >= $least ? $again : self::FEW,
                    'sales' => $stand->isEmpty() ? [] : collect(RowsByCurrency::groupsOf($stand))->groupBy(orderCurrencyCode(...))
                        ->map(static fn (Collection $groups): float => $groups->sum(static fn (array $group): float => orderAmount(order: $group, amount: array_sum(array_column($group['rows'], 'sale')))))->all(),
                    'earned' => $earned->get($profile->id, []),
                ];
            });
    }

    public function least(): int
    {
        return $this->figures->least();
    }

    /**
     * @param 'sales'|'earned' $what
     * @return list<string> the currencies of a column; only one that has a single currency can be put in order
     */
    public static function currencies(Collection $people, string $what): array
    {
        return $people->flatMap(static fn (array $one): array => array_keys($one[$what]))->unique()->sort()->values()->all();
    }
}
