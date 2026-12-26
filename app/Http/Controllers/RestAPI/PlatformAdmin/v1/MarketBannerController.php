<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformBanners;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The banners of one market, from the phone (F-036). */
class MarketBannerController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformBanners $banners,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The banners customers of one market can be shown, newest first',
        description: 'For ONE market (`market`, required). `may_change` is false for a banner that also runs in a market this operator does not see. A banner that belongs to a theme is not in it: it is changed in a draft of the theme. `meta.guides` says what fits the `picture` and the `mobile_picture` of a banner of each place.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);

        return $this->page(request: $request, market: $market, module: PlatformPanelHand::MARKETING, rows: 'banners', read: fn (PlatformPagination $page): array => $this->banners->ofMarket(
            principal: $principal,
            market: $market,
            offset: $page->offset(),
            limit: $page->perPage,
        ), meta: ['places' => $this->banners->placesOfANewOne(), 'guides' => $this->banners->guides()]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Add a banner to one market, not shown to anybody',
        description: 'For ONE market (`market`, required), as a form with a `picture` and, for the apps, a `mobile_picture`. The body is `place` (one of `meta.places`), `url` and the words. It is stored hidden.',
        idempotent: false,
    )]
    public function store(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($request, $market, $principal): PlatformAdminAct {
            $new = PlatformFormCheck::of(request: $request, rules: $this->banners->rulesOfANewOne());
            $banner = $this->banners->draft(principal: $principal, market: $market, new: $new, picture: $request->file('picture'), mobilePicture: $request->file('mobile_picture'));

            return new PlatformAdminAct(market: $market, answer: $banner, before: ['state' => null], after: ['state' => $banner['state']], detail: ['banner_id' => $banner['id']]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Rewrite the words of a banner',
        description: 'For ONE market (`market`, required). The body holds the words that change: `title`, `sub_title`, `button_text`. Refused for a banner that also runs where this operator sees nothing.',
        idempotent: true,
    )]
    public function words(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($request, $market, $principal, $id): PlatformAdminAct {
            $words = PlatformFormCheck::of(request: $request, rules: $this->banners->rulesOfTheWords());

            if ($words === []) {
                throw PlatformAdminApiException::invalidField(field: 'title', expected: 'one of: ' . implode(', ', array_keys(PlatformBanners::FIELD_LIMITS)));
            }

            $done = $this->banners->rewrite(principal: $principal, market: $market, bannerId: $id, words: $words);

            return new PlatformAdminAct(market: $market, answer: $done['banner'], before: ['rewritten' => []], after: ['rewritten' => array_keys($words)], detail: ['banner_id' => $id]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Put a new picture on a banner',
        description: 'For ONE market (`market`, required), as a form with a `picture`, a `mobile_picture` (the one phones and the apps show) or both. The one that is not sent stays. Refused for a banner that also runs where this operator sees nothing.',
        idempotent: false,
    )]
    public function picture(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($request, $market, $principal, $id): PlatformAdminAct {
            $rules = $this->banners->rulesOfThePictures();
            PlatformFormCheck::of(request: $request, rules: $rules);
            $pictures = array_filter(array_intersect_key($request->allFiles(), $rules));

            if ($pictures === []) {
                throw PlatformAdminApiException::invalidField(field: 'picture', expected: 'a picture, for one of: ' . implode(', ', array_keys($rules)));
            }

            $done = $this->banners->picture(principal: $principal, market: $market, bannerId: $id, pictures: $pictures);

            return new PlatformAdminAct(market: $market, answer: $done['banner'], before: $done['from'], after: $done['to'], detail: ['banner_id' => $id]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Show a banner to customers, or hide it',
        description: 'For ONE market (`market`, required). The body is `state`: `shown` or `hidden`. The panel\'s own switch, which stands down the popup a new popup replaces; an operator who does not see every market does not switch a popup on.',
        idempotent: true,
    )]
    public function visibility(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);
        $state = PlatformAdminBody::oneOf(request: $request, field: 'state', allowed: ['shown', 'hidden']);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($market, $principal, $id, $state): PlatformAdminAct {
            $done = $this->banners->show(principal: $principal, market: $market, bannerId: $id, isShown: $state === 'shown');

            return new PlatformAdminAct(market: $market, answer: $done['banner'], before: ['state' => $done['from']], after: ['state' => $done['to']], detail: ['banner_id' => $id]);
        });
    }
}
