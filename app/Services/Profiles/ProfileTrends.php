<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileFollower;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Models\ShopFollower;
use App\Services\Profiles\Credit\CreditFigures;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Who and which list is asked for most, out of what was counted: the orders somebody brought, or the visitors who opened their links, in the last days, and the
 * customers who follow. Whoever does not reach the number the shop named is in none of it, so where little happened there is little or nothing to show.
 */
class ProfileTrends
{
    /** The orders a list of people or a section of a page may stand in by these figures. */
    public const TRENDING = 'trending_now';
    public const FOLLOWED = 'most_followed';

    public const ORDERS = [self::TRENDING, self::FOLLOWED];

    public const BY_ORDERS = 'orders';
    public const BY_OPENINGS = 'openings';

    private const MOST = 200;

    private const KEPT_FOR = 1800;

    public function __construct(private readonly ProfileSettings $settings, private readonly CreditFigures $figures, private readonly ProfileFollowing $following)
    {
    }

    /**
     * @param string $order one of ORDERS
     * @return list<int> the people, most first; nobody while the shop has it off
     */
    public function people(string $order): array
    {
        if (!$this->settings->get('trending.on')) {
            return [];
        }

        return $order === self::FOLLOWED ? $this->kept('followed', $this->mostFollowed(...)) : $this->kept('people', fn (): Collection => $this->asked('profile_id'));
    }

    /** @return list<int> the lists of products whose own links brought most */
    public function lists(): array
    {
        return $this->settings->get('trending.on') ? $this->kept('lists', fn (): Collection => $this->asked('list')) : [];
    }

    /** Those in front in their order, and everybody else after them as they stood. */
    public static function first(Builder $query, array $ids): Builder
    {
        return $ids === [] ? $query : $query->orderByRaw('case ' . $query->getModel()->getQualifiedKeyName() . str_repeat(' when ? then ?', count($ids)) . ' else ? end', [
            ...array_merge(...array_map(static fn (int $id, int $at): array => [$id, $at], $ids, array_keys($ids))), count($ids),
        ]);
    }

    /** @return Collection<int, int> whose or which list => how much */
    private function asked(string $of): Collection
    {
        if (!$this->settings->get('links.on')) {
            return collect();
        }
        $since = now()->subDays($this->settings->get('trending.days'))->startOfDay();
        $links = ProfileLink::query()->get(['id', 'profile_id', 'campaign_id', 'opens', 'opens_id'])->keyBy('id');
        $list = static fn (?ProfileLink $link): ?int => $link?->opens === ProfileLink::LIST ? $link->opens_id : null;
        if ($this->settings->get('trending.by') === self::BY_OPENINGS) {
            return $this->figures->visitorsOf($links->when($of === 'list', static fn (Collection $some): Collection => $some->where('opens', ProfileLink::LIST)), $since, $of === 'list' ? 'opens_id' : $of);
        }

        return $this->figures->ofEverybody($since)->flatten(1)->reject(static fn (object $row): bool => $row->is_lost)
            ->groupBy(static fn (object $row): int => (int) ($of === 'list' ? $list($links->get($row->link_id)) : $row->profile_id))->forget(0)->map->count();
    }

    /** @return Collection<int, int> */
    private function mostFollowed(): Collection
    {
        $least = $this->settings->get('trending.least');
        $shops = ShopFollower::query()->selectRaw('shop_id, count(distinct user_id) as people')->groupBy('shop_id')->havingRaw('count(distinct user_id) >= ?', [$least])->pluck('people', 'shop_id');
        $people = $this->following->isOn()
            ? ProfileFollower::query()->selectRaw('profile_id, count(*) as people')->groupBy('profile_id')->havingRaw('count(*) >= ?', [$least])->pluck('people', 'profile_id')
            : collect();

        return PublicProfile::query()->whereIn('shop_id', $shops->keys())->pluck('shop_id', 'id')->map(static fn (int $shop): int => (int) $shops->get($shop))->union($people);
    }

    /**
     * @param Closure(): Collection<int, int> $count
     * @return list<int>
     */
    private function kept(string $what, Closure $count): array
    {
        $says = array_map($this->settings->get(...), ['links.on', 'following.on', 'trending.days', 'trending.least', 'trending.by']);

        return Cache::remember("profile_trends:$what:" . md5(json_encode($says)), self::KEPT_FOR, fn (): array => $count()
            ->map(static fn (mixed $much): int => (int) $much)->filter(fn (int $much): bool => $much >= $this->settings->get('trending.least'))
            ->sortKeys()->sortDesc()->keys()->map(static fn (mixed $id): int => (int) $id)->take(self::MOST)->values()->all());
    }
}
