<?php

namespace App\Services\Monitoring;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * A server stands in front of the shop, such as that of a CDN, and nobody has told the shop its address (`TRUSTED_PROXIES`): every visitor then
 * comes from one address, and a limit made for one of them shuts out all.
 *
 * What a request says of itself is not believed, because anybody can write it, and nobody is told apart by it. That there is such a server is learnt from
 * the people who are signed in to the panel. While it is so the limits of an address are wider, for all together; those of an account stay as they are.
 */
final class VisitorsBehindOneServer
{
    /** How many visitors a limit made for one of them is widened to. */
    public const AS_MANY_AS = 20;

    private const LEARNT = 'visitors_come_through_a_server_nobody_named';

    private const DAYS = 30;

    private const HEADERS = ['X-Forwarded-For', 'CF-Connecting-IP', 'X-Real-IP', 'Forwarded'];

    /** Whether this request says that somebody passed it on, and the shop has not been told whom to believe that of. */
    public function isSaidBy(Request $request): bool
    {
        return blank(config('trustedproxy.proxies')) && collect(self::HEADERS)->contains(static fn (string $header): bool => $request->headers->has($header));
    }

    /** For a request of somebody who is signed in to the panel. It writes only when the answer has changed. */
    public function learnFrom(Request $request): void
    {
        $isSo = $this->isSaidBy($request);
        if ($isSo === (bool) Cache::get(self::LEARNT)) {
            return;
        }

        $isSo ? Cache::put(self::LEARNT, true, now()->addDays(self::DAYS)) : Cache::forget(self::LEARNT);
    }

    /** What an address may do: as much as one visitor, or as much as many where all of them come from it. */
    public function limitOfAnAddress(Request $request, int $ofOneVisitor): int
    {
        return $this->isSaidBy($request) && Cache::get(self::LEARNT) ? $ofOneVisitor * self::AS_MANY_AS : $ofOneVisitor;
    }
}
