<?php

namespace App\Services\Profiles;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What the two sections of a page show of the people and shops. While the shop shows none, both are empty and leave no gap. */
class ProfileSections
{
    /** The answer of a section that leaves the design to the settings of the profiles. */
    public const AS_SET = 'as_set';

    public const EVERYONE = 'everyone';

    public const PEOPLE = 'the_people';
    public const LISTS = 'their_lists';

    /** Those the shop puts in front, and then the others. */
    public const AS_LISTED = 'as_they_are_listed';

    private const PICTURES_OF_A_LIST = 4;

    public function __construct(
        private readonly ProfileSystem $system,
        private readonly ProfileDirectory $directory,
        private readonly ProfileCard $cards,
        private readonly ProfileProducts $products,
        private readonly ProfileTrends $trends,
        private readonly ProfileAddresses $addresses,
    ) {
    }

    /**
     * @param array<string, mixed> $settings of an `identity_rail`
     * @return array{cards: Collection<int, array<string, mixed>>, lists: Collection<int, array{list: ProfileCollection, by: PublicProfile, address: string, pictures: list<string>}>, look: array<string, mixed>, way: ?string, kind: ?ProfileType}
     */
    public function rail(array $settings, string $surface = 'web'): array
    {
        $type = $this->typeOf($settings);
        $look = $this->cards->look(type: $type, asked: $settings['card'] ?? self::AS_SET);
        if (!$this->system->isShownOn($surface)) {
            return ['cards' => collect(), 'lists' => collect(), 'look' => $look, 'way' => null, 'kind' => null];
        }

        $picked = array_values(array_filter(array_map(intval(...), explode(',', (string) ($settings['profile_ids'] ?? '')))));
        $order = $picked === [] && in_array($settings['order'] ?? null, ProfileTrends::ORDERS, true) ? $settings['order'] : null;
        $showsLists = ($settings['shows'] ?? null) === self::LISTS;
        $listed = $type !== null && in_array($type->prefix, ProfileAddresses::LISTED, true) ? $type : null;
        $rest = ['look' => $look, 'way' => $listed !== null ? url($listed->prefix) : null, 'kind' => $listed];
        $most = max(1, min(24, (int) ($settings['limit'] ?? 10)));
        // Lists that are trending are known by themselves, whoever they belong to.
        $lists = $showsLists && $order === ProfileTrends::TRENDING ? $this->trends->lists() : null;
        $named = $order === null || $lists !== null ? null : $this->trends->people($order);

        $profiles = $this->directory->shown($surface)
            ->when($named !== null, static fn (Builder $query) => ProfileTrends::first($query->whereKey($named), $named))
            ->when($lists !== null, static fn (Builder $query) => $query->whereHas('collections', static fn (Builder $theirs) => $theirs->whereKey($lists)))
            ->when($picked !== [], static fn (Builder $query) => $query->whereKey($picked))
            ->when($picked === [] && $type !== null, static fn (Builder $query) => $query->ofTypes([$type->id]))
            ->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')
            ->limit(match (true) {
                $picked !== [] => count($picked),
                $lists !== null => max(1, count($lists)),
                default => $most,
            })->get();
        if ($picked !== []) {
            $profiles = $profiles->sortBy(static fn (PublicProfile $profile): int => (int) array_search($profile->id, $picked, true))->values();
        }

        return $showsLists
            ? ['cards' => collect(), 'lists' => $this->lists($profiles, $lists, $most)] + $rest
            : ['cards' => $this->cards->ofEach($profiles, look: $look['card']), 'lists' => collect()] + $rest;
    }

    /** @param array<string, mixed> $settings of an `identity_rail` */
    public function hasSomebody(array $settings): bool
    {
        ['cards' => $cards, 'lists' => $lists] = $this->rail($settings);

        return $cards->isNotEmpty() || $lists->isNotEmpty();
    }

    /**
     * The lists of these people that hold something to buy now, one of everybody before a second of anybody.
     *
     * @param Collection<int, PublicProfile> $profiles
     * @param list<int>|null $only these lists in this order
     */
    private function lists(Collection $profiles, ?array $only, int $most): Collection
    {
        $each = $profiles->flatMap(fn (PublicProfile $profile): Collection => $this->products->collectionsOf($profile)->map(fn (ProfileCollection $list, int $at): array => [
            'list' => $list,
            'by' => $profile,
            'at' => $at,
            'address' => url($this->addresses->path($profile)) . "#list-$list->id",
            'pictures' => $list->products->take(self::PICTURES_OF_A_LIST)->map(static fn (Product $product): string => getStorageImages(path: $product->thumbnail_full_url, type: 'product'))->values()->all(),
        ]));

        return ($only === null
            ? $each->sortBy('at')
            : $each->filter(static fn (array $one): bool => in_array($one['list']->id, $only, true))->sortBy(static fn (array $one): int => (int) array_search($one['list']->id, $only, true))
        )->take($most)->values();
    }

    /**
     * @param array<string, mixed> $settings of an `identity_feature`
     * @return array{card: array<string, mixed>, look: array<string, mixed>, goods: Collection<int, \App\Models\Product>}|null
     */
    public function feature(array $settings, string $surface = 'web'): ?array
    {
        $profile = $this->system->isShownOn($surface) && (int) ($settings['profile_id'] ?? 0) > 0 ? $this->directory->shown($surface)->find((int) $settings['profile_id']) : null;
        if ($profile === null) {
            return null;
        }
        $look = $this->cards->look(type: $profile->type, profile: $profile, asked: $settings['card'] ?? self::AS_SET);

        return [
            'card' => $this->cards->ofEach(collect([$profile]), look: $look['card'])->first(),
            'look' => $look,
            'goods' => $this->products->collectionsOf($profile)->flatMap->products->unique('id')->take(max(0, min(12, (int) ($settings['limit'] ?? 4))))->values(),
        ];
    }

    /** @param array<string, mixed> $settings */
    private function typeOf(array $settings): ?ProfileType
    {
        $key = $settings['of_type'] ?? self::EVERYONE;

        return $key === self::EVERYONE ? null : ProfileType::query()->active()->where('key', str_replace('profile_', '', $key))->first();
    }
}
