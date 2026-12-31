<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\OutsideSellers;
use App\Services\Profiles\Members\MemberDoor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The doors of the sellers, on the website and in their app: while the shop sells alone they say so, and let nobody through. */
class EnsureOutsideSellersAreOn
{
    public const REASON = 'outside-sellers-off';

    /** For addresses that read who is asking themselves: whoever shows no credential is refused there, and nothing is looked up for them here. */
    public const WHO_SIGNED_IN = 'who_signed_in';

    public function __construct(private readonly MemberDoor $members)
    {
    }

    public function handle(Request $request, Closure $next, ?string $of = null): Response
    {
        if (($of === self::WHO_SIGNED_IN && !$request->headers->has('authorization')) || !OutsideSellers::areOff()) {
            return $next($request);
        }

        // Whoever looks after a page and sells nothing signs in by the same address, so it leads them on instead of telling them they are not wanted.
        if ($request->is('vendor/auth/login') && $this->members->isOpen()) {
            return redirect()->route('member.login');
        }

        $said = OutsideSellers::said();

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => $said, 'error' => $said, 'errors' => [['code' => self::REASON, 'message' => $said]]], 403)
            : response()->view('vendor-views.auth.sellers-are-off', status: 403);
    }
}
