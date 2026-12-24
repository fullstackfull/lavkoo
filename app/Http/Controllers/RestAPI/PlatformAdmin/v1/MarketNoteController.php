<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\MarketSelection;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformMarketNotes;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One market's operational log, and the writing of a note on it (GCC-20 level 2, L2-4).
 *
 * ONE market for both halves, named with `market` and validated by the selector, because a note is ABOUT a market and there is no row to take the
 * market from. Nothing anybody acts on changes: a note is read by a person and by nothing else.
 */
class MarketNoteController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformMarketNotes $notes,
        private readonly PlatformAdminActs $acts,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: "One market's operational notes, newest first",
        description: 'For ONE market (`market`, required; `all` is `422 one_market_only`), at most 50 to a page. Each row gives the note, who wrote it and when. **Nothing is derived from a note**: no figure, no gate, no notification, and the storefront of the market it names cannot see it. It is the handover note one operator leaves the next.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $selection = $this->oneMarket(request: $request);
        $pagination = PlatformPagination::fromRequest(request: $request, defaultPerPage: self::DEFAULT_PER_PAGE, maxPerPage: self::MAX_PER_PAGE);
        $page = $this->notes->ofMarket(market: $selection->requested, offset: $pagination->offset(), limit: $pagination->perPage);

        return PlatformAdminResponses::data(data: $page['notes'], meta: [
            'scope' => $selection->scope,
            'market' => $selection->requested,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            'page' => $pagination->page,
            'per_page' => $pagination->perPage,
            'total' => $page['total'],
            'has_more' => $pagination->offset() + $pagination->perPage < $page['total'],
        ]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: "Write a note on one market's operational log",
        description: 'For ONE market (`market`, required). The body is `note`, of at most 2000 characters and never empty. **It changes nothing anybody acts on**: not a setting, not a figure, not a gate, not a notification. The log is append-only -- nothing in this API edits or deletes a note, because a handover log that can be rewritten is not a record of what was known at the time. The audit line records the note\'s id and its LENGTH and never its text, which is the rule the trail has always followed.',
        idempotent: false,
    )]
    public function write(Request $request): JsonResponse
    {
        $market = $this->oneMarket(request: $request)->requested;
        $principal = PlatformAdminPrincipal::fromRequest(request: $request);
        $note = PlatformAdminBody::text(request: $request, field: 'note', limit: PlatformMarketNotes::NOTE_LIMIT);

        return $this->acts->carryOut(request: $request, act: function () use ($principal, $market, $note): PlatformAdminAct {
            $written = $this->notes->write(principal: $principal, market: $market, note: $note);

            return new PlatformAdminAct(
                market: $market,
                answer: $written,
                // A note is added to the log and replaces nothing in it.
                before: ['note_id' => null],
                after: ['note_id' => $written['id']],
                detail: ['note_id' => $written['id'], 'note_length' => mb_strlen($note)],
            );
        });
    }

    /**
     * The one market both halves are about, with the table's absence answered before anything else.
     *
     * @throws PlatformAdminApiException
     */
    private function oneMarket(Request $request): MarketSelection
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));

        if ($selection->requested === MarketSelection::ALL) {
            throw PlatformAdminApiException::oneMarketOnly();
        }

        if (!$this->notes->isReady()) {
            throw PlatformAdminApiException::marketNotesNotMigrated();
        }

        return $selection;
    }
}
