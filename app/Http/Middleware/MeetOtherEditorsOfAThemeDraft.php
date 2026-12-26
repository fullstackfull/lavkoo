<?php

namespace App\Http\Middleware;

use App\Models\ThemeVersion;
use App\Services\Theme\Studio\ThemeDraftHistory;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two people, or two windows, on one draft. The editor sends the stamp of the draft it shows; a change made to another state of it is not written but answered
 * with 409, and the editor asks which one to go on from. Without a stamp the request is written as it always was.
 */
class MeetOtherEditorsOfAThemeDraft
{
    public const STAMP = 'X-Theme-Stamp';

    public function __construct(private readonly ThemeDraftHistory $history)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $version = $request->isMethod('post') && $request->hasHeader(self::STAMP) ? RememberThemeDraft::versionBeingChanged($request) : null;

        if ($version?->status !== ThemeVersion::STATUS_DRAFT) {
            return $next($request);
        }
        $current = $this->history->stampOf($version);
        if ($request->header(self::STAMP) !== $current) {
            return response()->json(
                data: ['status' => 'error', 'conflict' => true, 'message' => translate('somebody_else_changed_this_draft_after_you_opened_it')],
                status: Response::HTTP_CONFLICT,
                headers: [self::STAMP => $current],
            );
        }

        $response = $next($request);
        $response->headers->set(self::STAMP, $this->history->stampOf($version->refresh()));

        return $response;
    }
}
