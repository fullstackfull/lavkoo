<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\OutsideSellers;
use App\Services\Marketplace\WorkLeftOfASeller;
use App\Services\Profiles\Members\MemberDoor;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The doors of the sellers, on the website and in their app: while the shop sells alone they say so, and let nobody through but, where the owner allows it, a
 * seller who still has work to finish, to that work.
 */
class EnsureOutsideSellersAreOn
{
    public const REASON = 'outside-sellers-off';

    /** For addresses that read who is asking themselves: whoever shows no credential is refused there, and nothing is looked up for them here. */
    public const WHO_SIGNED_IN = 'who_signed_in';

    public function __construct(private readonly MemberDoor $members, private readonly WorkLeftOfASeller $workLeft)
    {
    }

    public function handle(Request $request, Closure $next, ?string $of = null): Response
    {
        if (($of === self::WHO_SIGNED_IN && !$request->headers->has('authorization')) || !OutsideSellers::areOff() || $this->isAMemberAtTheDoorOfTheApp($request) || $this->workLeft->opensTo($request)) {
            return $next($request);
        }

        // Whoever looks after a page and sells nothing signs in by the same address, so it leads them on instead of telling them they are not wanted.
        if ($request->is('vendor/auth/login') && $this->members->isOpen()) {
            return redirect()->route('member.login');
        }

        return $request->is('api/*') || $request->expectsJson() ? self::refusal() : response()->view('vendor-views.auth.sellers-are-off', status: 403);
    }

    public static function refusal(): JsonResponse
    {
        $said = OutsideSellers::said();

        return response()->json(['message' => $said, 'error' => $said, 'errors' => [['code' => self::REASON, 'message' => $said]]], 403);
    }

    /** The app has one sign-in for everybody, so it is the sign-in itself that tells a seller apart from a member, once the password was right. */
    private function isAMemberAtTheDoorOfTheApp(Request $request): bool
    {
        return $request->is('api/v3/seller/auth/login') && $request->boolean(MemberDoor::AN_APP_THAT_KNOWS_MEMBERS) && $this->members->isOpen();
    }
}
