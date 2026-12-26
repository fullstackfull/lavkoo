<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Models\ThemeVersion;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\Management\PlatformThemePublications;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Publishing the draft of a market's theme, keeping it as a version, and bringing an earlier version back (F-048). */
class ThemePublicationController extends ManagementController
{
    private const STAMP_LIMIT = 64;

    private const NAME_LIMIT = 100;

    private const NOTE_LIMIT = 191;

    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformThemePublications $publications,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'What publishing the draft of a market\'s theme would change',
        description: 'For ONE market (`market`, required). The draft with its `stamp`, the version customers see now on the website and in the apps (`live`), and what the last check of the web editor says: `blocking` stops a publish, `warnings` do not. `markets` are the open markets that see this theme, and `may_publish` is false where the operator does not see them all. `surfaces` is empty while a publish is always for both.',
        idempotent: true,
    )]
    public function show(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::THEMES);

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->publications->read(principal: $principal, market: $market));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Publish the draft of a market\'s theme',
        description: 'For ONE market (`market`, required). The body is `draft_id`, `stamp` and `seen` (`web` and `app`: the versions customers were seeing, null for none), with an optional `note` and, where the two are published apart, `surface`. A draft that changed is 409 `theme_draft_changed`, a published version that changed is 409 `theme_version_changed` with `current`, and a draft that does not pass the last check is refused with how many findings stop it. A theme that markets the operator does not see are served as well is refused (`theme_is_seen_in_markets_that_are_not_yours`). The operator\'s own role has to hold `theme_publish`.',
        idempotent: true,
    )]
    public function publish(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::THEMES);
        $draftId = PlatformAdminBody::id(request: $request, field: 'draft_id');
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: self::STAMP_LIMIT);
        $seen = array_map(
            static fn (string $channel): ?int => PlatformAdminBody::seenId(request: $request, field: "seen.{$channel}"),
            array_combine(ThemeVersion::CHANNELS, ThemeVersion::CHANNELS),
        );
        $surface = $request->filled('surface') ? PlatformAdminBody::oneOf(request: $request, field: 'surface', allowed: ThemeVersion::CHANNELS) : null;
        $note = $request->filled('note') ? PlatformAdminBody::text(request: $request, field: 'note', limit: self::NOTE_LIMIT) : null;

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($principal, $market, $draftId, $stamp, $seen, $surface, $note): PlatformAdminAct {
            $done = $this->publications->publish(principal: $principal, market: $market, draftId: $draftId, stamp: $stamp, seen: $seen, surface: $surface, note: $note);

            return new PlatformAdminAct(market: $market, answer: $done['answer'], before: $done['before'], after: $done['after'], detail: ['version_id' => $draftId]);
        }, isPublishing: true);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Keep the draft of a market\'s theme as a version',
        description: 'For ONE market (`market`, required). The body is `draft_id`, `stamp` and `name`. The draft is kept as it is under that name and work goes on in a copy, whose id and stamp are answered.',
        idempotent: true,
    )]
    public function keep(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $draftId = PlatformAdminBody::id(request: $request, field: 'draft_id');
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: self::STAMP_LIMIT);
        $name = PlatformAdminBody::text(request: $request, field: 'name', limit: self::NAME_LIMIT);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market, $draftId, $stamp, $name): PlatformAdminAct {
            $done = $this->publications->keep(market: $market, draftId: $draftId, stamp: $stamp, name: $name);

            return new PlatformAdminAct(market: $market, answer: $done, before: ['draft_id' => $draftId], after: ['draft_id' => $done['draft_id']], detail: ['kept_version_id' => $draftId]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Bring an earlier version of a market\'s theme back',
        description: 'For ONE market (`market`, required). The body is `draft_id`: the draft that was read, null for none. The version is copied into a NEW draft, and customers see it once that draft is published. The draft that stood is kept among the versions. Another draft than the one named is 409 `theme_draft_in_use_changed` with `current`.',
        idempotent: true,
    )]
    public function restore(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $seenDraftId = PlatformAdminBody::seenId(request: $request, field: 'draft_id');

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market, $id, $seenDraftId): PlatformAdminAct {
            $done = $this->publications->restore(market: $market, versionId: $id, seenDraftId: $seenDraftId);

            return new PlatformAdminAct(market: $market, answer: $done['answer'], before: ['draft_id' => $done['before']], after: ['draft_id' => $done['after']], detail: ['restored_from_version_id' => $id]);
        });
    }
}
