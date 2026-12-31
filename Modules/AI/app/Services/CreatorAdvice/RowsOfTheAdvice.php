<?php

namespace Modules\AI\app\Services\CreatorAdvice;

use App\Models\Profile\PublicProfile;
use App\Services\Fulfillment\OrderEligibility;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The rows the advice is counted from. An order that was cancelled, or a product that was given back, is in none of them but where it is counted as such. */
class RowsOfTheAdvice
{
    /** What is read is cut here, so one page never reads a whole year of a busy shop. */
    private const MOST = 12;

    /** @return Collection<int, int> product => orders of this person it was bought in, the most first */
    public function boughtThrough(PublicProfile $profile, Carbon $since, int $least): Collection
    {
        return $this->lines()->whereIn('line.order_id', $this->ordersOf($profile, $since))
            ->groupBy('line.product_id')->havingRaw('count(distinct line.order_id) >= ?', [$least])->orderByRaw('count(distinct line.order_id) desc, line.product_id')
            ->limit(self::MOST * 4)->select('line.product_id')->selectRaw('count(distinct line.order_id) as orders')->pluck('orders', 'line.product_id')->map(static fn (mixed $many): int => (int) $many);
    }

    /** @return list<array{one: int, other: int, orders: int}> two products that were bought in one order of this person */
    public function boughtTogether(PublicProfile $profile, Carbon $since, int $least): array
    {
        return $this->lines()->join('order_details as other', static fn ($join) => $join->on('other.order_id', '=', 'line.order_id')->on('other.product_id', '>', 'line.product_id'))
            ->whereIn('line.order_id', $this->ordersOf($profile, $since))->whereNotExists(self::givenBack('other'))
            ->groupBy('line.product_id', 'other.product_id')->havingRaw('count(distinct line.order_id) >= ?', [$least])->orderByRaw('count(distinct line.order_id) desc, line.product_id')
            ->limit(self::MOST)->select(['line.product_id as one', 'other.product_id as other'])->selectRaw('count(distinct line.order_id) as orders')
            ->get()->map(static fn (object $pair): array => ['one' => (int) $pair->one, 'other' => (int) $pair->other, 'orders' => (int) $pair->orders])->all();
    }

    /** @return Collection<int, int> product => how many of the customers this person brought bought it in another order */
    public function boughtBesides(PublicProfile $profile, Carbon $since, int $least): Collection
    {
        return $this->lines()->whereIn('orders.customer_id', $this->customersOf($profile, $since))->where('orders.is_guest', 0)->where('orders.created_at', '>=', $since)
            ->whereNotIn('line.order_id', $this->ordersOf($profile, $since))
            ->groupBy('line.product_id')->havingRaw('count(distinct orders.customer_id) >= ?', [$least])->orderByRaw('count(distinct orders.customer_id) desc, line.product_id')
            ->limit(self::MOST * 4)->select('line.product_id')->selectRaw('count(distinct orders.customer_id) as customers')->pluck('customers', 'line.product_id')->map(static fn (mixed $many): int => (int) $many);
    }

    /** @return array{all: int, lost: int, most_of_one: int} orders of the time, those that fell through, and the most that one customer placed */
    public function placed(PublicProfile $profile, Carbon $from, Carbon $until): array
    {
        $orders = DB::table('profile_order_credits as credit')->join('orders', 'orders.id', '=', 'credit.order_id')
            ->where('credit.profile_id', $profile->id)->where('credit.created_at', '>=', $from)->where('credit.created_at', '<', $until);
        $all = (clone $orders)->selectRaw('count(*) as placed')->selectRaw('sum(case when orders.order_status in (' . self::marks(OrderEligibility::CLOSED_STATUSES) . ') then 1 else 0 end) as lost', OrderEligibility::CLOSED_STATUSES)->first();

        return [
            'all' => (int) $all->placed,
            'lost' => (int) $all->lost,
            'most_of_one' => (int) (clone $orders)->where('orders.is_guest', 0)->groupBy('orders.customer_id')->selectRaw('count(*) as placed')->orderByRaw('count(*) desc')->value('placed'),
        ];
    }

    /** @return array{all: int, on_one_day: int} openings of the links of this person */
    public function openings(PublicProfile $profile, Carbon $since): array
    {
        $visits = DB::connection(config('analytics.connection'));
        if (!$visits->getSchemaBuilder()->hasTable('analytics_campaign_clicks')) {
            return ['all' => 0, 'on_one_day' => 0];
        }
        $days = $visits->table('analytics_campaign_clicks')->whereIn('campaign_id', $profile->links()->pluck('campaign_id'))->where('is_bot', false)->where('clicked_at', '>=', $since)
            ->groupByRaw('date(clicked_at)')->selectRaw('count(*) as openings')->pluck('openings');

        return ['all' => (int) $days->sum(), 'on_one_day' => (int) $days->max()];
    }

    /** @return Collection<int, int> another person => how many customers ordered through both */
    public function customersSharedWith(PublicProfile $profile, Carbon $since, int $least): Collection
    {
        return $this->customersWho($since)->where('credit.profile_id', '!=', $profile->id)->whereIn('orders.customer_id', $this->customersOf($profile, $since))
            ->groupBy('credit.profile_id')->havingRaw('count(distinct orders.customer_id) >= ?', [$least])->orderByRaw('count(distinct orders.customer_id) desc')
            ->limit(self::MOST)->select('credit.profile_id')->selectRaw('count(distinct orders.customer_id) as customers')->pluck('customers', 'credit.profile_id')->map(static fn (mixed $many): int => (int) $many);
    }

    /** @return Collection<int, int> another person => how many products stand on both pages, which everybody can see */
    public function productsSharedWith(PublicProfile $profile, int $least): Collection
    {
        $shown = static fn (): Builder => DB::table('profile_collection_products as line')->join('profile_collections as list', 'list.id', '=', 'line.collection_id')->where('list.is_shown', true);

        return $shown()->where('list.profile_id', '!=', $profile->id)->whereIn('line.product_id', $shown()->where('list.profile_id', $profile->id)->select('line.product_id'))
            ->groupBy('list.profile_id')->havingRaw('count(distinct line.product_id) >= ?', [$least])->orderByRaw('count(distinct line.product_id) desc')
            ->limit(self::MOST)->select('list.profile_id')->selectRaw('count(distinct line.product_id) as goods')->pluck('goods', 'list.profile_id')->map(static fn (mixed $many): int => (int) $many);
    }

    /** Lines that were sold and stayed sold. */
    private function lines(): Builder
    {
        return DB::table('order_details as line')->join('orders', 'orders.id', '=', 'line.order_id')->whereNotIn('orders.order_status', OrderEligibility::CLOSED_STATUSES)
            ->whereNotExists(self::givenBack('line'));
    }

    private static function givenBack(string $line): Closure
    {
        return static fn (Builder $back): Builder => $back->selectRaw('1')->from('refund_requests')->whereColumn('refund_requests.order_details_id', "$line.id")->where('refund_requests.status', 'refunded');
    }

    private function ordersOf(PublicProfile $profile, Carbon $since): Builder
    {
        return DB::table('profile_order_credits')->where('profile_id', $profile->id)->where('created_at', '>=', $since)->select('order_id');
    }

    private function customersOf(PublicProfile $profile, Carbon $since): Builder
    {
        return $this->customersWho($since)->where('credit.profile_id', $profile->id)->select('orders.customer_id');
    }

    private function customersWho(Carbon $since): Builder
    {
        return DB::table('profile_order_credits as credit')->join('orders', 'orders.id', '=', 'credit.order_id')
            ->where('credit.created_at', '>=', $since)->where('orders.is_guest', 0)->whereNotIn('orders.order_status', OrderEligibility::CLOSED_STATUSES);
    }

    /** @param list<string> $values */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
