<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\ExperienceCampaign;
use App\Models\ExperiencePage;
use App\Services\Commerce\CampaignMarkets;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformMarkets;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\Channel;
use App\Services\Theme\ExperiencePageService;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * A campaign's name, page and window, prepared from the phone as a draft (F-036). What the campaign puts on the page is composed in the panel, and it
 * is scheduled there: a draft serves nothing.
 */
final class PlatformCampaignDrafts
{
    public const MARKETS_ARE_NOT_APART = 'markets_do_not_have_campaigns_of_their_own';

    private const PRIORITY = 30;

    public function __construct(
        private readonly CampaignMarkets $campaignMarkets,
        private readonly StorefrontThemeResolver $themes,
        private readonly ExperiencePageService $pages,
        private readonly PlatformMarkets $markets,
    ) {
    }

    public function isReady(): bool
    {
        return Schema::hasTable('experience_campaigns');
    }

    /** @return array{campaigns: list<array<string, mixed>>, total: int} the drafts that would run in this market, newest first */
    public function ofMarket(string $market, int $offset, int $limit): array
    {
        $drafts = StorefrontVisibility::offeredIn(
            query: ExperienceCampaign::query()->where('status', ExperienceCampaign::STATUS_DRAFT),
            entityType: ExperienceCampaign::STOREFRONT_ENTITY_TYPE,
            country: $market,
        );

        return [
            'total' => (clone $drafts)->count(),
            'campaigns' => $drafts->orderByDesc('id')->offset($offset)->limit($limit)->get()->map(self::described(...))->all(),
        ];
    }

    /** @return list<string> the pages of the theme this market is served, for its site and for its app */
    public function pagesOf(string $market): array
    {
        $theme = $this->themes->activeThemeServedBy(storefront: $market);

        return $theme === null ? ExperiencePage::SYSTEM_SLUGS : array_values(array_unique([
            ...$this->pages->servableSlugs(themeId: $theme->id, channel: Channel::WEB),
            ...$this->pages->servableSlugs(themeId: $theme->id, channel: Channel::CUSTOMER_APP),
        ]));
    }

    /** @return array<string, mixed> */
    public function rulesOfANewOne(string $market): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'page' => ['required', 'string', Rule::in($this->pagesOf(market: $market))],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ];
    }

    /**
     * @param array<string, mixed> $new the validated answer of {@see rulesOfANewOne()}
     *
     * @return array<string, mixed>
     */
    public function draft(string $market, array $new): array
    {
        if (!$this->campaignMarkets->applies() && $market !== $this->markets->defaultCountry()) {
            throw PlatformAdminApiException::notPossible(reason: self::MARKETS_ARE_NOT_APART);
        }

        $campaign = ExperienceCampaign::create([
            'name' => trim($new['name']),
            'status' => ExperienceCampaign::STATUS_DRAFT,
            'page' => $new['page'],
            'priority' => self::PRIORITY,
            'starts_at' => $new['starts_at'] ?? null,
            'ends_at' => $new['ends_at'] ?? null,
            'overrides' => [],
        ]);
        $this->campaignMarkets->apply(promotion: $campaign, markets: $this->campaignMarkets->accepted(chosen: [$market]));

        return self::described(campaign: $campaign);
    }

    /** @return array<string, mixed> */
    private static function described(ExperienceCampaign $campaign): array
    {
        return [
            'id' => (int) $campaign->id,
            'name' => (string) $campaign->name,
            'state' => (string) $campaign->status,
            'page' => (string) $campaign->page,
            'starts_at' => $campaign->starts_at === null ? null : PlatformAdminPresenter::timestamp(moment: $campaign->starts_at),
            'ends_at' => $campaign->ends_at === null ? null : PlatformAdminPresenter::timestamp(moment: $campaign->ends_at),
        ];
    }
}
