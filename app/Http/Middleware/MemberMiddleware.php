<?php

namespace App\Http\Middleware;

use App\Services\Profiles\Members\MemberDoor;
use App\Services\Profiles\Members\MemberPrincipal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The own page of a member: who asks, on which page, and with `member:words` whether they may change that part of it. */
class MemberMiddleware
{
    public function __construct(private readonly MemberDoor $door)
    {
    }

    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        abort_unless($this->door->isOpen(), 404);

        $member = $this->door->principal();
        if ($member === null) {
            auth('member')->check() && $this->door->signOut();

            return redirect()->route('member.login');
        }
        abort_unless($ability === null || $member->may($ability), 403);
        $request->attributes->set(MemberPrincipal::ON_THE_REQUEST, $member);

        $answer = $next($request);
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }
}
