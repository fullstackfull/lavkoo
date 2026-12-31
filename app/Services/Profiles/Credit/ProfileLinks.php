<?php

namespace App\Services\Profiles\Credit;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\PublicProfile;
use App\Services\Analytics\CampaignService;
use App\Services\Analytics\Support\CampaignDestination;
use App\Services\AuditLogger;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileProducts;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileStorefront;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The short links of the people of this shop. The code, its address and its count are those of the campaigns; here stands whose it is and which page of the shop it
 * opens. The address is made anew by each opening, out of that page, so a link leads nowhere else and follows a page that moves.
 */
class ProfileLinks
{
    /** What the row of the campaign wears, so an ordinary campaign never asks for a person. */
    public const HINT = 'profile';

    private const MOST_PRODUCTS = 200;

    public function __construct(
        private readonly ProfileSettings $settings,
        private readonly CampaignService $campaigns,
        private readonly CampaignDestination $destinations,
        private readonly ProfileAddresses $addresses,
        private readonly ProfileStorefront $storefronts,
        private readonly AuditLogger $audit,
    ) {
    }

    public function areOn(): bool
    {
        return $this->settings->get('system.on') && $this->settings->get('links.on');
    }

    /** Whether a person sees the own links and figures. */
    public function areSeen(): bool
    {
        return $this->areOn() && $this->settings->get('links.seen');
    }

    public function areMadeByThem(): bool
    {
        return $this->areSeen() && $this->settings->get('links.made') && $this->canBeMade();
    }

    /** Without the tables of the visits there is no code to give. */
    public function canBeMade(): bool
    {
        return $this->campaigns->ready();
    }

    /**
     * What a link of this person may open. Nobody types an address.
     *
     * @return array<string, array<string, string>> kind => [choice => what it is called]
     */
    public function choicesOf(PublicProfile $profile): array
    {
        $lists = $profile->collections()->where('is_shown', true)->with('translations')->get()
            ->mapWithKeys(static fn (ProfileCollection $list): array => [ProfileLink::LIST . "-$list->id" => $list->heading()])->all();
        $goods = $this->storefronts->every($profile, self::MOST_PRODUCTS)
            ->mapWithKeys(static fn (Product $product): array => [ProfileLink::PRODUCT . "-$product->id" => $product->nameForItsReader()])->all();

        return array_filter([
            ProfileLink::PAGE => [ProfileLink::PAGE . '-0' => translate('the_page')] + ($this->storefronts->isOpen($profile) ? [ProfileLink::SHOP . '-0' => translate('the_small_shop')] : []),
            ProfileLink::LIST => $lists,
            ProfileLink::PRODUCT => $goods,
        ]);
    }

    /**
     * @param Collection<int, ProfileLink> $links
     * @return array<int, string> link => what the page it opens is called, also after that page went
     */
    public function namesOf(Collection $links): array
    {
        $lists = ProfileCollection::query()->with('translations')->findMany($links->where('opens', ProfileLink::LIST)->pluck('opens_id'))->keyBy('id');
        $goods = Product::query()->findMany($links->where('opens', ProfileLink::PRODUCT)->pluck('opens_id'))->keyBy('id');

        return $links->mapWithKeys(static fn (ProfileLink $link): array => [$link->id => match ($link->opens) {
            ProfileLink::LIST => $lists->get($link->opens_id)?->heading() ?? translate('a_list_that_is_gone'),
            ProfileLink::PRODUCT => $goods->get($link->opens_id)?->nameForItsReader() ?? translate('a_product_that_is_gone'),
            ProfileLink::SHOP => translate('the_small_shop'),
            default => translate('the_page'),
        }])->all();
    }

    /** One link for each page: who asks for it again is given the first. */
    public function make(PublicProfile $profile, string $choice, ?int $by = null): ProfileLink
    {
        $name = array_merge(...array_values($this->choicesOf($profile)))[$choice] ?? throw new ProfileRefusedException(translate('choose_what_the_link_opens'));
        [$opens, $id] = explode('-', $choice);
        $page = ['profile_id' => $profile->id, 'opens' => $opens, 'opens_id' => (int) $id];

        $made = ProfileLink::query()->where($page)->first();
        if ($made !== null) {
            return $made;
        }

        $answer = $this->campaigns->create([
            'name' => mb_substr($profile->displayName() . ': ' . $name, 0, 191),
            'destination_url' => $this->pageOf(new ProfileLink($page), $profile),
            'utm_source' => 'creator', 'utm_medium' => 'link', 'utm_campaign' => $profile->slug, 'channel_hint' => self::HINT,
        ], $by);
        if (!$answer['ok']) {
            throw new ProfileRefusedException(translate($answer['error']));
        }

        return DB::transaction(function () use ($page, $answer, $by, $profile): ProfileLink {
            $link = ProfileLink::query()->createOrFirst($page, ['campaign_id' => $answer['campaign']->id, 'code' => $answer['campaign']->code, 'is_active' => true, 'created_by' => $by]);
            $this->audit->recordOrFail(action: 'profile.link_made', subject: $profile, before: [], after: ['link' => $link->id, 'opens' => $link->choice()]);

            return $link;
        });
    }

    /** A link that is stopped goes on opening its page, because it stands in films and on paper, and credits nobody any more. */
    public function turn(ProfileLink $link, bool $isActive): void
    {
        DB::transaction(function () use ($link, $isActive): void {
            $this->audit->recordOrFail(action: 'profile.link_' . ($isActive ? 'started' : 'stopped'), subject: $link->profile, before: ['link' => $link->id, 'is_active' => $link->is_active], after: ['is_active' => $isActive]);
            $link->update(['is_active' => $isActive]);
        });
    }

    public function isOfSomebody(object $campaign): bool
    {
        return ($campaign->channel_hint ?? null) === self::HINT;
    }

    /** @return ProfileLink|null the link behind a code, whether or not it still credits somebody */
    public function find(string $code): ?ProfileLink
    {
        return ProfileLink::query()->with(['profile.type'])->where('code', $code)->first();
    }

    public function credits(?ProfileLink $link): bool
    {
        return $link !== null && $link->is_active && $link->profile?->status === PublicProfile::ACTIVE && $this->areOn();
    }

    /** Where a link leads now: its page, or the page of its person while that is not to be had, or the home page. Always an address of this shop. */
    public function leadsTo(ProfileLink $link, object $campaign): string
    {
        $profile = $link->profile;
        $address = $profile === null || PublicProfile::query()->shown()->whereKey($profile->id)->doesntExist() ? url('/') : $this->pageOf($link, $profile);

        return $this->destinations->withUtm($address, [
            'utm_source' => $campaign->utm_source, 'utm_medium' => $campaign->utm_medium, 'utm_campaign' => $campaign->utm_campaign,
        ]);
    }

    public function withItsCode(string $address, ProfileLink $link): string
    {
        return $this->destinations->withUtm($address, [OpenedLink::WAITS_AS => $link->code]);
    }

    public function shortAddress(ProfileLink $link): string
    {
        return $this->campaigns->shortUrl($link->code);
    }

    /** What is sent to somebody who should see this page: the own link of its person, which credits them, or the page itself where they have none. */
    public function toShare(PublicProfile $profile, string $opens = ProfileLink::PAGE, int $id = 0): string
    {
        $page = ['profile_id' => $profile->id, 'opens' => $opens, 'opens_id' => $id];
        $link = $this->areOn() ? ProfileLink::query()->where($page + ['is_active' => true])->first() : null;

        return $link === null ? $this->pageOf(new ProfileLink($page), $profile) : $this->shortAddress($link);
    }

    /**
     * Everything this person may send to somebody, for the person: pages that stand before customers now, each with its address and whether that is a link of theirs.
     *
     * @return array<string, array{address: string, is_own: bool}> choice => address, nothing while customers see no page
     */
    public function allToShare(PublicProfile $profile): array
    {
        if (!$this->isBeforeCustomers($profile)) {
            return [];
        }
        $links = $this->areOn() ? $profile->links()->where('is_active', true)->get()->keyBy(static fn (ProfileLink $link): string => $link->choice()) : collect();
        $slugs = $this->storefronts->every($profile, self::MOST_PRODUCTS)->pluck('slug', 'id');
        $shared = [];
        foreach (array_keys(array_merge(...array_values($this->choicesOf($profile)))) as $choice) {
            [$opens, $id] = explode('-', $choice);
            $shared[$choice] = ['is_own' => $links->has($choice), 'address' => match (true) {
                $links->has($choice) => $this->shortAddress($links[$choice]),
                $opens === ProfileLink::PRODUCT => route('product', $slugs[(int) $id]),
                default => $this->pageOf(new ProfileLink(['opens' => $opens, 'opens_id' => (int) $id]), $profile),
            }];
        }

        return $shared;
    }

    /** One of them, at the moment it is sent: where the shop lets its people make links, the page is given one first, so that what comes of it is theirs. */
    public function send(PublicProfile $profile, string $choice): string
    {
        $shared = $this->allToShare($profile)[$choice] ?? throw new ProfileRefusedException(translate('customers_do_not_see_this_yet'));

        if ($shared['is_own'] || !$this->areMadeByThem()) {
            return $shared['address'];
        }
        try {
            $link = $this->make($profile, $choice);
        } catch (ProfileRefusedException) {
            return $shared['address'];
        }

        return $link->is_active ? $this->shortAddress($link) : $shared['address'];
    }

    /** The page of a person as that person sends it, or nothing while customers do not see it. */
    public function pageToShare(PublicProfile $profile): ?string
    {
        return $this->isBeforeCustomers($profile) ? $this->toShare($profile) : null;
    }

    private function isBeforeCustomers(PublicProfile $profile): bool
    {
        return $this->settings->get('system.on') && $this->settings->get('system.web') && PublicProfile::query()->shown()->whereKey($profile->id)->exists();
    }

    public function square(ProfileLink $link): ?string
    {
        return $this->campaigns->qrSvg($link->code, 180);
    }

    private function pageOf(ProfileLink $link, PublicProfile $profile): string
    {
        $page = url($this->addresses->path($profile));

        return match ($link->opens) {
            ProfileLink::SHOP => $this->storefronts->isOpen($profile) ? $this->storefronts->address($profile) : $page,
            ProfileLink::LIST => "$page#list-$link->opens_id",
            ProfileLink::PRODUCT => ($slug = ProfileProducts::onSale(Product::query())->whereKey($link->opens_id)->value('slug')) === null ? $page : route('product', $slug),
            default => $page,
        };
    }
}
