<?php

namespace App\Services\Security;

use Illuminate\Http\Request;

/** Whether the browser itself came over https, also where a proxy in front of the shop ends the encryption and is not named in TRUSTED_PROXIES. */
final class BrowserConnection
{
    /** The forwarded word is good enough here and nowhere else: it decides only how strictly this one browser keeps what this one answer gives it. */
    public static function isHttps(Request $request): bool
    {
        return $request->isSecure()
            || strtolower(trim(explode(',', (string) $request->headers->get('X-Forwarded-Proto'))[0])) === 'https'
            || strtolower((string) $request->headers->get('X-Forwarded-Ssl')) === 'on'
            || (config('session.shop_forces_https') && !in_array($request->ip(), ['127.0.0.1', '::1'], true));
    }
}
