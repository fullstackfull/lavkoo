<?php

namespace App\Http\Middleware;

use App\Services\Advertising\AdMarks;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\WayToTheBasket;
use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array
     */
    protected $except = [
        // The banner writes it in the browser, so it is plain text. Taken for an encrypted one it was thrown away, and nobody's consent was ever heard.
        PrivacyGate::CONSENT_COOKIE,
        // Written in the browser too, by the scripts of the houses the shop advertises with.
        ...AdMarks::COOKIES,
        WayToTheBasket::COOKIE,
    ];
}
