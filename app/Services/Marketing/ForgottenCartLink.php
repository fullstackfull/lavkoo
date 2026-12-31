<?php

namespace App\Services\Marketing;

use App\Models\AbandonedCartReminder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** The link of a letter about a forgotten cart, followed into the app instead of the browser. */
final class ForgottenCartLink
{
    private const PATH = '#^/(?:[a-z]{2}/)?cart/recover/(\d+)$#';

    /**
     * Whether the cart behind this link is one the app has: that of a customer. A guest's cart hangs on the session of the browser it was
     * filled in. A link whose signature holds counts as followed, once, as it does on the website.
     */
    public function opens(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (preg_match(self::PATH, $path, $found) !== 1) {
            return false;
        }

        $query = (string) parse_url($url, PHP_URL_QUERY);
        $request = Request::create(rtrim((string) config('app.url'), '/') . $path . ($query === '' ? '' : '?' . $query));
        $reminder = URL::hasValidSignature($request) ? AbandonedCartReminder::find((int) $found[1]) : null;
        if ($reminder === null || ($reminder->is_guest && $reminder->customer_id === null)) {
            return false;
        }

        if (!$reminder->clicked_at) {
            $reminder->forceFill(['clicked_at' => now()])->save();
        }

        return true;
    }
}
