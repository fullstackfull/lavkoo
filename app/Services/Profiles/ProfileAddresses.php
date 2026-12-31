<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileAddress;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use Illuminate\Support\Str;

/** The address of a profile: one that holds, and the earlier ones, which lead to it and are never given to somebody else. */
class ProfileAddresses
{
    /** The words of an address that hold a list of their own. */
    public const LISTED = ['creators', 'influencers', 'experts', 'stores', 'ambassadors', 'partners', 'people'];

    /** Pages that stand beside the profiles under the same word. */
    private const RESERVED = ['create', 'edit', 'new', 'list', 'search', 'apply', 'login', 'admin', 'api', 'preview', 'all'];

    /** What a link to a page is called when an app asks where it leads. An app that does not know the word opens the page in the browser. */
    public const IN_THE_APP = 'identity';

    /** @return list<string> the words whose pages open the app, none while the shop does not want it or shows nobody there */
    public function thatOpenTheApp(): array
    {
        $settings = app(ProfileSettings::class);

        return $settings->get('open_app.on') && $settings->get('system.on') && $settings->get('system.app')
            ? ProfileType::query()->where('is_active', true)->whereIn('prefix', self::LISTED)->orderBy('id')->distinct()->pluck('prefix')->all() : [];
    }

    public function path(PublicProfile $profile): string
    {
        return '/' . $profile->type->prefix . '/' . $profile->slug;
    }

    /** The profile an address names now or named once, whether or not it may be shown. */
    public function find(string $slug): ?PublicProfile
    {
        return PublicProfile::query()->with(['type', 'shop'])->where('slug', $slug)->first()
            ?? PublicProfile::query()->with(['type', 'shop'])->whereHas('addresses', static fn ($address) => $address->where('slug', $slug))->first();
    }

    public function isFree(string $slug, ?PublicProfile $for = null): bool
    {
        return preg_match('/^[a-z0-9](?:[a-z0-9-]{1,58})[a-z0-9]$/D', $slug) === 1
            && !in_array($slug, self::RESERVED, true)
            && PublicProfile::query()->where('slug', $slug)->when($for, static fn ($query) => $query->whereKeyNot($for->id))->doesntExist()
            && ProfileAddress::query()->where('slug', $slug)->when($for, static fn ($query) => $query->where('profile_id', '!=', $for->id))->doesntExist();
    }

    /** A free slug made of what somebody wants to be called. */
    public function suggest(string $from, ?PublicProfile $for = null): string
    {
        $base = trim(substr(Str::slug($from), 0, 48), '-') ?: 'profile';
        $slug = $base;
        while (!$this->isFree(slug: $slug, for: $for)) {
            $slug = $base . '-' . Str::lower(Str::random(5));
        }

        return $slug;
    }
}
