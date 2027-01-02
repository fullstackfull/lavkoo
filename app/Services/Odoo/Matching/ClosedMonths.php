<?php

namespace App\Services\Odoo\Matching;

use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingClosingItem;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingStep;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\OdooScope;
use Carbon\CarbonImmutable;
use HashContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** What was frozen, whether it is still what was frozen, and the first day anything may be booked on. */
class ClosedMonths
{
    /** One word for the whole of a frozen result: another figure in any of it is another word. */
    public function digestOf(MatchingClosing $closing): string
    {
        $digest = hash_init('sha256');
        hash_update($digest, json_encode([$closing->odoo_scope_id, $closing->period_from->toDateString(), $closing->period_until->toDateString(), $closing->version], JSON_THROW_ON_ERROR));
        $this->canonical($digest, ['totals' => $closing->totals, 'blockers' => $closing->blockers, 'bridge' => $closing->bridge, 'books' => $closing->books]);
        $items = MatchingClosingItem::query()->where('odoo_matching_closing_id', $closing->id)->toBase()
            ->select(['id', 'event_key', 'mark', 'state', 'reason', 'case_state', 'currency', 'amount', 'other_amount', 'difference', 'company_difference']);
        foreach ($items->lazyById(500) as $item) {
            hash_update($digest, implode('|', [$item->event_key, $item->mark, $item->state, $item->reason, $item->case_state, $item->currency, ...array_map($this->exact(...), [$item->amount, $item->other_amount, $item->difference, $item->company_difference])]));
        }

        return hash_final($digest);
    }

    public function isUntouched(MatchingClosing $closing): bool
    {
        return hash_equals($closing->digest, $this->digestOf($closing));
    }

    /** Whether an event of the month came, changed or went since it was frozen: what is approved is the month as it stands, not as it stood. What is not final yet is no reason. */
    public function hasMovedSince(MatchingClosing $closing): bool
    {
        $frozen = MatchingClosingItem::query()->where('odoo_matching_closing_id', $closing->id);
        $standing = MatchingItem::query()->withoutGlobalScopes()->where('odoo_scope_id', $closing->odoo_scope_id)
            ->whereDate('happened_on', '>=', $closing->period_from->toDateString())->whereDate('happened_on', '<=', $closing->period_until->toDateString());
        $isTheSame = static fn (Builder $query): Builder => $query->whereColumn('odoo_matching_items.event_key', 'odoo_matching_closing_items.event_key')->whereColumn('odoo_matching_items.mark', 'odoo_matching_closing_items.mark');

        return (clone $standing)->where('is_pending', false)->whereNotExists($isTheSame(clone $frozen))->exists()
            || (clone $frozen)->where('is_pending', false)->whereNotExists($isTheSame(clone $standing))->exists();
    }

    /** The later of the day itself and the day after every month that is approved here or locked in the books, as far as was read. */
    public function firstOpenDay(OdooScope $scope, string $day): string
    {
        $approved = MatchingClosing::query()->withoutGlobalScopes()->where(['odoo_scope_id' => $scope->id, 'state' => MatchingClosing::APPROVED])->max('period_until');
        $locks = MatchingClosing::query()->withoutGlobalScopes()->where('odoo_scope_id', $scope->id)->latest('id')->first()?->books['locks'] ?? [];
        $closedUntil = array_filter([$approved === null ? null : substr((string) $approved, 0, 10), ...array_values($locks)]);
        $first = $closedUntil === [] ? $day : CarbonImmutable::parse(max($closedUntil))->addDay()->toDateString();

        return max($day, $first);
    }

    /** @return LengthAwarePaginator<int, MatchingClosing> the last month first, and its last version before the ones it replaced */
    public function lastOf(OdooScope $scope): LengthAwarePaginator
    {
        return MatchingClosing::query()->where('odoo_scope_id', $scope->id)->orderByDesc('period_from')->orderByDesc('version')->paginate(24)->withQueryString();
    }

    public function cameLate(MatchingClosing $closing): int
    {
        return MatchingStep::query()->where(['about' => Trail::CLOSING, 'about_id' => $closing->id, 'what' => 'came_late'])->count();
    }

    /** A database may give the names of a JSON object back in another order. */
    private function canonical(HashContext $digest, mixed $value): void
    {
        if (!is_array($value)) {
            hash_update($digest, var_export($value, true) . ';');

            return;
        }
        array_is_list($value) || ksort($value);
        foreach ($value as $name => $part) {
            hash_update($digest, "$name=");
            $this->canonical($digest, $part);
        }
    }

    private function exact(string|int|float|null $amount): string
    {
        return $amount === null ? '' : Money::of($amount)->toStorage();
    }
}
