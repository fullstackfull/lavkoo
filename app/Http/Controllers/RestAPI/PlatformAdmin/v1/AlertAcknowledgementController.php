<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAlertAcknowledgements;
use App\Services\PlatformAdmin\PlatformAlertHealthFigures;
use App\Services\PlatformAdmin\PlatformAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recording that an operator has seen one of a market's alerts (GCC-20 level 2, L2-3).
 *
 * It takes NO market. The alert's market is the alert's own, and the id in the path is resolved against the live list for the markets this operator
 * may see -- which is the whole of the isolation: a caller can only name an alert they are being shown. It writes one row and changes no figure: the
 * alert is still raised, at its own severity, after it has been acknowledged.
 */
class AlertAcknowledgementController extends Controller
{
    public function __construct(
        private readonly PlatformAlertService $alerts,
        private readonly PlatformAlertHealthFigures $healthFigures,
        private readonly PlatformAlertAcknowledgements $acknowledgements,
        private readonly PlatformAdminActs $acts,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Record that you have seen one alert',
        description: 'The path carries the alert\'s id exactly as `alerts` gave it; the body may carry a `note` of at most 2000 characters, and carries no market. **It silences nothing**: the alert keeps its severity and its place in the list, and gains the name of whoever said they had seen it and when. The id is resolved against the alerts of the markets you may see, as they are RIGHT NOW, so `404 alert_not_found` is the one answer for another market\'s alert, for a health alert asked for by an operator who does not hold `health`, and for a condition that is no longer raised. Acknowledging a condition a second time is not refused: each acknowledgement is recorded and the list shows the latest.',
        idempotent: false,
    )]
    public function __invoke(Request $request, string $id): JsonResponse
    {
        if (!$this->acknowledgements->isReady()) {
            throw PlatformAdminApiException::alertAcknowledgementsNotMigrated();
        }

        $principal = PlatformAdminPrincipal::fromRequest(request: $request);
        $visible = $this->alerts->forMarkets(selected: $principal->markets, health: $this->healthFigures->forPrincipal(principal: $principal));
        $note = $request->input('note') === null || $request->input('note') === ''
            ? null
            : PlatformAdminBody::text(request: $request, field: 'note', limit: PlatformAlertAcknowledgements::NOTE_LIMIT);

        return $this->acts->carryOut(request: $request, act: function () use ($principal, $id, $visible, $note): PlatformAdminAct {
            $recorded = $this->acknowledgements->acknowledge(principal: $principal, alertId: $id, visible: $visible, note: $note);

            return new PlatformAdminAct(
                market: $recorded->storefrontCountry,
                answer: $recorded->answer(),
                before: ['acknowledgement_id' => $recorded->previousId],
                after: ['acknowledgement_id' => $recorded->id],
                detail: ['acknowledgement_id' => $recorded->id, 'alert_code' => $recorded->alertCode, 'severity' => $recorded->severity],
            );
        });
    }
}
