<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileFollower;
use App\Models\Profile\PublicProfile;
use App\Models\ShopFollower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which customer follows whom. A page that points at a shop has the followers of the shop and keeps no second list; a person without a shop has a list
 * of their own. Following somebody sends nothing to anybody.
 */
class ProfileFollowing
{
    public function __construct(private readonly ProfileSettings $settings)
    {
    }

    public function isOn(): bool
    {
        return (bool) $this->settings->get('following.on');
    }

    public function follows(PublicProfile $profile, ?int $customerId): bool
    {
        return $customerId !== null && $this->ofOne($profile, $customerId)->exists();
    }

    /** What the customer wants, and not the other of what is: a second press of the same button changes nothing. */
    public function set(PublicProfile $profile, int $customerId, bool $follows): void
    {
        if (!$follows) {
            $this->ofOne($profile, $customerId)->delete();

            return;
        }
        $line = $profile->shop_id === null ? ['profile_id' => $profile->id, 'user_id' => $customerId] : ['shop_id' => $profile->shop_id, 'user_id' => $customerId];
        $profile->shop_id === null ? ProfileFollower::query()->createOrFirst($line) : ShopFollower::query()->firstOrCreate($line);
    }

    /**
     * How many customers follow each, for those whose number the shop shows.
     *
     * @param Collection<int, PublicProfile> $profiles
     * @return array<int, int> id of the profile => number
     */
    public function shownOf(Collection $profiles): array
    {
        return $this->of($profiles->filter(fn (PublicProfile $profile): bool => $this->settings->get('directory.followers', profile: $profile)));
    }

    /**
     * How many customers follow each. A person without a shop has none while the shop lets nobody follow them.
     *
     * @param Collection<int, PublicProfile> $profiles
     * @return array<int, int> id of the profile => number
     */
    public function of(Collection $profiles): array
    {
        [$shops, $people] = $profiles->partition(static fn (PublicProfile $profile): bool => $profile->shop_id !== null);
        $people = $this->isOn() ? $people : collect();
        $ofShops = $shops->isEmpty() ? collect() : ShopFollower::query()->whereIn('shop_id', $shops->pluck('shop_id'))->selectRaw('shop_id, count(distinct user_id) as people')->groupBy('shop_id')->pluck('people', 'shop_id');
        $ofPeople = $people->isEmpty() ? collect() : ProfileFollower::query()->whereIn('profile_id', $people->pluck('id'))->selectRaw('profile_id, count(*) as people')->groupBy('profile_id')->pluck('people', 'profile_id');

        return $shops->mapWithKeys(static fn (PublicProfile $profile): array => [$profile->id => (int) $ofShops->get($profile->shop_id, 0)])->all()
            + $people->mapWithKeys(static fn (PublicProfile $profile): array => [$profile->id => (int) $ofPeople->get($profile->id, 0)])->all();
    }

    /** Only those the customer follows, of whichever kind. */
    public function onlyOf(Builder $profiles, int $customerId): Builder
    {
        return $profiles->where(static fn (Builder $either) => $either
            ->whereIn('id', ProfileFollower::query()->where('user_id', $customerId)->select('profile_id'))
            ->orWhereIn('shop_id', ShopFollower::query()->where('user_id', $customerId)->select('shop_id')));
    }

    private function ofOne(PublicProfile $profile, int $customerId): Builder
    {
        return $profile->shop_id === null
            ? ProfileFollower::query()->where(['profile_id' => $profile->id, 'user_id' => $customerId])
            : ShopFollower::query()->where(['shop_id' => $profile->shop_id, 'user_id' => $customerId]);
    }
}
