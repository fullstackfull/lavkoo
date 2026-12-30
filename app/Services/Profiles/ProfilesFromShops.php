<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Gives the shops that sell here a public profile. Name and pictures stay empty and are read from the shop, so a shop that changes them changes its profile.
 * Safe to run again: a shop that has a profile is left alone.
 */
class ProfilesFromShops
{
    public function __construct(private readonly ProfileWriter $writer)
    {
    }

    /** @return array{shops: int, with_profile: int, to_make: list<array{id: int, name: string, kind: string}>, shared_slugs: int, followers_written_twice: int} */
    public function plan(): array
    {
        $toMake = $this->shopsWithout()->orderBy('id')->get(['id', 'name', 'author_type'])
            ->map(fn (Shop $shop): array => ['id' => $shop->id, 'name' => (string) $shop->name, 'kind' => $this->kindOf($shop)])->values()->all();
        $shops = $this->shopsThatSell()->count();

        return [
            'shops' => $shops,
            'with_profile' => $shops - count($toMake),
            'to_make' => $toMake,
            'shared_slugs' => DB::table('shops')->select('slug')->groupBy('slug')->havingRaw('count(*) > 1')->get()->count(),
            'followers_written_twice' => DB::table('shop_followers')->select('shop_id')->groupBy('shop_id', 'user_id')->havingRaw('count(*) > 1')->get()->count(),
        ];
    }

    /** @return int how many profiles were made */
    public function write(?int $by = null): int
    {
        $types = ProfileType::query()->whereIn('key', ['vendor', 'store'])->get()->keyBy('key');
        $made = 0;
        $this->shopsWithout()->chunkById(100, function ($shops) use ($types, $by, &$made): void {
            foreach ($shops as $shop) {
                $profile = $this->writer->create(type: $types[$this->kindOf($shop)], values: [], shop: $shop, by: $by);
                $this->writer->setStatus(profile: $profile, status: PublicProfile::ACTIVE);
                $made++;
            }
        });

        return $made;
    }

    private function kindOf(Shop $shop): string
    {
        return $shop->author_type === 'admin' ? 'store' : 'vendor';
    }

    private function shopsThatSell(): Builder
    {
        return Shop::query()->where(static fn (Builder $shops) => $shops->where('author_type', 'admin')
            ->orWhereHas('seller', static fn (Builder $seller) => $seller->where('status', 'approved')));
    }

    private function shopsWithout(): Builder
    {
        return $this->shopsThatSell()->whereNotIn('id', PublicProfile::query()->whereNotNull('shop_id')->select('shop_id'));
    }
}
