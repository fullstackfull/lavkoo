<?php

namespace App\Repositories;

use App\Contracts\Repositories\WholesaleRepositoryInterface;
use App\Models\WholesaleGroup;
use App\Models\WholesaleMember;
use App\Models\WholesaleOrderLine;
use App\Models\WholesalePrice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class WholesaleRepository implements WholesaleRepositoryInterface
{
    private const NO_SALE = ['canceled', 'failed', 'returned'];

    /** Of a line whose units came back, the part that stayed sold. */
    private const PART_THAT_STAYED = '(d.qty - LEAST(d.qty, COALESCE(back.units, 0)))';

    public function __construct(
        private WholesaleGroup $group,
        private WholesaleMember $member,
        private WholesalePrice $price,
        private WholesaleOrderLine $orderLine,
    ) {
    }

    public function groupOf(int $customerId): ?WholesaleGroup
    {
        return $this->group->newQueryWithoutScopes()
            ->where('is_active', true)
            ->whereIn('id', $this->member->newQuery()->select('group_id')->where('user_id', $customerId))
            ->first();
    }

    public function memberOf(int $customerId): ?WholesaleMember
    {
        return $this->member->newQuery()->with(['group' => static fn ($group) => $group->withoutGlobalScopes()])->where('user_id', $customerId)->first();
    }

    public function pricesOf(int $groupId, array $productIds): Collection
    {
        return $this->price->newQueryWithoutScopes()->where('group_id', $groupId)->whereIn('product_id', $productIds)->get()->toBase();
    }

    public function sold(string $from, string $until, ?array $countries, ?int $sellerId = null): Builder
    {
        $cameBack = DB::table('refund_requests')
            ->join('order_details as returned', 'returned.id', '=', 'refund_requests.order_details_id')
            ->where('refund_requests.status', 'refunded')
            ->groupBy('refund_requests.order_details_id')
            ->selectRaw('refund_requests.order_details_id, SUM(COALESCE(refund_requests.quantity, returned.qty)) as units');
        $part = DB::connection()->getDriverName() === 'sqlite' ? str_replace('LEAST(', 'MIN(', self::PART_THAT_STAYED) : self::PART_THAT_STAYED;

        return $this->orderLine->newQuery()
            ->from('wholesale_order_lines as w')
            ->join('order_details as d', 'd.id', '=', 'w.order_details_id')
            ->join('orders as o', 'o.id', '=', 'd.order_id')
            ->leftJoinSub($cameBack, 'back', static fn (JoinClause $join) => $join->on('back.order_details_id', '=', 'd.id'))
            ->whereBetween('o.created_at', [$from, $until])
            ->whereNotIn('o.order_status', self::NO_SALE)
            ->when($countries !== null, static fn (Builder $lines) => $lines->whereIn('o.storefront_country', $countries))
            ->when($sellerId !== null, static fn (Builder $lines) => $lines->where(['o.seller_is' => 'seller', 'o.seller_id' => $sellerId]))
            ->groupBy('w.group_id', 'o.currency_code', 'o.currency_rate')
            ->selectRaw("w.group_id, MAX(w.group_name) as group_name, o.currency_code, o.currency_rate, COUNT(DISTINCT w.order_id) as orders, SUM($part) as units,"
                . " SUM((d.price - 1.0 * d.discount / d.qty) * $part) as paid, SUM(w.public_price * $part) as at_public_prices");
    }
}
