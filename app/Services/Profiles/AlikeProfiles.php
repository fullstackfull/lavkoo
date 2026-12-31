<?php

namespace App\Services\Profiles;

use App\Models\Profile\PublicProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who is like somebody: first those who recommend the same products, the most of them first, then others of the same kind. Nothing about a visitor is asked. */
class AlikeProfiles
{
    public function __construct(private readonly ProfileSettings $settings, private readonly ProfileDirectory $directory, private readonly ProfileCard $cards)
    {
    }

    /** @return Collection<int, array<string, mixed>> cards, none while the shop does not show them */
    public function of(PublicProfile $profile, string $surface = 'web'): Collection
    {
        if (!$this->settings->get('show.alike', profile: $profile)) {
            return collect();
        }

        $common = DB::table('profile_collection_products as theirs')->join('profile_collections as list', 'list.id', '=', 'theirs.collection_id')
            ->where('list.is_shown', true)->where('list.profile_id', '!=', $profile->id)
            ->whereIn('theirs.product_id', DB::table('profile_collection_products as own')->join('profile_collections as mine', 'mine.id', '=', 'own.collection_id')
                ->where(['mine.profile_id' => $profile->id, 'mine.is_shown' => true])->select('own.product_id'))
            ->select('list.profile_id')->selectRaw('count(distinct theirs.product_id) as goods')->groupBy('list.profile_id')->pluck('goods', 'profile_id');

        $people = $this->directory->shown($surface)->whereKeyNot($profile->id)
            ->where(static fn ($either) => $either->whereKey($common->keys())->orWhere('type_id', $profile->type_id))
            ->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')->get()
            ->sortByDesc(static fn (PublicProfile $one): int => (int) $common->get($one->id, 0))
            ->take($this->settings->get('show.alike_most', profile: $profile))->values();

        return $this->cards->ofEach($people, look: $this->cards->look(type: $profile->type)['card']);
    }
}
