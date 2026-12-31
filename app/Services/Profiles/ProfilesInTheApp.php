<?php

namespace App\Services\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileSettingRevision;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Models\ThemeVersion;
use App\Services\Profiles\Credit\ProfileLinks;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemeManager;
use Illuminate\Support\Collection;

/** The people and shops as the customer app is told of them: words in the language that was asked for, addresses in full, and nothing of the account behind anybody. */
class ProfilesInTheApp
{
    public function __construct(
        private readonly ProfileSystem $system,
        private readonly ProfileCard $cards,
        private readonly ProfileNames $names,
        private readonly ProfileSettings $settings,
        private readonly ProfileSections $sections,
        private readonly ProfileStorefront $storefronts,
        private readonly StorefrontLook $looks,
        private readonly ProfileLinks $links,
    ) {
    }

    /** @return array{}|array{identities: array{kinds: list<array{kind: string, title: string}>}} nothing at all while the app shows no profiles */
    public function toldToTheApps(): array
    {
        return $this->system->isShownOn('app')
            ? ['identities' => ['kinds' => ProfileType::query()->active()->whereIn('prefix', ProfileAddresses::LISTED)->orderBy('sort')->get()->map($this->kind(...))->values()->all()]]
            : [];
    }

    /** @return array{kind: string, title: string} */
    public function kind(ProfileType $type): array
    {
        return ['kind' => $type->prefix, 'title' => $this->names->of($type, 'list_title')];
    }

    /**
     * @param array<string, mixed> $card of `ProfileCard`
     * @param array<string, mixed> $look of `ProfileCard`
     * @return array<string, mixed> what is not said is not there
     */
    public function card(array $card, array $look): array
    {
        return array_filter([
            'slug' => $card['slug'],
            'name' => $card['name'],
            'initial' => $card['initial'],
            'type_label' => $card['type_name'],
            'headline' => $card['headline'],
            'about' => $card['about'],
            'is_verified' => $card['is_verified'],
            'is_person' => $card['is_person'],
            'avatar' => $card['avatar'],
            'cover' => $card['cover'],
            'products' => $card['goods'],
            'followers' => $card['followers'],
            'faces' => $card['faces'],
            'video' => $card['video'],
            'networks' => array_map(static fn (string $network, string $address): array => ['network' => $network, 'name' => SocialNetworks::called($network), 'address' => $address], array_keys($card['networks']), $card['networks']),
            'networks_on_card' => $card['networks_on_card'] ?: null,
            'card' => $look['card'],
            'shape' => $look['shape'],
            'ground' => $look['ground'],
            'align' => $look['align'],
        ], static fn (mixed $said): bool => $said !== null && $said !== '' && $said !== []);
    }

    /**
     * @param Collection<int, array<string, mixed>> $cards
     * @param array<string, mixed> $look
     * @return list<array<string, mixed>>
     */
    public function each(Collection $cards, array $look): array
    {
        return $cards->map(fn (array $card): array => $this->card(card: $card, look: $look))->values()->all();
    }

    /**
     * What a section of a page shows of them, or nothing.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function rail(array $settings): array
    {
        ['cards' => $cards, 'lists' => $lists, 'look' => $look, 'kind' => $kind] = $this->sections->rail($settings, 'app');

        return ['people' => $this->each($cards, $look)] + ($lists->isEmpty() ? [] : ['lists' => $lists->map(fn (array $one): array => [
            'id' => $one['list']->id,
            'title' => $one['list']->heading(),
            'products' => $one['list']->products->count(),
            'pictures' => $one['pictures'],
            'by' => $this->card(card: $this->cards->of(profile: $one['by']), look: $look),
        ])->all()]) + ($kind === null ? [] : ['people_kind' => $this->kind($kind)]);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{}|array{people: list<array<string, mixed>>}
     */
    public function feature(array $settings): array
    {
        $shown = $this->sections->feature($settings, 'app');

        return $shown === null ? [] : ['people' => [$this->card(card: $shown['card'], look: $shown['look'])]];
    }

    /** @param array<string, mixed> $settings */
    public function goodsOf(array $settings): string
    {
        return ($this->sections->feature($settings, 'app')['goods'] ?? collect())->implode('id', ',');
    }

    /** The shop whose goods a page may lead to, where it sells here. */
    public function shopOf(PublicProfile $profile): ?string
    {
        return $profile->shop_id === null || $profile->seller_id === null ? null : Shop::active()->whereKey($profile->shop_id)->value('slug');
    }

    /** Where a page may be sent to somebody, which only is where the website shows it: the own link of its person where there is one. */
    public function shareAddress(PublicProfile $profile, string $opens = ProfileLink::PAGE): ?string
    {
        return $profile->on_web && $this->system->isShownOn('web') && $this->settings->get('show.share', profile: $profile) ? $this->links->toShare($profile, $opens) : null;
    }

    /**
     * The small shop behind a page, or nothing while it is closed, which is all an older app was ever told.
     *
     * @return array{is_open: true, way_back: bool, sells_all: bool, look: array<string, array<string, mixed>>, share_url: string|null}|null
     */
    public function smallShop(PublicProfile $profile): ?array
    {
        return $this->storefronts->isOpen($profile) ? [
            'is_open' => true,
            'way_back' => (bool) $this->settings->get('storefront.way_back', profile: $profile),
            'sells_all' => $profile->shop_id !== null,
            'look' => $this->lookOf($profile),
            'share_url' => $this->shareAddress($profile, ProfileLink::SHOP),
        ] : null;
    }

    /**
     * What the small shop wears otherwise than the app itself does, in the words of the look the app already reads.
     *
     * @return array<string, array<string, mixed>>
     */
    private function lookOf(PublicProfile $profile): array
    {
        $own = app(ThemeManager::class)->resolveSettings(app(StorefrontThemeResolver::class)->versionServedToTheApps(), ThemeVersion::CHANNEL_APP)['experience'];
        $worn = $this->looks->worn(experience: $own, of: $profile);

        return array_filter(array_map(
            static fn (string $group): array => array_diff_assoc($worn[$group], $own[$group]),
            ['light' => 'light', 'dark' => 'dark', 'typography' => 'typography', 'glass' => 'glass'],
        ));
    }

    /** What changes when anything an app was sent of them changes, or nothing while it shows none. */
    public function stamp(): string
    {
        if (!$this->system->isShownOn('app')) {
            return '';
        }

        return substr(hash('sha256', implode('|', [
            PublicProfile::query()->shown('app')->count(),
            PublicProfile::query()->max('updated_at'),
            ProfileCollection::query()->max('updated_at'),
            ProfileCollection::query()->count(),
            ProfileType::query()->max('updated_at'),
            ProfileSettingRevision::query()->max('id'),
        ])), 0, 12);
    }
}
