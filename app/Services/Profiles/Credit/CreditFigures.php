<?php

namespace App\Services\Profiles\Credit;

use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Services\Fulfillment\OrderEligibility;
use App\Services\Profiles\ProfileSettings;
use App\Services\Reports\RowsByCurrency;
use App\Services\Staff\StaffOrderVisibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the links and coupons of a person brought, counted from the orders themselves each time it is asked, so an order that is cancelled or given back is gone from it.
 * A sale is what was paid for the goods: without delivery and tax, after discounts and the coupon. Currencies are never added together.
 */
class CreditFigures
{
    /** The periods that are offered, in days. An opening is kept a little longer than the longest. */
    public const PERIODS = [30, 90, 365];

    /** What a request to give a product back says once its money went back. */
    private const REFUNDED = 'refunded';

    public function __construct(private readonly ProfileSettings $settings)
    {
    }

    /**
     * Every figure, for the administration.
     *
     * @param list<string>|null $countries those of an employee who works with some countries only; null for all
     * @return array{
     *     since: Carbon|null, orders: int, lost: int, by: array{link: int, code: int}, openings: int|null, sales: list<array{currency_code: ?string, currency_rate: mixed, orders: int, amount: float}>,
     *     links: array<int, array{openings: int|null, orders: int}>, coupons: array<int, int>
     * } `since` is null for a person who shares nothing yet, and an opening is null where nobody counts them
     */
    public function of(PublicProfile $profile, int $days, ?array $countries = null): array
    {
        $since = $this->since($profile, $days);
        $rows = $since === null ? collect() : $this->orders($profile, $since, $countries)->get();
        $stand = $rows->reject($this->isLost(...));
        $links = $profile->links()->get();
        $openings = $since === null ? collect() : $this->openings($links, $since);

        return [
            'since' => $since,
            'orders' => $stand->count(),
            'lost' => $rows->count() - $stand->count(),
            'by' => ['link' => $stand->where('basis', OrderCredit::BY_LINK)->count(), 'code' => $stand->where('basis', OrderCredit::BY_CODE)->count()],
            'openings' => $openings?->sum(),
            'sales' => $stand->isEmpty() ? [] : array_map(static fn (array $group): array => [
                'currency_code' => $group['currency_code'], 'currency_rate' => $group['currency_rate'], 'orders' => count($group['rows']), 'amount' => array_sum(array_map(self::sale(...), $group['rows'])),
            ], RowsByCurrency::groupsOf($stand)),
            'links' => $links->mapWithKeys(static fn (ProfileLink $link): array => [$link->id => ['openings' => $openings === null ? null : (int) $openings->get($link->campaign_id, 0), 'orders' => $stand->where('link_id', $link->id)->count()]])->all(),
            'coupons' => $stand->whereNotNull('coupon_id')->countBy('coupon_id')->all(),
        ];
    }

    /**
     * The same for the person: only what they may read, and nothing that so few people did that somebody could be told by it. `few` stands for such a figure and `kept` for one that would tell it.
     *
     * @return array<string, mixed>
     */
    public function shownTo(PublicProfile $profile, int $days): array
    {
        $all = $this->of($profile, $days);
        $least = $this->least();
        $shown = static fn (?int $figure): int|string|null => $figure === null || $figure >= $least ? $figure : 'few';
        $parts = array_map(static fn (array $link): int => $link['orders'], $all['links']);
        $byWhat = $this->parts($parts + array_combine(array_map(static fn (int $id): string => "coupon-$id", array_keys($all['coupons'])), $all['coupons']), $all['orders'], $least);
        $opened = $all['openings'] === null ? [] : $this->parts(array_map(static fn (array $link): int => $link['openings'], $all['links']), $all['openings'], $least);

        return [
            'since' => $all['since'],
            'least' => $least,
            'orders' => $shown($all['orders']),
            'openings' => $shown($all['openings']),
            'sales' => array_values(array_map(static fn (array $sale): array => array_diff_key($sale, ['orders' => 0]), array_filter($all['sales'], static fn (array $sale): bool => $sale['orders'] >= $least))),
            'links' => array_combine(array_keys($all['links']), array_map(static fn (int $id): array => ['openings' => $opened[$id] ?? null, 'orders' => $byWhat[$id]], array_keys($all['links']))),
            'coupons' => array_combine(array_keys($all['coupons']), array_map(static fn (int $id): int|string => $byWhat["coupon-$id"], array_keys($all['coupons']))),
        ];
    }

    /**
     * The parts of one figure. A single small part could be told by taking the others from the whole, so then the next smallest is `kept` back with it.
     *
     * @param array<int|string, int> $parts
     * @return array<int|string, int|string>
     */
    private function parts(array $parts, int $whole, int $least): array
    {
        $shown = array_filter($parts, static fn (int $part): bool => $part >= $least);
        asort($shown);
        while ($shown !== [] && ($rest = $whole - array_sum($shown)) > 0 && $rest < $least) {
            unset($shown[array_key_first($shown)]);
        }

        return array_map(static fn (int|string $key): int|string => $shown[$key] ?? ($parts[$key] < $least ? 'few' : 'kept'), array_combine(array_keys($parts), array_keys($parts)));
    }

    public function least(): int
    {
        return $this->settings->get('links.least');
    }

    public static function period(string $asked): int
    {
        return in_array((int) $asked, self::PERIODS, true) ? (int) $asked : self::PERIODS[0];
    }

    /**
     * @param list<string>|null $countries
     * @return iterable<object> every credited order of the time, each with `sale` and `is_lost`
     */
    public function each(PublicProfile $profile, int $days, ?array $countries = null): iterable
    {
        $since = $this->since($profile, $days);
        foreach ($since === null ? [] : $this->orders($profile, $since, $countries)->orderBy('credit.id')->cursor() as $row) {
            yield $this->told($row);
        }
    }

    /**
     * @param list<string>|null $countries
     * @return Collection<int, object> the newest of them
     */
    public function last(PublicProfile $profile, int $days, int $most, ?array $countries = null): Collection
    {
        $since = $this->since($profile, $days);

        return $since === null ? collect() : $this->orders($profile, $since, $countries)->orderByDesc('credit.id')->limit($most)->get()->map($this->told(...));
    }

    /**
     * Everybody's credited orders since a day, by person, each as `each` tells it and with whose it was.
     *
     * @param list<string>|null $countries
     * @return Collection<int, Collection<int, object>>
     */
    public function ofEverybody(Carbon $since, ?array $countries = null): Collection
    {
        return $this->orders(null, $since, $countries)->addSelect(['credit.profile_id', 'orders.customer_id', 'orders.is_guest'])->orderBy('credit.id')->get()->map($this->told(...))->groupBy('profile_id');
    }

    /** @return Collection<int, int> customer => the first order that stands of all they ever made here, of those who made a credited one since that day */
    public function firstOrdersOf(Carbon $since): Collection
    {
        return DB::table('orders')->where('is_guest', 0)->whereNotIn('order_status', OrderEligibility::CLOSED_STATUSES)->whereIn('customer_id', static fn (Builder $theirs) => $theirs->select('orders.customer_id')->from('profile_order_credits as credit')
            ->join('orders', 'orders.id', '=', 'credit.order_id')->where('orders.is_guest', 0)->where('credit.created_at', '>=', $since))
            ->groupBy('customer_id')->selectRaw('customer_id, min(id) as first')->pluck('first', 'customer_id');
    }

    /** @return Collection<int, int>|null person => openings of all their links since a day */
    public function openingsOfEverybody(Carbon $since): ?Collection
    {
        $links = ProfileLink::query()->get(['id', 'profile_id', 'campaign_id']);
        $openings = $this->openings($links, $since);

        return $openings === null ? null : $links->groupBy('profile_id')->map(static fn (Collection $theirs): int => $theirs->sum(static fn (ProfileLink $link): int => $openings->get($link->campaign_id, 0)));
    }

    /**
     * Different visitors who opened some links since a day, so that one who opens a link a hundred times is one.
     *
     * @param Collection<int, ProfileLink> $links
     * @return Collection<int, int> what stands in that column of the link => visitors
     */
    public function visitorsOf(Collection $links, Carbon $since, string $column): Collection
    {
        $clicks = $this->clicks($links, $since)?->select(['campaign_id', 'visitor_id'])->distinct()->get()->groupBy('campaign_id') ?? collect();

        return $links->groupBy($column)->map(static fn (Collection $theirs): int => $theirs->flatMap(static fn (ProfileLink $link): Collection => $clicks->get($link->campaign_id, collect())->pluck('visitor_id'))->unique()->count());
    }

    private function told(object $row): object
    {
        return (object) ((array) $row + ['sale' => self::sale($row), 'is_lost' => $this->isLost($row)]);
    }

    /** From when it counts: the day the first link or coupon was given to them, or the first day of the period. */
    private function since(PublicProfile $profile, int $days): ?Carbon
    {
        $first = array_filter([$profile->links()->min('created_at'), $profile->coupons()->min('created_at'), DB::table('profile_order_credits')->where('profile_id', $profile->id)->min('created_at')]);

        return $first === [] ? null : Carbon::parse(min($first))->max(now()->subDays($days)->startOfDay());
    }

    /** @param list<string>|null $countries */
    private function orders(?PublicProfile $profile, Carbon $since, ?array $countries = null): Builder
    {
        $credited = static fn (Builder $rows): Builder => $rows->select('order_id')->from('profile_order_credits')->when($profile !== null, static fn (Builder $some) => $some->where('profile_id', $profile->id))->where('created_at', '>=', $since);
        $goods = 'line.price * line.qty - line.discount' . (Schema::hasColumn('order_details', 'included_tax') ? ' - coalesce(line.included_tax, 0)' : '');
        $lines = DB::table('order_details as line')
            ->leftJoinSub(DB::table('refund_requests')->where('status', self::REFUNDED)->whereIn('order_id', $credited)->select('order_details_id')->distinct(), 'back', 'back.order_details_id', '=', 'line.id')
            ->whereIn('line.order_id', $credited)->groupBy('line.order_id')->select('line.order_id')
            ->selectRaw("sum($goods) as sold")->selectRaw("sum(case when back.order_details_id is null then $goods else 0 end) as kept")->selectRaw('sum(case when back.order_details_id is null then 1 else 0 end) as lines_kept')->selectRaw('count(back.order_details_id) as lines_back');

        $orders = DB::table('profile_order_credits as credit')->join('orders', 'orders.id', '=', 'credit.order_id')->leftJoinSub($lines, 'goods', 'goods.order_id', '=', 'credit.order_id')
            ->when($profile !== null, static fn (Builder $some) => $some->where('credit.profile_id', $profile->id))->where('credit.created_at', '>=', $since)
            ->select(['credit.order_id', 'credit.basis', 'credit.link_id', 'credit.coupon_id', 'credit.created_at', 'orders.order_status', 'orders.coupon_code', 'orders.currency_code', 'orders.currency_rate', 'orders.discount_amount', 'orders.discount_type', 'goods.sold', 'goods.kept', 'goods.lines_kept', 'goods.lines_back'])
            ->selectSub(DB::table('coupons')->select('coupon_type')->whereColumn('coupons.code', 'orders.coupon_code')->limit(1), 'coupon_type');
        $countries === null || StaffOrderVisibility::constrainOrders($orders, 'credit.order_id', $countries);

        return $orders;
    }

    /** Cancelled, not delivered, or every product of it given back. */
    private function isLost(object $row): bool
    {
        return in_array($row->order_status, OrderEligibility::CLOSED_STATUSES, true) || (int) $row->lines_kept === 0;
    }

    /** The coupon came off the whole order, so a product that was given back takes its part of it along. */
    private static function sale(object $row): float
    {
        $sold = (float) $row->sold;
        $coupon = $row->discount_type === 'coupon_discount' && $row->coupon_type !== 'free_delivery' ? (float) $row->discount_amount : 0.0;

        return $sold <= 0 ? 0.0 : (float) $row->kept * max(0.0, 1 - $coupon / $sold);
    }

    /** @return Collection<int, int>|null campaign => openings by people who said they may be counted */
    private function openings(Collection $links, Carbon $since): ?Collection
    {
        return $this->clicks($links, $since)?->groupBy('campaign_id')->select('campaign_id')->selectRaw('count(*) as openings')->pluck('openings', 'campaign_id')->map(static fn (mixed $many): int => (int) $many);
    }

    private function clicks(Collection $links, Carbon $since): ?Builder
    {
        $visits = DB::connection(config('analytics.connection'));

        return !$visits->getSchemaBuilder()->hasTable('analytics_campaign_clicks') ? null : $visits->table('analytics_campaign_clicks')
            ->whereIn('campaign_id', $links->pluck('campaign_id'))->where('is_bot', false)->where('clicked_at', '>=', $since);
    }
}
