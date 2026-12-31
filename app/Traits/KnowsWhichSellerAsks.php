<?php

namespace App\Traits;

use App\Utils\Helpers;
use Illuminate\Http\Request;

/** Whose shop a request of the seller panel or of the seller app, of any age, is about. 0 when nobody is signed in. */
trait KnowsWhichSellerAsks
{
    private function sellerWhoAsks(Request $request): int
    {
        if (!$request->is('api/*')) {
            return (int) auth('seller')->id();
        }

        $seller = $request['seller'] ?? null;
        if (!is_object($seller)) {
            $found = Helpers::get_seller_by_token($request);
            $seller = ($found['success'] ?? 0) == 1 ? $found['data'] : null;
        }

        return (int) ($seller['id'] ?? 0);
    }
}
