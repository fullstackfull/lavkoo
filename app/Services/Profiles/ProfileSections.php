<?php

namespace App\Services\Profiles;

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

    public function __construct(
        private readonly ProfileSystem $system,
        private readonly ProfileDirectory $directory,
        private readonly ProfileCard $cards,
        private readonly ProfileProducts $products,
    ) {
    }

    /**
     * @param array<string, mixed> $settings of an `identity_rail`
     * @return array{cards: Collection<int, array<string, mixed>>, look: array<string, mixed>, way: ?string}
     */
    public function rail(array $settings): array
    {
        $type = $this->typeOf($settings);
        $look = $this->cards->look(type: $type, asked: $settings['card'] ?? self::AS_SET);
        if (!$this->system->isShownOn('web')) {
            return ['cards' => collect(), 'look' => $look, 'way' => null];
        }

        $picked = array_values(array_filter(array_map(intval(...), explode(',', (string) ($settings['profile_ids'] ?? '')))));
        $profiles = $this->directory->shown()
            ->when($picked !== [], static fn (Builder $query) => $query->whereKey($picked))
            ->when($picked === [] && $type !== null, static fn (Builder $query) => $query->ofTypes([$type->id]))
            ->orderByDesc('is_featured')->orderBy('sort')->orderBy('id')
            ->limit($picked === [] ? max(1, min(24, (int) ($settings['limit'] ?? 10))) : count($picked))->get();
        if ($picked !== []) {
            $profiles = $profiles->sortBy(static fn (PublicProfile $profile): int => (int) array_search($profile->id, $picked, true))->values();
        }

        return [
            'cards' => $this->cards->ofEach($profiles, look: $look['card']),
            'look' => $look,
            'way' => $type !== null && in_array($type->prefix, ProfileAddresses::LISTED, true) ? url($type->prefix) : null,
        ];
    }

    /**
     * @param array<string, mixed> $settings of an `identity_feature`
     * @return array{card: array<string, mixed>, look: array<string, mixed>, goods: Collection<int, \App\Models\Product>}|null
     */
    public function feature(array $settings): ?array
    {
        $profile = $this->system->isShownOn('web') && (int) ($settings['profile_id'] ?? 0) > 0 ? $this->directory->shown()->find((int) $settings['profile_id']) : null;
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
