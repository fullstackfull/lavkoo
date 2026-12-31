<?php

namespace App\Http\Controllers\RestAPI\v3\member;

use App\Http\Controllers\Controller;
use App\Services\Profiles\Members\MemberDraft;
use App\Services\Profiles\Members\MemberInTheApp;
use App\Services\Profiles\Members\MemberPrincipal;
use App\Services\Profiles\ProfileRefusedException;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a member does with the own page from the app. Every act is on the page of whoever holds the token, and none of them names another. */
abstract class MemberApiController extends Controller
{
    public function __construct(protected readonly MemberDraft $draft, protected readonly MemberInTheApp $told)
    {
    }

    /**
     * Writes, and answers with what was said and with the page as it stands then, so that the app never has to guess what became of it.
     *
     * @param Closure(MemberPrincipal): mixed $act
     * @param Closure(MemberPrincipal): array<string, mixed>|null $more what else is answered
     */
    protected function kept(Request $request, Closure $act, string $said, ?Closure $more = null): JsonResponse
    {
        $member = MemberPrincipal::of($request);
        try {
            $act($member);
        } catch (ProfileRefusedException $refused) {
            return self::refused($refused->getMessage());
        }

        return response()->json(['message' => $said, 'state' => $this->told->page($member)] + ($more === null ? [] : $more($member)));
    }

    protected static function refused(string $why): JsonResponse
    {
        return response()->json(['message' => $why, 'errors' => [['code' => 'refused', 'message' => $why]]], 422);
    }
}
