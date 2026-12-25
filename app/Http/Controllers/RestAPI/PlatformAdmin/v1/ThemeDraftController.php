<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformOwnProducts;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\Management\PlatformThemeDrafts;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The changes a phone makes to a draft of a market's theme (F-037). There is no action here that publishes one. */
class ThemeDraftController extends ManagementController
{
    private const STAMP_LIMIT = 64;

    private const MOST_FIELDS = 200;

    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformThemeDrafts $drafts,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Start a draft of a market\'s theme',
        description: 'For ONE market (`market`, required), from the version customers see now. Refused while there is a draft already.',
        idempotent: false,
    )]
    public function store(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market): PlatformAdminAct {
            $done = $this->drafts->start(market: $market);

            return new PlatformAdminAct(market: $market, answer: $done, before: ['draft_id' => null], after: ['draft_id' => $done['draft_id']], detail: ['draft_id' => $done['draft_id']]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Go one step back or forward in a draft',
        description: 'For ONE market (`market`, required). The body is `stamp` and `direction`: `undo` or `redo`. The steps are the ones the web editor keeps, whoever made them.',
        idempotent: false,
    )]
    public function step(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: self::STAMP_LIMIT);
        $direction = PlatformAdminBody::oneOf(request: $request, field: 'direction', allowed: PlatformThemeDrafts::DIRECTIONS);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market, $stamp, $direction): PlatformAdminAct {
            $done = $this->drafts->travel(market: $market, stamp: $stamp, direction: $direction);

            return $this->changed(market: $market, stamp: $stamp, done: $done, detail: ['direction' => $direction]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Change the words, pictures and links of a section',
        description: 'For ONE market (`market`, required). The body is `stamp`, `fields` (the keys of the form, with their new values) and `card` for one card of the section. A field that is not offered, or a value its field does not take, is refused and nothing is kept. Only the draft changes.',
        idempotent: true,
    )]
    public function words(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: self::STAMP_LIMIT);
        $fields = self::fields(request: $request, field: 'fields');
        $cardId = $request->filled('card') ? PlatformAdminBody::id(request: $request, field: 'card') : null;

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market, $stamp, $id, $cardId, $fields): PlatformAdminAct {
            $done = $this->drafts->rewrite(market: $market, stamp: $stamp, sectionId: $id, cardId: $cardId, fields: $fields);

            return $this->changed(market: $market, stamp: $stamp, done: $done, detail: ['section_id' => $id, 'card_id' => $cardId, 'fields' => array_keys($fields)]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Order the sections of a page',
        description: 'For ONE market (`market`, required). The body is `stamp`, `page` and `sections`: every section of the page once, in the order it is to have.',
        idempotent: true,
    )]
    public function arrange(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: self::STAMP_LIMIT);
        $page = PlatformAdminBody::text(request: $request, field: 'page', limit: 100);
        $sections = array_map(intval(...), array_values(self::fields(request: $request, field: 'sections')));

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market, $stamp, $page, $sections): PlatformAdminAct {
            $done = $this->drafts->arrange(market: $market, stamp: $stamp, page: $page, sectionIds: $sections);

            return $this->changed(market: $market, stamp: $stamp, done: $done, detail: ['page' => $page, 'sections' => $sections]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Show or hide a section of a draft',
        description: 'For ONE market (`market`, required). The body is `stamp`, `state` (`visible` or `hidden`) and `card` for one card of the section.',
        idempotent: true,
    )]
    public function visibility(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: self::STAMP_LIMIT);
        $state = PlatformAdminBody::oneOf(request: $request, field: 'state', allowed: PlatformOwnProducts::STATES);
        $cardId = $request->filled('card') ? PlatformAdminBody::id(request: $request, field: 'card') : null;

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market, $stamp, $id, $cardId, $state): PlatformAdminAct {
            $done = $this->drafts->show(market: $market, stamp: $stamp, sectionId: $id, cardId: $cardId, isVisible: $state === 'visible');

            return $this->changed(market: $market, stamp: $stamp, done: $done, detail: ['section_id' => $id, 'card_id' => $cardId, 'state' => $state]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Change the colours, glass and motion of a draft',
        description: 'For ONE market (`market`, required). The body is `stamp` and `look`: groups of settings, only the ones that change. A colour that could not be read on another is refused with the pairs it breaks.',
        idempotent: true,
    )]
    public function look(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: self::STAMP_LIMIT);
        $look = self::fields(request: $request, field: 'look');

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market, $stamp, $look): PlatformAdminAct {
            $done = $this->drafts->repaint(market: $market, stamp: $stamp, changes: $look);

            return $this->changed(market: $market, stamp: $stamp, done: $done, detail: ['settings' => array_map(array_keys(...), $look)]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Keep a picture for a market\'s theme',
        description: 'For ONE market (`market`, required), as a form with a `picture` and an optional `label`. It is shown nowhere until a draft names it.',
        idempotent: false,
    )]
    public function picture(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principal(request: $request);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($request, $market, $principal): PlatformAdminAct {
            $given = PlatformFormCheck::of(request: $request, rules: ['picture' => PlatformOwnProducts::pictureRules(isRequired: true), 'label' => ['nullable', 'string', 'max:120']]);
            $picture = $this->drafts->keepPicture(principal: $principal, market: $market, picture: $request->file('picture'), label: $given['label'] ?? null);

            return new PlatformAdminAct(market: $market, answer: $picture, before: ['picture_id' => null], after: ['picture_id' => $picture['id']], detail: ['picture_id' => $picture['id']]);
        });
    }

    /**
     * @param array<string, mixed> $done
     * @param array<string, mixed> $detail
     */
    private function changed(string $market, string $stamp, array $done, array $detail): PlatformAdminAct
    {
        return new PlatformAdminAct(market: $market, answer: $done, before: ['stamp' => $stamp], after: ['stamp' => $done['stamp']], detail: ['draft_id' => $done['draft_id']] + $detail);
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws PlatformAdminApiException when the field holds nothing, or more than one form could
     */
    private static function fields(Request $request, string $field): array
    {
        $given = $request->input($field);

        return is_array($given) && $given !== [] && count($given) <= self::MOST_FIELDS
            ? $given
            : throw PlatformAdminApiException::invalidField(field: $field, expected: 'a list that is not empty, of at most ' . self::MOST_FIELDS);
    }
}
