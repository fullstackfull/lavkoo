<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use Illuminate\Support\Collection;

/** What every place shows of a profile, worked out once, so a list, a page, a section and the app say the same. What is not there is null and is not drawn. */
class ProfileCard
{
    /** The designs that show a few of the products themselves. */
    private const WITH_PRODUCTS = ['product_showcase', 'featured_campaign'];

    public function __construct(
        private readonly ProfileNames $names,
        private readonly ProfileAddresses $addresses,
        private readonly ProfileSettings $settings,
        private readonly ProfileProducts $products,
        private readonly SocialNetworks $networks,
        private readonly ProfileFollowing $following,
    ) {
    }

    /**
     * @param Collection<int, PublicProfile> $profiles with `type` and `shop`
     * @return Collection<int, array<string, mixed>>
     */
    public function ofEach(Collection $profiles, ?string $look = null): Collection
    {
        $faces = in_array($look, self::WITH_PRODUCTS, true) ? $this->products->facesOf($profiles) : [];
        $goods = $this->products->countsOf($profiles);
        $followers = $this->following->shownOf($profiles);

        return $profiles->map(fn (PublicProfile $profile): array => $this->of(profile: $profile, goods: $goods[$profile->id] ?? 0, followers: $followers[$profile->id] ?? 0, faces: $faces[$profile->id] ?? []));
    }

    /**
     * @param list<string> $faces pictures of a few of the products
     * @return array<string, mixed>
     */
    public function of(PublicProfile $profile, int $goods = 0, int $followers = 0, array $faces = []): array
    {
        $isShown = fn (string $key): bool => $this->settings->get($key, profile: $profile);
        $name = $profile->displayName();

        return [
            'id' => $profile->id,
            'slug' => $profile->slug,
            'type' => $profile->type->key,
            'is_person' => $profile->shop_id === null && !in_array($profile->type->key, ['vendor', 'store', 'brand'], true),
            'type_name' => $isShown('show.type') ? $this->names->of(type: $profile->type, place: 'one', gender: $profile->gender) : '',
            'name' => $name,
            'initial' => mb_substr(preg_replace('/^ال(?=\p{Arabic}{2})/u', '', trim($name)), 0, 1),
            'headline' => $isShown('show.headline') ? $profile->said('headline') : null,
            'about' => $isShown('show.about') ? $profile->said('about') : null,
            'video' => $profile->video_url,
            'faces' => $faces,
            'is_verified' => $profile->is_verified,
            'avatar' => $this->picture($profile->avatar_full_url) ?? $this->picture($profile->shop?->image_full_url),
            'cover' => $this->picture($profile->cover_full_url) ?? $this->picture($profile->shop?->banner_full_url),
            'goods' => $goods > 0 && $isShown('show.count') ? $goods : null,
            'followers' => $followers > 0 && $isShown('directory.followers') ? $followers : null,
            'networks' => $networks = $this->networks->shownOf($profile),
            'networks_on_card' => $networks !== [] && $isShown('show.networks_on_card'),
            'url' => url($this->addresses->path($profile)),
        ];
    }

    /**
     * The design a place gives its cards, as marks of the closed lists of the settings. A section may ask for one of the designs the shop allows.
     *
     * @return array{card: string, shape: string, ground: string, align: string, scale: float}
     */
    public function look(?ProfileType $type = null, ?PublicProfile $profile = null, ?int $themeId = null, ?string $asked = null): array
    {
        $of = fn (string $key): mixed => $this->settings->get('look.' . $key, typeId: $type?->id, profile: $profile, themeId: $themeId);
        $card = in_array($asked, $this->settings->get('limits.cards'), true) ? $asked : $of('card');

        return ['card' => $card, 'shape' => $of('shape'), 'ground' => $of('ground'), 'align' => $of('align'), 'scale' => $of('name_size') / 100];
    }

    /** @param array<string, mixed>|string|null $stored */
    private function picture(array|string|null $stored): ?string
    {
        return is_array($stored) && ($stored['status'] ?? 404) === 200 ? $stored['path'] : null;
    }
}
