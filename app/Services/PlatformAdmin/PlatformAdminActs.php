<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminAuditChainException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Carries out an act of level 2 and writes its line of the audit trail in ONE transaction, so that neither exists without the other.
 *
 * A read has its line written after it has answered, and a line that cannot be written then takes nothing back: nothing was changed. An act has changed
 * something, so its line is part of it. A line that cannot be written undoes the act, and an act that is refused leaves no line here -- the line of the
 * refusal is the one every request gets from the authentication middleware.
 *
 * The trail is held BEFORE the act reads anything. Two operators who act at the same moment then take turns from the first read to the last write, so
 * what the second one records as the state before is what the first one left -- also for the acts whose "before" is the newest row of a log, where there
 * is no row to lock that would say so (see {@see PlatformAdminAudit}).
 */
final class PlatformAdminActs
{
    public function __construct(private readonly PlatformAdminAudit $audit)
    {
    }

    /**
     * @param Closure(): PlatformAdminAct $act does the act and says what it did; whatever is slow or only read belongs before it, because the trail is held for as long as it runs
     *
     * @throws PlatformAdminAuditChainException when the trail cannot take a line, and then nothing was done
     */
    public function carryOut(Request $request, Closure $act): JsonResponse
    {
        $response = DB::transaction(function () use ($request, $act): JsonResponse {
            $this->audit->holdTheTail();

            $done = $act();
            $response = PlatformAdminResponses::data(data: $done->answer);
            $this->audit->recordAct(principal: PlatformAdminPrincipal::fromRequest(request: $request), request: $request, response: $response, act: $done);

            return $response;
        }, attempts: PlatformAdminAudit::DEADLOCK_ATTEMPTS);

        $request->attributes->set(PlatformAdminAudit::RECORDED_ATTRIBUTE, true);

        return $response;
    }
}
