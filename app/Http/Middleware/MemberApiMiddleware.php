<?php

namespace App\Http\Middleware;

use App\Services\Profiles\Members\MemberDoor;
use App\Services\Profiles\Members\MemberPrincipal;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** {@see MemberMiddleware} for the app of the sellers: who asks is read from the token of a member and of nobody else, and `member_api:goods` asks for that part of the page. */
class MemberApiMiddleware
{
    /** The sign-in is over: the token is not one of a member, the person was stopped or the door is closed. Which of them it is, is not said. */
    public const SIGNED_OUT = 'member-signed-out';

    /** The sign-in holds and this part of the page is not theirs, so the app stays where it is. */
    public const NOT_THEIRS = 'member-part-not-yours';

    public function __construct(private readonly MemberDoor $door)
    {
    }

    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        // Nobody opens these addresses in a browser, so what is refused further on is said as the app reads it, whatever it asked for.
        $request->headers->set('Accept', 'application/json');

        $member = $this->door->principalOfAnApp((string) $request->bearerToken());
        if ($member === null) {
            return self::refusal(401, self::SIGNED_OUT, translate('your_sign_in_is_over_sign_in_again'));
        }
        if ($ability !== null && !$member->may($ability)) {
            return self::refusal(403, self::NOT_THEIRS, translate('this_part_of_the_page_is_not_yours_to_change'));
        }
        $request->attributes->set(MemberPrincipal::ON_THE_REQUEST, $member);

        $answer = $next($request);
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    private static function refusal(int $status, string $code, string $said): JsonResponse
    {
        return response()->json(['message' => $said, 'errors' => [['code' => $code, 'message' => $said]]], $status);
    }
}
