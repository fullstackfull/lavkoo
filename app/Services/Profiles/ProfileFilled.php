<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use Illuminate\Support\Collection;

/** What a page has to have before customers see it, where the shop asks for more than a name. A page that is shown already stays. */
class ProfileFilled
{
    public const EVERY = ['avatar', 'cover', 'headline', 'about', 'networks', 'products'];

    public function __construct(private readonly ProfileSettings $settings, private readonly SocialNetworks $networks)
    {
    }

    /**
     * @param Collection<int, ProfileCollection>|null $lists those of the page as somebody would like it, or null for those it has
     * @return list<string> what is asked for and is not there, out of {@see self::EVERY}
     */
    public function missing(PublicProfile $profile, ?Collection $lists = null): array
    {
        $asked = $this->settings->get('filled.which', profile: $profile);

        return $asked === [] ? [] : array_values(array_filter($asked, fn (string $part): bool => !$this->has($profile, $part, $lists)));
    }

    /** @throws ProfileRefusedException where something is missing, with its names */
    public function mustBeWhole(PublicProfile $profile, ?Collection $lists = null): void
    {
        $missing = $this->missing($profile, $lists);
        if ($missing !== []) {
            throw new ProfileRefusedException(translate('this_page_is_not_whole_yet') . ': ' . sideBySide(array_map(ProfileSettingWords::part(...), $missing)));
        }
    }

    private function has(PublicProfile $profile, string $part, ?Collection $lists): bool
    {
        return match ($part) {
            'avatar' => (bool) ($profile->avatar ?: $profile->shop?->image),
            'cover' => (bool) ($profile->cover ?: $profile->shop?->banner),
            // Nobody can write an address of a network while the shop has them off.
            'networks' => !$this->networks->areOn() || !empty($profile->networks),
            'products' => $profile->shop_id !== null || ($lists ?? $profile->collections()->with('products')->get())->contains(static fn (ProfileCollection $list): bool => $list->is_shown && $list->products->isNotEmpty()),
            default => $profile->said($part) !== null,
        };
    }
}
